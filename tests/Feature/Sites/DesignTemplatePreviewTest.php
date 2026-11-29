<?php

use App\Models\Lead;
use App\Models\Site;
use App\Models\SiteConcept;
use App\Models\SiteDesignTemplate;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\SiteBuilder\EnsureDesignTemplateCatalog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    app(EnsureDesignTemplateCatalog::class)->ensure();

    $this->user = User::factory()->create();
    $this->lead = Lead::factory()->for($this->user->currentTeam)->create([
        'name' => 'Two Brothers Roofing Co',
        'category' => 'Roofing contractor',
        'city' => 'Brooklyn',
    ]);
    $this->design = SiteDesignTemplate::query()->where('slug', 'modern-home-pros')->firstOrFail();
});

function previewDesign(array $parameters = []): TestResponse
{
    $test = test();

    return $test->actingAs($test->user)->get(route('leads.design-preview', [
        'current_team' => $test->user->currentTeam->slug,
        'lead' => $test->lead->id,
        'designTemplate' => $test->design->id,
        ...$parameters,
    ]));
}

test('a catalog design can be previewed for a lead with its colour and layouts', function () {
    previewDesign()
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Two Brothers Roofing Co')
        ->assertSee('Brooklyn')
        ->assertSee('hero-v-photo-top', false)
        ->assertSee('services-v-tiles', false)
        ->assertSee($this->design->accent_color, false);
});

test('previewing builds nothing and spends no credits or usage allowance', function () {
    Queue::fake();
    Http::preventStrayRequests();
    $leadBefore = $this->lead->fresh()->getAttributes();

    previewDesign()->assertOk();

    expect(Site::query()->count())->toBe(0)
        ->and(SiteConcept::query()->count())->toBe(0)
        ->and(UsageRecord::query()->count())->toBe(0)
        ->and($this->lead->fresh()->getAttributes())->toBe($leadBefore);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('an entered accent colour is used in the preview', function (string $accent) {
    previewDesign(['accent' => $accent])
        ->assertOk()
        ->assertSee('#ab12cd', false);
})->with(['#AB12CD', 'ab12cd']);

test('an unfinished or unsafe accent falls back to the design colour', function (mixed $accent) {
    previewDesign(['accent' => $accent])
        ->assertOk()
        ->assertSee($this->design->accent_color, false)
        ->assertDontSee('<script>alert(1)</script>', false);
})->with([
    'partial hex' => '#25',
    'markup' => '<script>alert(1)</script>',
    'array' => [['#ab12cd']],
]);

test('the preview can be browsed without leaving it and cannot submit forms', function () {
    $base = route('leads.design-preview', [
        'current_team' => $this->user->currentTeam->slug,
        'lead' => $this->lead->id,
        'designTemplate' => $this->design->id,
    ], false);

    previewDesign(['accent' => 'ab12cd'])
        ->assertHeader('Content-Security-Policy', "form-action 'none'")
        ->assertSee($base.'/about?accent=ab12cd', false)
        ->assertDontSee('Claim this website');

    previewDesign(['path' => 'about', 'accent' => 'ab12cd'])
        ->assertOk()
        ->assertSee('#ab12cd', false);

    previewDesign(['path' => 'no-such-page'])->assertNotFound();
});

test('previewing over an existing website keeps its design choices and leaves it unchanged', function () {
    $site = Site::factory()->for($this->lead)->create([
        'team_id' => $this->lead->team_id,
        'content' => [...Site::factory()->make(['lead_id' => $this->lead->id])->content, 'design' => ['font' => 'playfair']],
    ]);
    $before = $site->fresh()->getAttributes();

    previewDesign()
        ->assertOk()
        ->assertSee('Playfair Display', false);

    expect($site->fresh()->getAttributes())->toBe($before)
        ->and(Site::query()->count())->toBe(1);
});

test('a lead from another workspace cannot be previewed', function () {
    $otherLead = Lead::factory()->create();

    previewDesign(['lead' => $otherLead->id])->assertNotFound();
    previewDesign([
        'current_team' => $otherLead->team->slug,
        'lead' => $otherLead->id,
    ])->assertForbidden();
});

test('guests cannot preview a design', function () {
    $this->get(route('leads.design-preview', [
        'current_team' => $this->user->currentTeam->slug,
        'lead' => $this->lead->id,
        'designTemplate' => $this->design->id,
    ]))->assertRedirect(route('login'));
});

test('retired and unknown designs cannot be previewed', function () {
    $this->design->update(['is_active' => false]);

    previewDesign()->assertNotFound();
    previewDesign(['designTemplate' => 999999])->assertNotFound();
});
