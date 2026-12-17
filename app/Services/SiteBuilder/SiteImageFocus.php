<?php

namespace App\Services\SiteBuilder;

/**
 * Which part of a cropped photo stays in view, chosen by hand in the visual editor.
 *
 * Positions follow the photo rather than the slot, so the same photo is framed the same way
 * in a banner, a card or the gallery, and a replaced photo starts centred again.
 */
class SiteImageFocus
{
    public const MAX_ENTRIES = 60;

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
            'image_focus.*' => ['required', 'array:src,x,y'],
            'image_focus.*.src' => ['required', 'string', 'max:2048', 'not_regex:'.self::UNSAFE_SOURCE],
            'image_focus.*.x' => ['required', 'integer', 'between:0,100'],
            'image_focus.*.y' => ['required', 'integer', 'between:0,100'],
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

            $rules[] = sprintf(
                'img[src="%s"] { object-position: %d%% %d%% !important; }',
                $src,
                max(0, min(100, (int) ($focus['x'] ?? 50))),
                max(0, min(100, (int) ($focus['y'] ?? 50))),
            );
        }

        return implode("\n", $rules);
    }
}
