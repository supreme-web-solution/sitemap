<?php

namespace App\Services\SiteBuilder;

use Illuminate\Support\HtmlString;

/**
 * Optional animation on a website: the first screen arriving, sections appearing on scroll,
 * cards reacting to the pointer and moving photos.
 *
 * Everything is off until chosen, and visitors who ask their device for less motion see a still
 * page. The effects themselves live in `sites/partials/motion.blade.php`.
 */
class SiteMotion
{
    public const NONE = 'none';

    /** Sections besides the home page ones that can take their own scroll animation. */
    public const EXTRA_KEYS = ['cta'];

    /**
     * @var array<string, array<string, string>>
     */
    public const OPTIONS = [
        'load' => ['fade' => 'Fade in', 'rise' => 'Rise up', 'zoom' => 'Zoom in', 'slide' => 'Slide from the left'],
        'scroll' => ['fade' => 'Fade in', 'rise' => 'Rise up', 'zoom' => 'Zoom in', 'left' => 'Slide from the left', 'right' => 'Slide from the right', 'alternate' => 'Slide from alternate sides'],
        'speed' => ['slow' => 'Slow', 'fast' => 'Quick'],
        'hover' => ['lift' => 'Lift up', 'zoom' => 'Grow', 'glow' => 'Colour glow'],
    ];

    public const FLAGS = ['hero_zoom', 'parallax'];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [...array_keys(self::OPTIONS), ...self::FLAGS];
    }

    /**
     * Keep only known effects and switches that are on.
     *
     * @param  array<string, mixed>|null  $settings
     * @return array<string, string|true>
     */
    public static function clean(?array $settings): array
    {
        $clean = [];

        foreach (self::OPTIONS as $key => $allowed) {
            $value = $settings[$key] ?? null;

            if (is_string($value) && isset($allowed[$value])) {
                $clean[$key] = $value;
            }
        }

        foreach (self::FLAGS as $key) {
            if (filter_var($settings[$key] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $clean[$key] = true;
            }
        }

        return $clean;
    }

    /**
     * Keep only scroll animations chosen for one section: an effect, or none.
     *
     * @param  array<string, mixed>|null  $choices
     * @return array<string, string>
     */
    public static function cleanSections(?array $choices): array
    {
        return SiteDesign::cleanBySection($choices, [self::NONE, ...array_keys(self::OPTIONS['scroll'])], self::EXTRA_KEYS);
    }

    /**
     * Whether the page needs the animation styles and script at all.
     *
     * @param  array<string, mixed>  $content
     */
    public static function used(array $content): bool
    {
        $settings = self::clean($content['motion'] ?? null);
        unset($settings['speed']);

        return $settings !== []
            || array_diff(self::cleanSections($content['section_motion'] ?? null), [self::NONE]) !== [];
    }

    /**
     * The chosen effects as `data-motion-*` attributes for the page body.
     *
     * @param  array<string, mixed>  $content
     */
    public static function bodyAttributes(array $content): HtmlString
    {
        if (! self::used($content)) {
            return new HtmlString('');
        }

        $attributes = '';

        foreach (self::clean($content['motion'] ?? null) as $key => $value) {
            $attributes .= ' data-motion-'.str_replace('_', '-', $key).'="'.($value === true ? '1' : e($value)).'"';
        }

        return new HtmlString($attributes);
    }
}
