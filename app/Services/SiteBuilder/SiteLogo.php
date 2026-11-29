<?php

namespace App\Services\SiteBuilder;

/**
 * How the logo shows in the navigation bar and footer: its size, and whether the business
 * name sits beside it.
 *
 * A large header logo hangs below the navigation bar while the page is at the top, so the bar
 * keeps its height. It shrinks to fit inside the bar once the visitor scrolls.
 */
class SiteLogo
{
    public const SIZES = [
        'header_size' => ['min' => 32, 'max' => 220],
        'footer_size' => ['min' => 32, 'max' => 200],
    ];

    public const FLAGS = ['hide_header_name', 'hide_footer_name'];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [...array_keys(self::SIZES), ...self::FLAGS];
    }

    /**
     * Validation rules for the `logo_display` setting.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $rules = ['logo_display' => ['sometimes', 'nullable', 'array:'.implode(',', self::keys())]];

        foreach (self::SIZES as $key => $range) {
            $rules['logo_display.'.$key] = ['nullable', 'integer', 'between:'.$range['min'].','.$range['max']];
        }

        foreach (self::FLAGS as $key) {
            $rules['logo_display.'.$key] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    /**
     * Keep only sizes in range and switches that are on.
     *
     * @param  array<string, mixed>|null  $settings
     * @return array{header_size?: int, footer_size?: int, hide_header_name?: true, hide_footer_name?: true}
     */
    public static function clean(?array $settings): array
    {
        $clean = [];

        foreach (self::SIZES as $key => $range) {
            $value = filter_var($settings[$key] ?? null, FILTER_VALIDATE_INT);

            if (is_int($value) && $value >= $range['min'] && $value <= $range['max']) {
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
     * Whether the business name shows beside the logo in the header or footer.
     *
     * @param  array<string, mixed>  $content
     * @param  'header'|'footer'  $place
     */
    public static function showsName(array $content, string $place): bool
    {
        return ! isset(self::clean($content['logo_display'] ?? null)['hide_'.$place.'_name']);
    }

    /**
     * Body classes that switch on the custom sizes.
     *
     * @param  array<string, mixed>  $content
     */
    public static function bodyClasses(array $content): string
    {
        $settings = self::clean($content['logo_display'] ?? null);

        return implode(' ', array_keys(array_filter([
            'has-logo-size' => isset($settings['header_size']),
            'has-footer-logo-size' => isset($settings['footer_size']),
        ])));
    }

    /**
     * The chosen sizes as CSS variables. Empty when the logo is left at the template's size.
     *
     * @param  array<string, mixed>  $content
     */
    public static function css(array $content): string
    {
        $settings = self::clean($content['logo_display'] ?? null);
        $variables = [];

        if (isset($settings['header_size'])) {
            $variables[] = '--logo-size: '.$settings['header_size'].'px;';
        }

        if (isset($settings['footer_size'])) {
            $variables[] = '--footer-logo-size: '.$settings['footer_size'].'px;';
        }

        return $variables === [] ? '' : ':root { '.implode(' ', $variables).' }';
    }
}
