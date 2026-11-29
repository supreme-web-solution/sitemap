<?php

use App\Models\Lead;
use App\Models\Site;
use App\Models\User;
use App\Services\SiteBuilder\SiteContentSchema;
use App\Services\SiteBuilder\SiteRenderer;

/**
 * @param  array<string, mixed>  $content  merged over the factory content
 * @return array{0: Site, 1: User}
 */
function lookSite(array $content = []): array
{
    $user = User::factory()->create();
    $lead = Lead::factory()->for($user->currentTeam)->create(['name' => 'Harbour Roofing']);
    $site = Site::factory()->create(['lead_id' => $lead->id]);
    $site->update(['content' => [...$site->content, ...$content]]);

    return [$site, $user];
}

/**
 * @param  array<string, mixed>  $values  setting path => value
 */
function editLook(User $user, Site $site, array $values)
{
    return test()->actingAs($user)->postJson(
        route('sites.edits.store', ['current_team' => $user->currentTeam->slug, 'site' => $site->id]),
        [
            'revision' => $site->fresh()->revision,
            'ops' => collect($values)->map(fn (mixed $value, string $path) => ['op' => 'set', 'path' => $path, 'value' => $value])->values()->all(),
        ],
    );
}

function lookHtml(Site $site, string $path = '', bool $editor = false): string
{
    return app(SiteRenderer::class)->render($site->fresh(), $editor, $path, null, $editor);
}

function lookXpath(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8">'.$html);

    return new DOMXPath($document);
}

/**
 * @return list<string>
 */
function lookTexts(string $html, string $query): array
{
    return array_map(fn (DOMNode $node) => trim($node->textContent), iterator_to_array(lookXpath($html)->query($query)));
}

it('lists every service under the Services menu item, on desktop and in the phone menu', function () {
    [$site] = lookSite([
        'pages' => ['services'],
        'services' => [
            ['title' => 'Emergency Repairs', 'slug' => 'emergency-repairs', 'description' => 'Fast help.'],
            ['title' => 'Flat Roof Replacement and Waterproofing', 'slug' => 'flat-roofs', 'description' => 'New roofs.'],
        ],
        'additional_services' => ['Gutter Cleaning'],
    ]);

    $html = lookHtml($site);
    $desktop = lookTexts($html, '//header//div[@class="nav-drop"]/a');
    $links = lookTexts($html, '//header//div[@class="nav-drop"]/a/@href');

    // The renderer may add services of its own for the trade; every one the site has is listed.
    expect($desktop)->toContain('Emergency Repairs', 'Flat Roof Replacement and Waterproofing', 'Gutter Cleaning')
        ->and(lookTexts($html, '//header//div[@class="mobile-sub"]/a'))->toBe($desktop)
        ->and($links[0])->toEndWith('services/emergency-repairs')
        ->and(end($links))->toEndWith('services');
});

it('shows no services list when the site has no services page', function () {
    [$site] = lookSite(['pages' => ['about']]);

    expect(lookHtml($site))->not->toContain('class="nav-drop"')->not->toContain('class="mobile-sub"');
});

it('sizes the logo and hides the business name where asked', function () {
    [$site, $user] = lookSite();

    editLook($user, $site, [
        'logo_display.header_size' => 120,
        'logo_display.footer_size' => 96,
        'logo_display.hide_header_name' => true,
    ])->assertOk()->assertJsonPath('document.logo_display.header_size', 120);

    $html = lookHtml($site);

    expect($html)->toContain('has-logo-size has-footer-logo-size')
        ->toContain(':root { --logo-size: 120px; --footer-logo-size: 96px; }')
        ->and(lookTexts($html, '//header//span[@class="brand-name"]'))->toBe([])
        ->and(lookTexts($html, '//header//a[@class="brand"]/@aria-label'))->toBe(['Harbour Roofing'])
        ->and(lookTexts($html, '//footer//span[@class="brand-name"]'))->toBe(['Harbour Roofing']);
});

it('goes back to the template logo and name when the settings are cleared', function () {
    [$site, $user] = lookSite(['logo_display' => ['header_size' => 120, 'hide_header_name' => true]]);

    editLook($user, $site, ['logo_display.header_size' => null, 'logo_display.hide_header_name' => null])->assertOk();

    $html = lookHtml($site);

    expect($site->fresh()->content)->not->toHaveKey('logo_display')
        ->and($html)->not->toContain('--logo-size:')
        ->and(lookTexts($html, '//header//span[@class="brand-name"]'))->toBe(['Harbour Roofing']);
});

