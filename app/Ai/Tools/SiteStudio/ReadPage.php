<?php

namespace App\Ai\Tools\SiteStudio;

use App\Ai\Support\SiteStudioRun;
use App\Services\SiteBuilder\SitePageReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class ReadPage extends SiteStudioTool
{
    public function __construct(SiteStudioRun $run, protected SitePageReader $reader = new SitePageReader)
    {
        parent::__construct($run);
    }

    public function description(): Stringable|string
    {
        return 'See one page as visitors would get it right now, including your changes: every element with its tag, id, classes, text, links and pictures.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Page path, for example "" for the home page, "about" or "services/roof-repair".')->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $path = trim($this->text($request, 'path'), '/');
        $this->run->working($path === '' ? __('Looking at the home page') : __('Looking at the :page page', ['page' => $path]));

        $html = $this->run->workspace->render($path);

        if ($html === null) {
            return 'There is no page at that address. Pages: '.implode(', ', array_map(
                fn (string $page) => $page === '' ? '"" (home)' : $page,
                $this->run->workspace->pagePaths(),
            ));
        }

        return $this->reader->outline($html);
    }
}
