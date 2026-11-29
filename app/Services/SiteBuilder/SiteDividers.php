<?php

namespace App\Services\SiteBuilder;

/**
 * Shaped edges between page sections (angles, waves, curves) and alternating section colours.
 *
 * A divider belongs to the section below it: that section reaches up over the one above and its
 * top edge is cut to the shape. Whatever sits above shows through, so a divider suits any pair
 * of colours or photos.
 */
class SiteDividers
{
    public const NONE = 'none';

    /** Sections besides the home page ones that can take a divider. */
    public const EXTRA_KEYS = ['cta', 'footer'];

    /**
     * Each path fills the part of a 1200x100 strip that belongs to the lower section.
     *
     * @var array<string, array{label: string, path: string}>
     */
    public const SHAPES = [
        'slant' => ['label' => 'Angle', 'path' => 'M0,100 L1200,0 V100 Z'],
        'slant-reverse' => ['label' => 'Angle, other way', 'path' => 'M0,0 L1200,100 H0 Z'],
        'wave' => ['label' => 'Wave', 'path' => 'M0,50 C150,100 350,100 600,50 C850,0 1050,0 1200,50 V100 H0 Z'],
        'wave-reverse' => ['label' => 'Wave, other way', 'path' => 'M0,50 C150,0 350,0 600,50 C850,100 1050,100 1200,50 V100 H0 Z'],
        'curve' => ['label' => 'Curve up', 'path' => 'M0,100 Q600,-100 1200,100 Z'],
        'curve-down' => ['label' => 'Curve down', 'path' => 'M0,0 Q600,200 1200,0 V100 H0 Z'],
        'arrow' => ['label' => 'Point', 'path' => 'M0,100 L600,0 L1200,100 Z'],
        'arrow-down' => ['label' => 'Notch', 'path' => 'M0,0 L600,100 L1200,0 V100 H0 Z'],
        'zigzag' => ['label' => 'Zigzag', 'path' => 'M0,100 L50,30 L100,100 L150,30 L200,100 L250,30 L300,100 L350,30 L400,100 L450,30 L500,100 L550,30 L600,100 L650,30 L700,100 L750,30 L800,100 L850,30 L900,100 L950,30 L1000,100 L1050,30 L1100,100 L1150,30 L1200,100 Z'],
    ];

    /**
     * Section colours that take turns down the home page.
     *
     * @var array<string, array{label: string, styles: array{string, string}}>
     */
    public const COLOURS = [
        'brand' => ['label' => 'Plain, then brand colour', 'styles' => ['light', 'accent']],
        'brand-first' => ['label' => 'Brand colour, then plain', 'styles' => ['accent', 'light']],
        'tint' => ['label' => 'Plain, then soft tint', 'styles' => ['light', 'tint']],
        'dark' => ['label' => 'Plain, then dark', 'styles' => ['light', 'dark']],
    ];

