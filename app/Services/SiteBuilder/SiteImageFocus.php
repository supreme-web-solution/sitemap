<?php

namespace App\Services\SiteBuilder;

/**
 * Which part of a cropped photo stays in view, chosen by hand in the visual editor.
 *
 * Positions follow the photo rather than the slot, so the same photo is framed the same way
 * in a banner, a card or the gallery, and a replaced photo starts centred again.
 *
 * A photo shaped like its frame has nothing to move, so it can also be zoomed in. The zoom
 * is clipped back to the frame, so it works in any template without its help.
 */
class SiteImageFocus
{
    public const MAX_ENTRIES = 60;

    public const MAX_ZOOM = 200;

    /**
     * Characters that could end the quoted CSS selector or the style tag.
     */
    protected const UNSAFE_SOURCE = '/["\\\\<>\r\n]/';

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'image_focus' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_ENTRIES],
            'image_focus.*' => ['required', 'array:src,x,y,zoom'],
            'image_focus.*.src' => ['required', 'string', 'max:2048', 'not_regex:'.self::UNSAFE_SOURCE],
            'image_focus.*.x' => ['required', 'integer', 'between:0,100'],
            'image_focus.*.y' => ['required', 'integer', 'between:0,100'],
            'image_focus.*.zoom' => ['sometimes', 'integer', 'between:100,'.self::MAX_ZOOM],
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public static function css(array $content): string
    {
        $rules = [];

        foreach ((array) ($content['image_focus'] ?? []) as $focus) {
            $src = $focus['src'] ?? null;

            if (! is_string($src) || $src === '' || preg_match(self::UNSAFE_SOURCE, $src)) {
                continue;
            }

            $x = max(0, min(100, (int) ($focus['x'] ?? 50)));
            $y = max(0, min(100, (int) ($focus['y'] ?? 50)));

            $rules[] = sprintf(
                'img[src="%s"] { object-position: %d%% %d%% !important; %s}',
                $src,
                $x,
                $y,
                self::zoomCss($x, $y, (int) ($focus['zoom'] ?? 100)),
            );
        }

        return implode("\n", $rules);
    }

    /**
     * Enlarge around the chosen point, using `scale` so template animations on `transform` still run.
     */
    protected static function zoomCss(int $x, int $y, int $zoom): string
    {
        $zoom = max(100, min(self::MAX_ZOOM, $zoom));

        if ($zoom === 100) {
            return '';
        }

        $hidden = 1 - 100 / $zoom;

        return sprintf(
            'scale: %s !important; transform-origin: %d%% %d%% !important; clip-path: inset(%s%% %s%% %s%% %s%%) !important; ',
            round($zoom / 100, 2),
            $x,
            $y,
            round($y * $hidden, 2),
            round((100 - $x) * $hidden, 2),
            round((100 - $y) * $hidden, 2),
            round($x * $hidden, 2),
        );
    }
}
