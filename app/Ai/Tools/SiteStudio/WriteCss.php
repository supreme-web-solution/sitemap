<?php

namespace App\Ai\Tools\SiteStudio;

use App\Services\SiteBuilder\SiteCustomCss;
use App\Services\SiteBuilder\SiteSectionCss;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

class WriteCss extends SiteStudioTool
{
    public const SITE = 'site';

    public function description(): Stringable|string
    {
        return 'Write CSS. Scope "site" restyles anything on any page. A section scope holds rules for one part of the site and is read after the site stylesheet. Write long stylesheets in several calls using append.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'note' => $schema->string()->description('A short sentence the user sees.')->required(),
            'scope' => $schema->string()->enum([self::SITE, ...SiteSectionCss::keys()])->required(),
            'css' => $schema->string()->description('Complete CSS rules. Empty with mode "replace" clears this scope.')->required(),
            'mode' => $schema->string()->enum(['append', 'replace'])->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $scope = $this->text($request, 'scope');
        $css = $this->text($request, 'css');

        if ($scope !== self::SITE && ! in_array($scope, SiteSectionCss::keys(), true)) {
            throw new RuntimeException('Unknown scope. Use "site" or one of: '.implode(', ', SiteSectionCss::keys()).'.');
        }

        if (! $this->balanced($css)) {
            throw new RuntimeException('The braces do not match, which would break every rule after this one. Send complete rules.');
        }

        $clean = $scope === self::SITE ? SiteCustomCss::sanitize($css) : SiteSectionCss::sanitize($css);

        $this->run->workspace->writeCss($scope, $clean, $this->text($request, 'mode') !== 'replace');
        $this->run->changed($this->text($request, 'note'));

        $stored = $this->run->workspace->document();
        $total = Str::length((string) ($scope === self::SITE ? ($stored['custom_css'] ?? '') : ($stored['section_css'][$scope] ?? '')));
        $limit = $scope === self::SITE ? SiteCustomCss::MAX_LENGTH : SiteSectionCss::MAX_LENGTH;

        $removed = Str::length($clean) < Str::length($css)
            ? ' Some of it was removed: @import, @charset and addresses that are not https are not allowed. Load fonts with custom_fonts.'
            : '';

        return "Saved. This stylesheet now uses {$total} of {$limit} characters.{$removed}";
    }

    protected function balanced(string $css): bool
    {
        $bare = preg_replace(['#/\*.*?\*/#s', '#"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'#s'], '', $css) ?? $css;
        $depth = 0;

        foreach (str_split($bare) as $character) {
            $depth += match ($character) {
                '{' => 1,
                '}' => -1,
                default => 0,
            };

            if ($depth < 0) {
                return false;
            }
        }

        return $depth === 0 && ! str_contains($bare, '/*');
    }
}
