<?php

namespace App\Ai\Tools\SiteStudio;

use App\Services\SiteBuilder\CustomHomeSection;
use App\Services\SiteBuilder\SiteContentSchema;
use App\Services\SiteBuilder\SiteHtmlSanitizer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

class WriteBlock extends SiteStudioTool
{
    public const HOME_SECTION = 'home_section';

    public const PAGE_BLOCK = 'page_block';

    public const CUSTOM_PAGE = 'custom_page';

    public function description(): Stringable|string
    {
        return 'Write a section with your own HTML layout: a new or replacement section on the home page, an extra block at the bottom of another page, or the body layout of a landing or location page. Send empty html to remove it.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'note' => $schema->string()->description('A short sentence the user sees.')->required(),
            'where' => $schema->string()->enum([self::HOME_SECTION, self::PAGE_BLOCK, self::CUSTOM_PAGE])->required(),
            'id' => $schema->string()->description('home_section: a short id such as "offer". page_block: one of '.implode(', ', SiteContentSchema::PAGE_BLOCKS).'. custom_page: the page slug.')->required(),
            'html' => $schema->string()->description('The markup, without the outer section and container, which are added for you.')->required(),
            'label' => $schema->string()->description('home_section only: a short name for the section.'),
            'headline' => $schema->string()->description('home_section only: the section heading, used as its name.'),
            'position' => $schema->integer()->description('home_section only: where a new section goes in "sections", counting from 0. It goes last when left out.'),
        ];
    }

    protected function run(Request $request): string
    {
        $where = $this->text($request, 'where');
        $id = $this->text($request, 'id');
        $html = $this->text($request, 'html');

        if (strlen($html) > SiteHtmlSanitizer::MAX_LENGTH) {
            throw new RuntimeException('The markup is longer than '.SiteHtmlSanitizer::MAX_LENGTH.' characters. Split it into two sections.');
        }

        $message = match ($where) {
            self::HOME_SECTION => $this->homeSection($request, $id, $html),
            self::PAGE_BLOCK => $this->pageBlock($id, $html),
            self::CUSTOM_PAGE => $this->customPage($id, $html),
            default => throw new RuntimeException('Unknown place for a block.'),
        };

        $this->run->changed($this->text($request, 'note'));

        return $message.$this->warning($html);
    }

    protected function homeSection(Request $request, string $id, string $html): string
    {
        $id = Str::limit(Str::slug(Str::after($id, CustomHomeSection::PREFIX)), 60, '');

        if ($id === '') {
            throw new RuntimeException('Give the section a short id.');
        }

        $key = CustomHomeSection::keyFromId($id);
        $document = $this->run->workspace->document();
        $sections = array_values($document['sections'] ?? []);
        $position = array_search($key, $sections, true);

        if ($html === '') {
            $operations = $position === false ? [] : [['op' => 'remove', 'path' => 'sections', 'index' => $position]];
            $operations[] = ['op' => 'set', 'path' => 'custom_sections.'.$id, 'value' => null];
            $this->run->workspace->apply($operations);

            return "Removed the section {$key}.";
        }

        $existing = $document['custom_sections'][$id] ?? [];
        $headline = $this->text($request, 'headline') ?: ($existing['headline'] ?? Str::headline($id));
        $label = $this->text($request, 'label') ?: ($existing['label'] ?? Str::headline($id));

        $operations = [[
            'op' => 'set',
            'path' => 'custom_sections.'.$id,
            'value' => [
                'label' => Str::limit($label, 40, ''),
                'headline' => Str::limit($headline, 120, ''),
                'html' => $html,
            ],
        ]];

        if ($position === false) {
            $wanted = $request['position'] ?? null;
            $index = is_numeric($wanted) ? max(0, min((int) $wanted, count($sections))) : count($sections);
            $operations[] = ['op' => 'insert', 'path' => 'sections', 'index' => $index, 'value' => $key];
        }

        $this->run->workspace->apply($operations);

        return "Saved the home page section {$key}. On the page it is #custom-{$id}.";
    }

    protected function pageBlock(string $page, string $html): string
    {
        if (! in_array($page, SiteContentSchema::PAGE_BLOCKS, true)) {
            throw new RuntimeException('Blocks can go on these pages: '.implode(', ', SiteContentSchema::PAGE_BLOCKS).'. For the home page, write a home_section.');
        }

        $this->run->workspace->apply([['op' => 'set', 'path' => 'page_blocks.'.$page, 'value' => $html]]);

        return "Saved. On the page it is .page-block--{$page}.";
    }

    protected function customPage(string $slug, string $html): string
    {
        $pages = array_values($this->run->workspace->document()['custom_pages'] ?? []);

        foreach ($pages as $index => $page) {
            if (($page['slug'] ?? '') === $slug) {
                $this->run->workspace->apply([['op' => 'set', 'path' => "custom_pages.{$index}.html", 'value' => $html]]);

                return 'Saved. On the page it is .page-layout.';
            }
        }

        throw new RuntimeException('There is no landing or location page with that slug. Create it with EditSite first.');
    }

    /**
     * Mention markup that was dropped, so the model does not believe it is on the page.
     */
    protected function warning(string $html): string
    {
        preg_match_all('#<(script|style|form|input|button|iframe|textarea|select|video|audio|canvas|link|object|embed)\b#i', $html, $matches);
        $dropped = array_unique(array_map(strtolower(...), $matches[1]));

        return $dropped === []
            ? ''
            : ' These tags are not allowed and were removed: '.implode(', ', $dropped).'. Put styles in WriteCss and use links for buttons.';
    }
}