    /**
     * Keep only a known site-wide shape and colour pattern.
     *
     * @param  array<string, mixed>|null  $settings
     * @return array{shape?: string, colors?: string}
     */
    public static function clean(?array $settings): array
    {
        $clean = [];

        foreach (['shape' => self::SHAPES, 'colors' => self::COLOURS] as $key => $allowed) {
            $value = $settings[$key] ?? null;

            if (is_string($value) && isset($allowed[$value])) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * Keep only dividers chosen for one section: a shape, or none.
     *
     * @param  array<string, mixed>|null  $choices
     * @return array<string, string>
     */
    public static function cleanSections(?array $choices): array
    {
        return SiteDesign::cleanBySection($choices, [self::NONE, ...array_keys(self::SHAPES)], self::EXTRA_KEYS);
    }

    /**
     * The background style each home section takes from the colour pattern.
     *
     * @param  array<string, mixed>  $content
     * @param  list<string>  $sections  home sections in the order they appear
     * @return array<string, string>
     */
    public static function rhythm(array $content, array $sections): array
    {
        $colors = self::clean($content['dividers'] ?? null)['colors'] ?? null;

        if ($colors === null) {
            return [];
        }

        $rhythm = [];

        foreach ($sections as $position => $section) {
            $rhythm[$section] = self::COLOURS[$colors]['styles'][$position % 2];
        }

        return $rhythm;
    }

    /**
     * The CSS that draws the chosen dividers. Empty when the site has none.
     *
     * @param  array<string, mixed>  $content
     */
    public static function css(array $content): string
    {
        $default = self::clean($content['dividers'] ?? null)['shape'] ?? null;
        $chosen = self::cleanSections($content['section_dividers'] ?? null);
        $shapes = array_values(array_unique(array_filter(
            [$default, ...array_values($chosen)],
            fn (?string $shape) => $shape !== null && $shape !== self::NONE,
        )));

        if ($shapes === []) {
            return '';
        }

        $own = ':not([data-divider="none"])';
        $targets = [
            'main > div[data-divider]'.$own.' > section',
            'main > section[data-divider]'.$own,
            '.cta-band[data-divider]'.$own,
            '.site-footer[data-divider]'.$own,
        ];

        if ($default !== null) {
            array_push(
                $targets,
                'body[data-divider] main > section.block:not([data-divider])',
                'body[data-divider] main > div:not([data-divider]) > section.block',
                'body[data-divider] > .cta-band:not([data-divider])',
                'body[data-divider] > .site-footer:not([data-divider])',
            );
        }

        $rules = ['body { --sd-h: clamp(1.5rem, 4.5vw, 3rem); }'];

        foreach ($shapes as $shape) {
            $rules[] = '[data-divider="'.$shape.'"] { --sd-mask: url("'.self::mask($shape).'"); }';
        }

        $selector = implode(', ', $targets);
        // Zero specificity, so a section keeps its own background and only see-through ones are filled.
        $rules[] = ':where('.$selector.') { background-color: var(--bg, var(--cream, #fff)); }';
        $rules[] = $selector.' { position: relative; z-index: 1; margin-top: calc(-1 * var(--sd-h)); border-top: var(--sd-h) solid transparent !important;'
            .' -webkit-mask-image: var(--sd-mask), linear-gradient(#000, #000); mask-image: var(--sd-mask), linear-gradient(#000, #000);'
            // The two mask layers overlap slightly, so no hairline shows where they meet.
            .' -webkit-mask-size: 100% var(--sd-h), 100% calc(100% - var(--sd-h) + 2px); mask-size: 100% var(--sd-h), 100% calc(100% - var(--sd-h) + 2px);'
            .' -webkit-mask-position: left top, left bottom; mask-position: left top, left bottom;'
            .' -webkit-mask-repeat: no-repeat; mask-repeat: no-repeat; }';
        // The short strip under the main photo needs room, or the shaped edge covers its text.
        $strips = ['main > .trust:has(+ [data-divider]'.$own.')'];

        if ($default !== null) {
            $strips[] = 'body[data-divider] main > .trust:has(+ :not([data-divider]))';
        }

        $rules[] = implode(', ', $strips).' { padding-bottom: calc(1.5rem + var(--sd-h)); }';
        // A photo behind the banner has to reach into the shaped edge too.
        $rules[] = '.cta-v-photo .cta-band[data-divider]'.$own.'::before, body[data-divider].cta-v-photo > .cta-band:not([data-divider])::before { top: calc(-1 * var(--sd-h)); }';
        $rules[] = '.cta-v-photo .cta-band[data-divider]'.$own.' .cta-band__media, body[data-divider].cta-v-photo > .cta-band:not([data-divider]) .cta-band__media { top: calc(-1 * var(--sd-h)); height: calc(100% + var(--sd-h)); }';

        return implode("\n", $rules);
    }

    protected static function mask(string $shape): string
    {
        return 'data:image/svg+xml,'.rawurlencode(
            "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1200 100' preserveAspectRatio='none'><path d='".self::SHAPES[$shape]['path']."'/></svg>",
        );
    }
}
