<?php

namespace App\Models;

use App\Enums\SiteDesignStyle;
use App\Enums\SiteLayoutVariant;
use App\Enums\SiteTemplate;
use App\Services\SiteBuilder\SectionVariants;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property SiteTemplate $base_template
 * @property SiteDesignStyle $style
 * @property SiteLayoutVariant $layout_variant
 * @property array<string, string>|null $variants
 * @property list<string> $industries
 * @property string $accent_color
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_active
 */
#[Fillable(['slug', 'name', 'base_template', 'style', 'layout_variant', 'variants', 'industries', 'accent_color', 'description', 'sort_order', 'is_active'])]
class SiteDesignTemplate extends Model
{
    /**
     * @param  Builder<SiteDesignTemplate>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<SiteDesignTemplate>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * @param  Builder<SiteDesignTemplate>  $query
     */
    public function scopeFiltered(Builder $query, ?string $industry = null, ?string $style = null, ?string $palette = null): void
    {
        if (filled($industry)) {
            $needle = mb_strtolower(trim($industry));
            $query->where('industries', 'like', '%'.$needle.'%');
        }

        if (filled($style)) {
            $query->where('style', $style);
        }

        if (filled($palette)) {
            $query->where('accent_color', 'like', '%'.ltrim($palette, '#').'%');
        }
    }

    /**
     * The underlying Blade theme this catalog entry renders with.
     */
    public function siteTemplate(): SiteTemplate
    {
        return $this->base_template;
    }

    /**
     * Give drafted site content this design's accent colour and section layouts.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public function applyTo(array $content): array
    {
        if (in_array($this->accent_color, $this->base_template->palette(), true)) {
            $content['accent'] = $this->accent_color;
        }

        $content['variants'] = SectionVariants::withDefaults($this->variants);

        return $content;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_template' => SiteTemplate::class,
            'style' => SiteDesignStyle::class,
            'layout_variant' => SiteLayoutVariant::class,
            'variants' => 'array',
            'industries' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
