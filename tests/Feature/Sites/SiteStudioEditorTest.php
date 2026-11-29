<?php

use App\Ai\Agents\SiteStudioAgent;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\Site;
use App\Models\SiteChatMessage;
use App\Models\User;
use App\Services\SiteBuilder\SiteHtmlSanitizer;
use App\Services\SiteBuilder\SiteRenderer;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Responses\Data\ToolCall;

beforeEach(function () {
    config([
        'sites.ai_editor' => true,
        'services.anthropic.key' => 'test-key',
        'services.anthropic.editor_model' => 'claude-sonnet-5-5',
        'services.openai.key' => null,
        'services.openrouter.key' => null,
    ]);
});

/**
 * @param  array<string, mixed>  $leadAttributes
 * @return array{User, Site}
 */
function studioSite(array $leadAttributes = []): array
{
    $user = User::factory()->create();
    $lead = Lead::factory()->for($user->currentTeam)->create($leadAttributes);

    return [$user, Site::factory()->create(['lead_id' => $lead->id])];
}

/**
 * Send a chat message and return the AI's reply. Tests run the queue straight away.
 *
 * @param  array<string, mixed>  $extra
 */
function askStudio(User $user, Site $site, string $body, array $extra = []): SiteChatMessage
{
    test()->actingAs($user)
        ->post(
            route('sites.chat.store', ['current_team' => $user->currentTeam->slug, 'site' => $site]),
            ['body' => $body, ...$extra],
        )
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    return $site->chatMessages()->where('role', SiteChatMessage::ROLE_ASSISTANT)->latest('id')->firstOrFail();
}

/**
 * @param  array<string, mixed>  $arguments
 */
function studioCall(string $tool, array $arguments = []): ToolCall
{
    static $count = 0;

    return new ToolCall('call_'.(++$count), $tool, $arguments);
}

/**
 * @param  list<array<string, mixed>>  $operations
 */
function studioEdit(array $operations, string $note = 'Updated the website'): ToolCall
{
    return studioCall('EditSite', ['note' => $note, 'operations' => json_encode($operations, JSON_THROW_ON_ERROR)]);
}

test('one request can change several pages and is saved as a single undoable edit', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake([
        studioCall('ReadPage', ['path' => 'about']),
        studioEdit([
            ['op' => 'set', 'path' => 'headline', 'value' => 'Plumbing done right'],
            ['op' => 'set', 'path' => 'copy.about_page_heading', 'value' => 'Meet your plumbers'],
            ['op' => 'set', 'path' => 'section_styles.about', 'value' => 'dark'],
        ]),
        studioCall('WriteCss', ['note' => 'Rounded the buttons', 'scope' => 'site', 'css' => '.btn { border-radius: 999px; }', 'mode' => 'append']),
        "## Done\n- **New headline** on the home page.",
    ]);

    $reply = askStudio($user, $site, 'New headline, retitle the about page, make about dark and round the buttons');

    $site->refresh();

    expect($reply->status)->toBe(SiteChatMessage::STATUS_DONE)
        ->and($reply->body)->toBe("Done\n• New headline on the home page.")
        ->and($site->content['headline'])->toBe('Plumbing done right')
        ->and($site->content['copy']['about_page_heading'])->toBe('Meet your plumbers')
        ->and($site->content['section_styles']['about'])->toBe('dark')
        ->and($site->content['custom_css'])->toBe('.btn { border-radius: 999px; }')
        ->and($site->versions()->count())->toBe(1)
        ->and($reply->version->content['headline'])->toBe('Reliable Plumbing When You Need It Most')
        ->and($site->lead->activities()->where('type', LeadActivityType::SiteEdited)->count())->toBe(1);
});

test('a question is answered without touching the website', function () {
    [$user, $site] = studioSite();
    $before = $site->content;

    SiteStudioAgent::fake(['Your contact page already has a form.']);

    $reply = askStudio($user, $site, 'do I have a contact form?');

    expect($reply->status)->toBe(SiteChatMessage::STATUS_DONE)
        ->and($reply->body)->toBe('Your contact page already has a form.')
        ->and($reply->site_version_id)->toBeNull()
        ->and($site->fresh()->content)->toBe($before)
        ->and($site->versions()->count())->toBe(0);
});

test('a rejected change saves nothing from that call and the editor can correct it', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake([
        studioEdit([
            ['op' => 'set', 'path' => 'tagline', 'value' => 'Should not be saved'],
            ['op' => 'set', 'path' => 'template', 'value' => 'not-a-template'],
        ]),
        studioEdit([['op' => 'set', 'path' => 'custom_css', 'value' => 'body { display: none; }']]),
        studioCall('WriteCss', ['note' => 'Broken', 'scope' => 'site', 'css' => '.hero { color: red;', 'mode' => 'append']),
        studioEdit([['op' => 'set', 'path' => 'headline', 'value' => 'Corrected headline']]),
        'Updated the headline.',
    ]);

    askStudio($user, $site, 'change things');

    $site->refresh();

    expect($site->content['headline'])->toBe('Corrected headline')
        ->and($site->content['tagline'])->toBe('Fast. Friendly. Local.')
        ->and($site->template->value)->toBe('modern-clean')
        ->and($site->content)->not->toHaveKey('custom_css');
});

