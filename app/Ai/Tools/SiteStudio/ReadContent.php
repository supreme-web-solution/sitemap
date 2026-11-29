<?php

namespace App\Ai\Tools\SiteStudio;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Stringable;

class ReadContent extends SiteStudioTool
{
    protected const LIMIT = 24000;

    public function description(): Stringable|string
    {
        return 'Read saved values in full: a content path such as "about", "services", "custom_css" or "custom_sections.offer", or "blog" for the list of posts and "blog:their-slug" for one post.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $path = $this->text($request, 'path');
        $this->run->working(__('Reading your content'));

        if ($path === 'blog') {
            $value = array_map(
                fn (array $post) => ['title' => $post['title'], 'published' => $post['published']],
                $this->run->workspace->posts(),
            );
        } elseif (str_starts_with($path, 'blog:')) {
            $value = $this->run->workspace->posts()[Str::after($path, 'blog:')] ?? null;
        } else {
            $document = $this->run->workspace->document();
            $value = $path === '' ? $document : Arr::get($document, $path);
        }

        if ($value === null) {
            return 'Nothing is saved there.';
        }

        $json = (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return Str::limit($json, self::LIMIT, "\n… (cut off; ask for a narrower path)");
    }
}
