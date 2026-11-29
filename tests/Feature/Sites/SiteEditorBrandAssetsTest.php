<?php

use App\Models\Lead;
use App\Models\Site;
use App\Models\User;
use App\Services\SiteBuilder\SiteBrandAssets;
use App\Services\SiteBuilder\SiteRenderer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A website that already has its generated icons and share card.
 *
 * @param  array<string, mixed>  $leadAttributes
 * @return array{0: Site, 1: User}
 */
function brandedSite(array $leadAttributes = []): array
{
    Storage::fake('public');

    $user = User::factory()->create();
    $lead = Lead::factory()->for($user->currentTeam)->create([
        'name' => 'Harbour Roofing',
        'category' => 'Roofing contractor',
        'city' => 'Austin',
        ...$leadAttributes,
    ]);
    $site = Site::factory()->create(['lead_id' => $lead->id]);
    app(SiteBrandAssets::class)->refresh($site->fresh(['lead']));

    return [$site->fresh(), $user];
}

function saveEditorValue(User $user, Site $site, string $path, mixed $value)
{
    return test()->actingAs($user)->postJson(
        route('sites.edits.store', ['current_team' => $user->currentTeam->slug, 'site' => $site->id]),
        ['revision' => $site->revision, 'ops' => [['op' => 'set', 'path' => $path, 'value' => $value]]],
    );
}

/**
 * @param  array<string, mixed>  $changes
 */
function saveBusinessDetails(User $user, Lead $lead, array $changes)
{
    return test()->actingAs($user)->put(
        route('leads.profile.update', ['current_team' => $user->currentTeam->slug, 'lead' => $lead->id]),
        [...$lead->only(['name', 'category', 'description', 'phone', 'email', 'address', 'city']), 'vibe' => 'warm', ...$changes],
    )->assertSessionHasNoErrors();
}

it('keeps the generated icons and share card when the editor saves', function () {
    [$site, $user] = brandedSite();

    saveEditorValue($user, $site, 'headline', 'Roofs that stay dry')->assertOk();

    expect($site->fresh()->content['brand'])->toBe($site->content['brand']);
});

it('draws new icons and a new share card after the colour changes', function () {
    [$site, $user] = brandedSite();

    saveEditorValue($user, $site, 'accent', '#c41e3a')->assertOk();
    app(SiteRenderer::class)->render($site->fresh());

    $brand = $site->fresh()->content['brand'];

    expect($brand['og_image'])->not->toBe($site->content['brand']['og_image'])
        ->and(Storage::disk('public')->get($brand['favicon_svg']))->toContain('#C41E3A');
});

it('redraws them when the business name changes', function () {
    [$site, $user] = brandedSite();

    saveBusinessDetails($user, $site->lead, ['name' => 'Harbour Roofing and Exteriors']);

    expect($site->fresh()->content['brand']['og_image'])->not->toBe($site->content['brand']['og_image']);
});

it('leaves them alone when a detail they do not show changes', function () {
    [$site, $user] = brandedSite();

    saveBusinessDetails($user, $site->lead, ['phone' => '+1 512 555 0111']);

    expect($site->fresh()->content['brand'])->toBe($site->content['brand']);
});

it('redraws them when a logo is pulled from the business website', function () {
    Http::preventStrayRequests();
    Http::fake([
        '93.184.216.34/' => Http::response('<html><head><meta property="og:image" content="/logo.png"></head></html>'),
        '93.184.216.34/logo.png' => Http::response("\x89PNG\r\n\x1a\nfake"),
    ]);
    [$site, $user] = brandedSite(['website' => 'http://93.184.216.34/']);

    $this->actingAs($user)
        ->post(route('leads.brand.store', ['current_team' => $user->currentTeam->slug, 'lead' => $site->lead_id]))
        ->assertInertiaFlash('brand_pull.logoSaved', true);

    expect($site->fresh()->content['brand']['og_image'])->not->toBe($site->content['brand']['og_image']);
});
