<?php

namespace App\Ai\Tools\SiteStudio;

use App\Ai\Support\SiteStudioRun;
use App\Services\SiteBuilder\SitePageReader;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Stringable;

class ReadStyles extends SiteStudioTool
{
    public function __construct(SiteStudioRun $run, protected SitePageReader $reader = new SitePageReader)
    {
        parent::__construct($run);
    }

    public function description(): Stringable|string
    {
        return 'Read the style rules that are live on a page and mention any of your search terms (class names, ids or tags), including screen-size rules. Use it before writing CSS so your selectors are strong enough to win.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('Page path, "" for the home page.')->required(),
            'search' => $schema->string()->description('Space separated terms, for example ".hero .btn #services".')->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $this->run->working(__('Checking the current styles'));

        $html = $this->run->workspace->render($this->text($request, 'path'));

        return $html === null
            ? 'There is no page at that address.'
            : $this->reader->styles($html, $this->text($request, 'search'));
    }
}
