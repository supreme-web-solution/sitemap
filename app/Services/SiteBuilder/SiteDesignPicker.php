<?php

namespace App\Services\SiteBuilder;

use App\Enums\SiteTemplate;
use App\Models\Lead;
use App\Models\Site;
use App\Models\SiteDesignTemplate;
use Illuminate\Support\Collection;

/**
 * Chooses a design from the catalog for a new site, on purpose rather than by default.
 *
 * Each active design is scored on how well its industries fit the business, a preference for the dark
 * themes, and how often the workspace used it recently, so sites look right for the trade, lean dark, and
 * don't all come out the same. Ties are broken at random.
 */
class SiteDesignPicker
{
    /**
     * Points for a design whose industries match the business.
     */
    public const INDUSTRY_MATCH = 3;

    /**
     * Points for a dark theme, the preferred look.
     */
    public const DARK_THEME = 3;

    /**
     * Points taken off the plain catalog default, so it is only chosen when it truly fits best.
     */
    public const PLAIN_DEFAULT = -2;

    /**
     * Points taken off for each time the workspace used the design among its recent sites.
     */
    public const RECENT_USE = -2;

    /**
     * How many of the workspace's latest sites count as recent.
     */
    public const RECENT_SITES = 6;

    /**
     * The catalog entry that every site used to fall back to.
     */
    public const PLAIN_DEFAULT_NAME = 'Modern Clean Pro';

    public function pick(Lead $lead): ?SiteDesignTemplate
    {
        $designs = SiteDesignTemplate::query()->active()->ordered()->get();

        if ($designs->isEmpty()) {
            return null;
        }

        $scores = $this->scores($lead, $designs);
        $best = max($scores);

        return $designs
            ->filter(fn (SiteDesignTemplate $design) => $scores[$design->id] === $best)
            ->random();
    }

    /**
     * Score every design for this lead.
     *
     * @param  Collection<int, SiteDesignTemplate>  $designs
     * @return array<int, int> scores keyed by design id
     */
    public function scores(Lead $lead, Collection $designs): array
    {
        $recentUses = $this->recentUses($lead);
        $businessStems = $this->stems(implode(' ', array_filter([$lead->category, $lead->name])));

        return $designs->mapWithKeys(function (SiteDesignTemplate $design) use ($recentUses, $businessStems) {
            $score = 0;

            if (array_intersect($this->stems(implode(' ', $design->industries ?? [])), $businessStems) !== []) {
                $score += self::INDUSTRY_MATCH;
            }

            if ($design->base_template === SiteTemplate::EditorialDark) {
                $score += self::DARK_THEME;
            }

            if ($design->name === self::PLAIN_DEFAULT_NAME) {
                $score += self::PLAIN_DEFAULT;
            }

            $score += self::RECENT_USE * ($recentUses[$design->id] ?? 0);

            return [$design->id => $score];
        })->all();
    }

    /**
     * How often each design appears among the workspace's latest sites.
     *
     * @return array<int, int>
     */
    protected function recentUses(Lead $lead): array
    {
        return Site::query()
            ->where('team_id', $lead->team_id)
            ->whereNotNull('design_template_id')
            ->latest('id')
            ->limit(self::RECENT_SITES)
            ->pluck('design_template_id')
            ->countBy()
            ->all();
    }

    /**
     * Word stems, so "plumber" matches "plumbing" and "dentist" matches "dental".
     *
     * @return list<string>
     */
    protected function stems(string $text): array
    {
        preg_match_all('/[a-z]{4,}/', mb_strtolower($text), $words);

        return array_values(array_unique(array_map(fn (string $word) => substr($word, 0, 4), $words[0])));
    }
}
