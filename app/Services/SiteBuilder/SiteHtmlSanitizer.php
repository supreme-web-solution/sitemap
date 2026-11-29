<?php

namespace App\Services\SiteBuilder;

use App\Services\Media\SiteImageStorage;
use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Keeps the layout HTML of custom blocks to plain, harmless markup.
 *
 * Only listed tags and attributes survive, and the result is written out afresh, so scripts,
 * forms, frames and event handlers can never reach a visitor.
 *
 * Pictures and links may use placeholders that are filled in when the page is drawn:
 * `photo:0` (a business photo), `service:1` (a service photo), `image:about_portrait`,
 * `page:services` (a page of the website) and `call:business` (the phone number).
 */
class SiteHtmlSanitizer
{
    public const MAX_LENGTH = 20000;

    protected const MAX_DEPTH = 30;

    /**
     * @var list<string>
     */
    protected const TAGS = [
        'a', 'abbr', 'address', 'article', 'aside', 'b', 'blockquote', 'br', 'caption', 'cite', 'dd', 'details', 'div', 'dl',
        'dt', 'em', 'figcaption', 'figure', 'footer', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img', 'li', 'mark',
        'ol', 'p', 'section', 'small', 'span', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th',
        'thead', 'time', 'tr', 'u', 'ul',
        'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon',
    ];

    /**
     * Tags removed together with everything inside them.
     *
     * @var list<string>
     */
    protected const REMOVED = [
        'applet', 'base', 'button', 'embed', 'foreignobject', 'form', 'frame', 'frameset', 'head', 'iframe', 'input', 'link',
        'math', 'meta', 'noembed', 'noframes', 'noscript', 'object', 'plaintext', 'script', 'select', 'style', 'template',
        'textarea', 'title', 'xmp',
    ];

    protected const VOID = ['br', 'hr', 'img'];

    protected const GLOBAL_ATTRIBUTES = ['class', 'id', 'title', 'role', 'style', 'aria-label', 'aria-hidden'];

    protected const SHAPE_ATTRIBUTES = ['fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'transform'];

    /**
     * @var array<string, list<string>>
     */
    protected const TAG_ATTRIBUTES = [
        'a' => ['href', 'target'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan', 'scope'],
        'details' => ['open'],
        'time' => ['datetime'],
        'svg' => ['viewbox', 'width', 'height', 'xmlns', ...self::SHAPE_ATTRIBUTES],
        'g' => self::SHAPE_ATTRIBUTES,
        'path' => ['d', 'fill-rule', 'clip-rule', ...self::SHAPE_ATTRIBUTES],
        'circle' => ['cx', 'cy', 'r', ...self::SHAPE_ATTRIBUTES],
        'ellipse' => ['cx', 'cy', 'rx', 'ry', ...self::SHAPE_ATTRIBUTES],
        'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry', ...self::SHAPE_ATTRIBUTES],
        'line' => ['x1', 'y1', 'x2', 'y2', ...self::SHAPE_ATTRIBUTES],
        'polyline' => ['points', ...self::SHAPE_ATTRIBUTES],
        'polygon' => ['points', ...self::SHAPE_ATTRIBUTES],
    ];

    /**
     * Return the safe form of a piece of HTML.
     *
     * @param  Closure(string): ?string|null  $resolve  turns a placeholder into a real address when drawing the page
     */
    public static function clean(string $html, ?Closure $resolve = null): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $output = '';

        foreach ($document->getElementsByTagName('body') as $body) {
            $output .= self::children($body, $resolve, 0);
        }

        return trim($output);
    }

    /**
     * Fill in the placeholders for one website.
     *
     * @param  list<string>  $photos
     * @param  list<array{image_url?: string}>  $services
     * @param  array<string, mixed>  $content
     */
    public static function render(string $html, SiteUrls $urls, ?string $phoneHref, array $photos, array $services, array $content): string
    {
        return self::clean($html, function (string $token) use ($urls, $phoneHref, $photos, $services, $content): ?string {
            [$kind, $name] = explode(':', $token, 2);

            return match ($kind) {
                'photo' => $photos[(int) $name] ?? null,
                'service' => $services[(int) $name]['image_url'] ?? null,
                'image' => is_string($content['images'][$name] ?? null)
                    ? app(SiteImageStorage::class)->url($content['images'][$name])
                    : null,
                'page' => $urls->to($name === 'home' ? '' : $name),
                'call' => $phoneHref,
                default => null,
            };
        });
    }

    protected static function children(DOMNode $node, ?Closure $resolve, int $depth): string
    {
        if ($depth > self::MAX_DEPTH) {
            return '';
        }

        $output = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $output .= htmlspecialchars($child->textContent, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::REMOVED, true)) {
                continue;
            }

            if (! in_array($tag, self::TAGS, true)) {
                $output .= self::children($child, $resolve, $depth + 1);

                continue;
            }

            $attributes = self::attributes($child, $tag, $resolve);

            if ($tag === 'img' && ! isset($attributes['src'])) {
                continue;
            }

            $output .= '<'.$tag;

            foreach ($attributes as $name => $value) {
                $output .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
            }

            $output .= '>';

            if (! in_array($tag, self::VOID, true)) {
                $output .= self::children($child, $resolve, $depth + 1).'</'.$tag.'>';
            }
        }

        return $output;
    }

    /**
     * @return array<string, string>
     */
    protected static function attributes(DOMElement $element, string $tag, ?Closure $resolve): array
    {
        $allowed = [...self::GLOBAL_ATTRIBUTES, ...(self::TAG_ATTRIBUTES[$tag] ?? [])];
        $clean = [];

        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->nodeName);

            if (! in_array($name, $allowed, true)) {
                continue;
            }

            $value = (string) $attribute->nodeValue;

            $value = match ($name) {
                'href' => self::address($value, '#^(https?://|mailto:|tel:|\#|/(?![/\\\\])|(page|call):)#i', $resolve) ?? '#',
                'src' => self::address($value, '#^(https://|/(?![/\\\\])|(photo|service|image):)#i', $resolve),
                'style' => self::style($value),
                'target' => $value === '_blank' ? $value : null,
                'id' => preg_match('/^[A-Za-z][\w-]{0,80}$/', $value) === 1 ? $value : null,
                default => $value,
            };

            if ($value !== null) {
                $clean[$name] = $value;
            }
        }

        if (isset($clean['target'])) {
            $clean['rel'] = 'noopener noreferrer';
        }

        return $clean;
    }

    protected static function address(string $value, string $pattern, ?Closure $resolve): ?string
    {
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $value) ?? '');

        if (preg_match($pattern, $value) !== 1) {
            return null;
        }

        if ($resolve !== null && preg_match('#^(photo|service|image|page|call):[\w/-]+$#', $value) === 1) {
            return $resolve($value);
        }

        return $value;
    }

    protected static function style(string $value): ?string
    {
        if (strlen($value) > 600 || preg_match('/url\s*\(|expression|javascript|behavior|-moz-binding|position\s*:\s*fixed|[@<\\\\]/i', $value) === 1) {
            return null;
        }

        return $value;
    }
}