test('it can build its own sections on any page, with only safe markup', function () {
    [$user, $site] = studioSite(['phone' => '+1 512 555 0100']);

    SiteStudioAgent::fake([
        studioCall('WriteBlock', [
            'note' => 'Added an offer',
            'where' => 'home_section',
            'id' => 'spring-offer',
            'headline' => 'Spring offer',
            'position' => 0,
            'html' => '<div class="offer"><h2>Spring offer</h2><script>steal()</script>'
                .'<a href="javascript:steal()" onclick="steal()">Bad</a>'
                .'<a class="btn btn-primary" href="call:business">Call us</a></div>',
        ]),
        studioCall('WriteBlock', [
            'note' => 'Added a promise to the about page',
            'where' => 'page_block',
            'id' => 'about',
            'html' => '<p class="promise">Our promise</p><a href="page:contact">Contact us</a>',
        ]),
        studioCall('WriteCss', ['note' => 'Styled it', 'scope' => 'site', 'css' => '.offer { padding: 2rem; } </style><script>steal()</script>', 'mode' => 'replace']),
        'Added both.',
    ]);

    askStudio($user, $site, 'add a spring offer at the top and a promise on the about page');

    $site->refresh();
    $renderer = app(SiteRenderer::class);
    $home = $renderer->render($site);
    $about = $renderer->render($site->fresh(), path: 'about');

    expect($site->content['sections'][0])->toBe('custom:spring-offer')
        ->and($home)->toContain('id="custom-spring-offer"')
        ->toContain('.offer { padding: 2rem; }')
        ->toContain('href="tel:+15125550100"')
        ->not->toContain('steal()</script>')
        ->not->toContain('onclick="steal')
        ->not->toContain('javascript:steal')
        ->and($about)->toContain('page-block--about')
        ->toContain('Our promise')
        ->toMatch('#href="[^"]*/contact"#');
});

test('an attached picture is placed without deleting the pictures already there', function () {
    Storage::fake('public');
    Storage::disk('public')->put('teams/1/leads/1/old.jpg', 'old');
    [$user, $site] = studioSite(['photo_paths' => ['teams/1/leads/1/old.jpg']]);

    SiteStudioAgent::fake([
        studioCall('ManageImage', ['note' => 'Put your photo on top', 'action' => 'use_attachment', 'slot' => 'home_hero', 'attachment' => 0]),
        'Your photo is now at the top.',
    ]);

    askStudio($user, $site, 'use this as the main picture', ['attachments' => [UploadedFile::fake()->image('team.jpg')]]);

    $placed = $site->fresh()->content['images']['home_hero'];

    expect($placed)->toContain('chat-upload-')
        ->and($site->lead->fresh()->photo_paths)->toBe(['teams/1/leads/1/old.jpg']);

    Storage::disk('public')->assertExists([$placed, 'teams/1/leads/1/old.jpg']);
});

test('blog posts can be written and stay drafts unless publishing is asked for', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake([
        studioCall('ManageBlogPost', ['note' => 'Wrote a post', 'title' => 'Stop a leaking tap', 'body' => 'Turn off the water first.']),
        'Wrote a draft post.',
    ]);

    askStudio($user, $site, 'write a blog post about leaking taps');

    $post = $site->posts()->firstOrFail();

    expect($post->slug)->toBe('stop-a-leaking-tap')
        ->and($post->published_at)->toBeNull();
});

test('changes made in the visual editor during a run are kept', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake([
        function () use ($site) {
            $site->update(['content' => [...$site->fresh()->content, 'tagline' => 'Typed by hand meanwhile']]);

            return studioEdit([['op' => 'set', 'path' => 'headline', 'value' => 'Written by the AI']]);
        },
        'Done.',
    ]);

    askStudio($user, $site, 'new headline please');

    expect($site->fresh()->content)
        ->headline->toBe('Written by the AI')
        ->tagline->toBe('Typed by hand meanwhile');
});

test('finished work is kept when the AI service breaks off part way', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake([
        studioEdit([['op' => 'set', 'path' => 'headline', 'value' => 'Half way there']], 'Changed the headline'),
        fn () => throw new RuntimeException('Connection lost'),
    ]);

    $reply = askStudio($user, $site, 'redesign everything');

    expect($reply->status)->toBe(SiteChatMessage::STATUS_DONE)
        ->and($reply->body)->toContain('• Changed the headline')
        ->toContain('I stopped before finishing')
        ->and($reply->site_version_id)->not->toBeNull()
        ->and($site->fresh()->content['headline'])->toBe('Half way there');
});

