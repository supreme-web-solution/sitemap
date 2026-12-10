<?php

use App\Actions\Sites\GenerateSite;
use App\Enums\SiteDesignStyle;
use App\Enums\SiteLayoutVariant;
use App\Enums\SiteTemplate;
use App\Enums\SiteVibe;
use App\Models\Lead;
use App\Models\Site;
use App\Models\SiteDesignTemplate;
use App\Services\SiteBuilder\SiteBrandAssets;
use App\Services\SiteBuilder\SiteDesignPicker;

function catalogDesign(string $name, SiteTemplate $template, array $industries): SiteDesignTemplate
{
    return SiteDesignTemplate::query()->create([
        'slug' => str($name)->slug(),
        'name' => $name,
        'base_template' => $template,
        'style' => SiteDesignStyle::Modern,
        'layout_variant' => SiteLayoutVariant::Standard,
        'industries' => $industries,
        'accent_color' => $template->defaultAccent(),
        'sort_order' => 0,
        'is_active' => true,
    ]);
}

beforeEach(function () {
    SiteDesignTemplate::query()->delete();
});

test('a dark design wins over a light one that fits the trade equally', function () {
    $light = catalogDesign('Modern Trade Services', SiteTemplate::ModernClean, ['plumbing', 'hvac']);
    $dark = catalogDesign('Editorial Dark Trades', SiteTemplate::EditorialDark, ['plumbing', 'roofing']);
    $lead = Lead::factory()->create(['name' => 'Foster Plumbing', 'category' => 'Plumber']);

    $scores = app(SiteDesignPicker::class)->scores($lead, SiteDesignTemplate::query()->get());

    expect($scores[$dark->id])->toBeGreaterThan($scores[$light->id])
        ->and(app(SiteDesignPicker::class)->pick($lead)->is($dark))->toBeTrue();
});

test('the plain default is never picked over a design that fits as well', function () {
    $default = catalogDesign(SiteDesignPicker::PLAIN_DEFAULT_NAME, SiteTemplate::ModernClean, ['dental']);
    $clinic = catalogDesign('Modern Minimal Clinic', SiteTemplate::ModernClean, ['dental']);
    $lead = Lead::factory()->create(['name' => 'Austin Smiles', 'category' => 'Dentist']);

    expect(app(SiteDesignPicker::class)->pick($lead)->is($clinic))->toBeTrue()
        ->and($default->exists)->toBeTrue();
});

test('a design the workspace just used gives way to another', function () {
    $first = catalogDesign('Editorial Dark One', SiteTemplate::EditorialDark, ['plumbing']);
    $second = catalogDesign('Editorial Dark Two', SiteTemplate::EditorialDark, ['plumbing']);
    $lead = Lead::factory()->create(['category' => 'Plumber']);
    $earlier = Lead::factory()->create(['team_id' => $lead->team_id]);
    Site::factory()->create(['lead_id' => $earlier->id, 'team_id' => $lead->team_id, 'design_template_id' => $first->id]);

    expect(app(SiteDesignPicker::class)->pick($lead)->is($second))->toBeTrue();
});

test('a new site is built with a picked design, but an owner\'s chosen style is kept', function () {
    $this->mock(SiteBrandAssets::class, fn ($mock) => $mock->shouldReceive('refresh')->andReturnUsing(fn (Site $site) => $site));
    $dark = catalogDesign('Editorial Dark Trades', SiteTemplate::EditorialDark, ['plumbing']);
    catalogDesign('Modern Trade Services', SiteTemplate::ModernClean, ['plumbing']);

    $picked = app(GenerateSite::class)->handle(Lead::factory()->create(['category' => 'Plumber']));

    expect($picked->design_template_id)->toBe($dark->id)
        ->and($picked->template)->toBe(SiteTemplate::EditorialDark);

    $chosen = app(GenerateSite::class)->handle(Lead::factory()->create(['category' => 'Plumber', 'vibe' => SiteVibe::Warm]));

    expect($chosen->design_template_id)->toBeNull()
        ->and($chosen->template)->toBe(SiteTemplate::WarmStudio);
});
