<?php

namespace App\Services\SiteBuilder;

use App\Enums\SiteTemplate;
use App\Models\Lead;
use App\Models\Site;
use App\Models\SiteDesignTemplate;

class DraftPreviewSite
{
    /**
     * Build an unsaved site the renderer can draw from draft copy and a template.
     *
     * Reviews are omitted so theme comparison stays fast and focused on layout.
     *
     * @param  array<string, mixed>  $content
     */
    public function make(Lead $lead, SiteTemplate $template, array $content, ?SiteDesignTemplate $design, string $fallbackSlug): Site
    {
        $lead->loadMissing(['team', 'site']);
        $lead->setRelation('reviews', $lead->reviews()->getModel()->newCollection());

        $sections = is_array($content['sections'] ?? null) ? $content['sections'] : [];
        $content['sections'] = array_values(array_filter(
            $sections,
            fn (mixed $section): bool => $section !== 'reviews',
        ));

        $site = new Site;
        $site->forceFill([
            'team_id' => $lead->team_id,
            'lead_id' => $lead->id,
            'slug' => $lead->site?->slug ?? $fallbackSlug,
            'template' => $template,
            'content' => $content,
            'design_template_id' => $design?->id,
        ]);
        $site->setRelation('designTemplate', $design);
        $site->setRelation('lead', $lead);
        $site->setRelation('team', $lead->team);

        return $site;
    }
}
