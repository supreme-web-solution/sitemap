<?php

namespace App\Services\SiteBuilder;

use Illuminate\Support\Str;

/**
 * The website's own stylesheet and fonts, layered on top of the template.
 *
 * Unlike {@see SiteSectionCss}, which is limited to one section, this may restyle anything on
 * any page. The AI editor writes it when a change goes beyond one section.
 */
class SiteCustomCss
{
    public const MAX_LENGTH = 60000;

    public const MAX_FONTS = 3;

    /**
     * A Google Fonts family, optionally with weights: `Fraunces:wght@400;700`.
     */
    protected const FONT_PATTERN = '/^[A-Za-z][A-Za-z0-9 ]{1,40}(?::(?:ital,)?wght@[0-9,;.]{1,80})?$/';

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'custom_css' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_LENGTH],
            'custom_fonts' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_FONTS],
            'custom_fonts.*' => ['required', 'string', 'regex:'.self::FONT_PATTERN],
        ];
    }

    /**
     * Remove anything that could close the style tag, run script or load something unsafe.
     */
    public static function sanitize(string $css): string
    {
        $css = preg_replace('/<(?=[\/a-zA-Z!?])/', '', $css) ?? '';
        $css = preg_replace('/@(import|charset)\b[^;{}]*;?/i', '', $css) ?? '';
        $css = preg_replace('/expression\s*\(|javascript\s*:|-moz-binding|behavior\s*:\s*url/i', '', $css) ?? '';
        $css = preg_replace_callback(
            '/url\(\s*([\'"]?)(.*?)\1\s*\)/is',
            fn (array $match): string => preg_match('#^(https://|data:image/|/(?!/))#i', trim($match[2])) === 1 ? $match[0] : 'none',
            $css,
        ) ?? '';

        return Str::limit(trim($css), self::MAX_LENGTH, '');
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public static function stylesheet(array $content): string
    {
        $css = $content['custom_css'] ?? null;

        return is_string($css) ? self::sanitize($css) : '';
    }

    /**
     * @return list<string>
     */
    public static function fonts(mixed $fonts): array
    {
        return array_slice(array_values(array_unique(array_filter(
            is_array($fonts) ? $fonts : [],
            fn (mixed $font): bool => is_string($font) && preg_match(self::FONT_PATTERN, $font) === 1,
        ))), 0, self::MAX_FONTS);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public static function fontsUrl(array $content): ?string
    {
        $fonts = self::fonts($content['custom_fonts'] ?? null);

        if ($fonts === []) {
            return null;
        }

        $families = array_map(fn (string $font) => 'family='.str_replace(' ', '+', $font), $fonts);

        return 'https://fonts.googleapis.com/css2?'.implode('&', $families).'&display=swap';
    }
}