it('gives sections the site divider unless they have their own', function () {
    [$site, $user] = lookSite();

    editLook($user, $site, [
        'dividers.shape' => 'wave',
        'section_dividers.about' => 'slant',
        'section_dividers.cta' => 'none',
    ])->assertOk();

    $html = lookHtml($site);
    $xpath = lookXpath($html);

    expect($xpath->evaluate('string(//body/@data-divider)'))->toBe('wave')
        ->and($xpath->evaluate('string(//main/div[section[@id="about"]]/@data-divider)'))->toBe('slant')
        ->and($xpath->evaluate('string(//section[contains(@class, "cta-band")]/@data-divider)'))->toBe('none')
        ->and($xpath->evaluate('count(//main/div[section[@id="services"]]/@data-divider)'))->toBe(0.0)
        ->and($html)->toContain('[data-divider="wave"] { --sd-mask:')
        ->toContain('[data-divider="slant"] { --sd-mask:');
});

it('takes turns between two section colours, keeping any a section chose itself', function () {
    [$site, $user] = lookSite(['sections' => ['services', 'about', 'process', 'why']]);

    editLook($user, $site, ['dividers.colors' => 'brand', 'section_styles.process' => 'dark'])->assertOk();

    $xpath = lookXpath(lookHtml($site));
    $style = fn (string $id) => $xpath->evaluate('string(//main/div[section[@id="'.$id.'"]]/@data-sec-style)');

    expect([$style('services'), $style('about'), $style('process'), $style('why')])
        ->toBe(['light', 'accent', 'dark', 'accent']);
});

it('keeps a background and divider chosen for a section the user added', function () {
    [$site, $user] = lookSite([
        'sections' => ['services', 'custom:offer'],
        'custom_sections' => ['offer' => ['label' => 'Offer', 'headline' => 'Spring offer', 'body' => 'Ten percent off.']],
    ]);

    editLook($user, $site, [
        'section_styles.custom:offer' => 'accent',
        'section_dividers.custom:offer' => 'curve',
        'section_motion.custom:offer' => 'zoom',
    ])->assertOk();

    $content = $site->fresh()->content;

    expect($content['section_styles'])->toBe(['custom:offer' => 'accent'])
        ->and($content['section_dividers'])->toBe(['custom:offer' => 'curve'])
        ->and($content['section_motion'])->toBe(['custom:offer' => 'zoom']);
});

it('adds the chosen animations to the page', function () {
    [$site, $user] = lookSite();

    editLook($user, $site, [
        'motion.load' => 'rise',
        'motion.scroll' => 'alternate',
        'motion.parallax' => true,
        'section_motion.about' => 'none',
    ])->assertOk();

    $html = lookHtml($site);
    $xpath = lookXpath($html);

    expect($xpath->evaluate('string(//body/@data-motion-load)'))->toBe('rise')
        ->and($xpath->evaluate('string(//body/@data-motion-scroll)'))->toBe('alternate')
        ->and($xpath->evaluate('string(//body/@data-motion-parallax)'))->toBe('1')
        ->and($xpath->evaluate('string(//main/div[section[@id="about"]]/@data-motion)'))->toBe('none')
        ->and($html)->toContain('window.smMotion = { play, stop }')
        ->toContain('if (!false) {');
});

it('waits for the preview before animating inside the editor', function () {
    [$site] = lookSite(['motion' => ['scroll' => 'fade']]);

    expect(lookHtml($site, editor: true))->toContain('if (!true) {');
});

it('leaves a site without chosen effects as it was', function () {
    [$site] = lookSite(['motion' => ['speed' => 'slow']]);

    expect(lookHtml($site))->not->toContain('smMotion')
        ->not->toContain('--sd-mask')
        ->not->toContain('data-divider=')
        ->not->toContain('data-motion');
});

it('rejects look settings it does not know', function (string $path, mixed $value) {
    [$site, $user] = lookSite();

    editLook($user, $site, [$path => $value])->assertUnprocessable();

    expect($site->fresh()->content)->toBe($site->content);
})->with([
    'a logo too small to see' => ['logo_display.header_size', 10],
    'a logo larger than the page allows' => ['logo_display.header_size', 400],
    'an unknown divider' => ['dividers.shape', 'spiral'],
    'a divider for a section that does not exist' => ['section_dividers.nowhere', 'wave'],
    'an unknown colour pattern' => ['dividers.colors', 'rainbow'],
    'an unknown animation' => ['motion.scroll', 'spin'],
    'an unknown section animation' => ['section_motion.about', 'spin'],
]);

it('keeps the look settings when the site is written again', function () {
    $look = [
        'logo_display' => ['header_size' => 96],
        'dividers' => ['shape' => 'wave'],
        'section_dividers' => ['about' => 'slant'],
        'motion' => ['load' => 'fade'],
        'section_motion' => ['about' => 'zoom'],
    ];

    expect(SiteContentSchema::preserveEditorFields($look, ['headline' => 'New']))->toMatchArray($look);
});