test('a failure before any change marks the reply as failed', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake([fn () => throw new RuntimeException('Your credit balance is too low')]);

    $reply = askStudio($user, $site, 'make it blue');

    expect($reply->status)->toBe(SiteChatMessage::STATUS_FAILED)
        ->and($reply->body)->toBe('This service is not available right now.')
        ->and($site->versions()->count())->toBe(0);
});

test('cancelling a run stops it and saves nothing', function () {
    [$user, $site] = studioSite();
    $before = $site->content;

    SiteStudioAgent::fake([
        function () use ($site) {
            $site->chatMessages()
                ->where('status', SiteChatMessage::STATUS_PENDING)
                ->update(['status' => SiteChatMessage::STATUS_FAILED, 'body' => 'Cancelled.']);

            return studioEdit([['op' => 'set', 'path' => 'headline', 'value' => 'Never saved']]);
        },
        studioEdit([['op' => 'set', 'path' => 'tagline', 'value' => 'Never reached']]),
    ]);

    $reply = askStudio($user, $site, 'change the headline');

    expect($reply->body)->toBe('Cancelled.')
        ->and($site->fresh()->content)->toBe($before)
        ->and($site->versions()->count())->toBe(0);
});

test('the request tells the AI which page and section the user has in front of them', function () {
    [$user, $site] = studioSite();

    SiteStudioAgent::fake(['Which colour would you like?']);

    askStudio($user, $site, 'change the colour of this', [
        'page_path' => 'about',
        'design_target' => 'custom:spring-offer',
        'preview_edits' => [['region' => 'custom:spring-offer', 'selector' => '#custom-spring-offer', 'tag' => 'section']],
    ]);

    SiteStudioAgent::assertPrompted(fn ($prompt) => $prompt->contains('They are looking at the page "about".')
        && $prompt->contains('custom:spring-offer')
        && $prompt->contains('change the colour of this'));
});

test('the model is called with thinking, caching and a fallback, and sees what its tools find', function () {
    [$user, $site] = studioSite();

    $answer = fn (array $content, string $stop) => [
        'id' => 'msg_test',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-sonnet-5-5',
        'content' => $content,
        'stop_reason' => $stop,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ];

    Http::preventStrayRequests();
    Http::fake([
        'api.anthropic.com/*' => Http::sequence()
            ->push($answer([
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'signed-thought'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ReadPage', 'input' => ['path' => '']],
            ], 'tool_use'))
            ->push($answer([['type' => 'text', 'text' => 'Your home page opens with the headline.']], 'end_turn')),
    ]);

    $reply = askStudio($user, $site, 'what is at the top of my home page?');

    expect($reply->body)->toBe('Your home page opens with the headline.');

    $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0]);
    $first = $requests[0];

    expect($requests)->toHaveCount(2)
        ->and($first['model'])->toBe('claude-sonnet-5-5')
        ->and($first['thinking'])->toBe(['type' => 'adaptive'])
        ->and($first['output_config'])->toBe(['effort' => 'medium'])
        ->and($first['fallbacks'])->toBe('default')
        ->and($first['cache_control'])->toBe(['type' => 'ephemeral'])
        ->and($first['tool_choice'])->toBe(['type' => 'auto'])
        ->and(array_column($first['tools'], 'name'))->toContain('ReadPage', 'EditSite', 'WriteCss', 'WriteBlock', 'ManageImage', 'ManageBlogPost')
        ->and($first->header('anthropic-beta')[0])->toContain('server-side-fallback')
        ->and($requests[1]->body())
        ->toContain('signed-thought')
        ->toContain('h1')
        ->toContain('Reliable Plumbing When You Need It Most');
});

test('layout markup keeps ordinary content and drops anything that could run or load elsewhere', function (string $html, string $expected) {
    expect(SiteHtmlSanitizer::clean($html))->toBe($expected);
})->with([
    'script' => ['<p>Hi<script>alert(1)</script></p>', '<p>Hi</p>'],
    'event handler' => ['<img src="https://example.com/a.jpg" onerror="alert(1)">', '<img src="https://example.com/a.jpg">'],
    'script link' => ['<a href="java&#x09;script:alert(1)">x</a>', '<a href="#">x</a>'],
    'protocol relative link' => ['<a href="//evil.test">x</a>', '<a href="#">x</a>'],
    'insecure picture' => ['<img src="http://example.com/a.jpg">', ''],
    'frame and form' => ['<iframe src="https://evil.test"></iframe><form><input></form><p>ok</p>', '<p>ok</p>'],
    'style that loads' => ['<div style="background:url(https://evil.test/x)">x</div>', '<div>x</div>'],
    'unknown tag keeps its text' => ['<blink>still here</blink>', 'still here'],
    'new tab link' => ['<a href="https://example.com" target="_blank">x</a>', '<a href="https://example.com" target="_blank" rel="noopener noreferrer">x</a>'],
]);
