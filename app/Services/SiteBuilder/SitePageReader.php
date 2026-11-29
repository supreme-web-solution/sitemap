<?php

namespace App\Services\SiteBuilder;

use DOMDocument;
use DOMElement;
use DOMText;
use Illuminate\Support\Str;

/**
 * Turns a drawn page into something the AI editor can read: its structure and the style rules
 * that apply to chosen parts of it.
 */
class SitePageReader
{
    public const OUTLINE_LIMIT = 14000;

    public const STYLES_LIMIT = 16000;

    /**
     * An indented list of the page's elements with their classes, text, links and pictures.
     */
    public function outline(string $html): string
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);

        if (! $body instanceof DOMElement) {
            return '';
        }

        $lines = [];
        $this->walk($body, 0, $lines);

        return $this->limit(implode("\n", $lines), self::OUTLINE_LIMIT);
    }

    /**
     * The style rules whose selectors mention any of the search terms, in the order the browser
     * reads them, so a later rule wins over an earlier one of the same strength.
     */
    public function styles(string $html, string $search): string
    {
        preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $matches);

        $css = preg_replace('#/\*.*?\*/#s', '', implode("\n", $matches[1])) ?? '';
        $terms = array_values(array_filter(preg_split('/[,\s]+/', strtolower($search)) ?: []));

        $found = $this->filter($css, $terms === [] ? [':root', 'body'] : $terms);

        return $found === ''
            ? 'No style rules mention that. Try a class name or id from the page outline.'
            : $this->limit($found, self::STYLES_LIMIT);
    }

    /**
     * @param  list<string>  $lines
     */
    protected function walk(DOMElement $element, int $depth, array &$lines): void
    {
        $tag = strtolower($element->nodeName);

        if (in_array($tag, ['script', 'style', 'noscript', 'template'], true)) {
            return;
        }

        $line = str_repeat(' ', min($depth, 12)).$tag;

        if ($element->getAttribute('id') !== '') {
            $line .= '#'.$element->getAttribute('id');
        }

        foreach (array_slice(array_filter(preg_split('/\s+/', $element->getAttribute('class')) ?: []), 0, 6) as $class) {
            $line .= '.'.$class;
        }

        foreach (['href' => 'href', 'src' => 'src', 'data-sec-style' => 'background', 'style' => 'style'] as $attribute => $label) {
            $value = $element->getAttribute($attribute);

            if ($value !== '') {
                $line .= ' '.$label.'="'.Str::limit(str_starts_with($value, 'data:') ? 'data:…' : $value, 90, '…').'"';
            }
        }

        $text = '';

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMText) {
                $text .= ' '.$child->textContent;
            }
        }

        $text = Str::squish($text);

        if ($text !== '') {
            $line .= ' "'.Str::limit($text, 90, '…').'"';
        }

        $lines[] = $line;

        // Drawings are long and tell the reader nothing.
        if ($tag === 'svg') {
            return;
        }

        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $this->walk($child, $depth + 1, $lines);
            }
        }
    }

    /**
     * @param  list<string>  $terms
     */
    protected function filter(string $css, array $terms): string
    {
        $found = [];

        foreach ($this->blocks($css) as [$selector, $body]) {
            if (preg_match('/^@(media|supports|container|layer)\b/i', $selector) === 1) {
                $inner = $this->filter($body, $terms);

                if ($inner !== '') {
                    $found[] = $selector." {\n".$inner."\n}";
                }

                continue;
            }

            if (Str::contains(strtolower($selector), $terms)) {
                $found[] = $selector.' { '.Str::squish($body).' }';
            }
        }

        return implode("\n", $found);
    }

    /**
     * Split a stylesheet into its top level rules.
     *
     * @return list<array{string, string}> selector and body pairs
     */
    protected function blocks(string $css): array
    {
        $blocks = [];
        $depth = 0;
        $quote = null;
        $selector = '';
        $body = '';
        $length = strlen($css);

        for ($i = 0; $i < $length; $i++) {
            $character = $css[$i];

            if ($quote !== null) {
                if ($character === $quote && $css[$i - 1] !== '\\') {
                    $quote = null;
                }
            } elseif ($character === '"' || $character === "'") {
                $quote = $character;
            } elseif ($character === '{') {
                if ($depth++ === 0) {
                    continue;
                }
            } elseif ($character === '}') {
                if (--$depth <= 0) {
                    $blocks[] = [Str::squish($selector), trim($body)];
                    $depth = 0;
                    $selector = $body = '';

                    continue;
                }
            } elseif ($character === ';' && $depth === 0) {
                $selector = '';

                continue;
            }

            if ($depth === 0) {
                $selector .= $character;
            } else {
                $body .= $character;
            }
        }

        return $blocks;
    }

    protected function limit(string $text, int $limit): string
    {
        return Str::length($text) <= $limit
            ? $text
            : Str::substr($text, 0, $limit)."\n… (cut off here; ask for something narrower to see the rest)";
    }
}
