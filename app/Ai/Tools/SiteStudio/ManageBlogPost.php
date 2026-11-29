<?php

namespace App\Ai\Tools\SiteStudio;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Stringable;

class ManageBlogPost extends SiteStudioTool
{
    public function description(): Stringable|string
    {
        return 'Write a new blog post or change one. Deleting posts is not possible; unpublish instead.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'note' => $schema->string()->description('A short sentence the user sees.')->required(),
            'slug' => $schema->string()->description('The slug of the post to change. Leave empty for a new post.'),
            'title' => $schema->string(),
            'excerpt' => $schema->string(),
            'body' => $schema->string()->description('Plain text; separate paragraphs with a blank line.'),
            'publish' => $schema->boolean()->description('Whether visitors can read it. New posts are drafts unless the user asked for them to be published.'),
        ];
    }

    protected function run(Request $request): string
    {
        $posts = $this->run->workspace->posts();
        $slug = $this->text($request, 'slug');
        $isNew = ! isset($posts[$slug]);

        $given = array_filter([
            'title' => $this->text($request, 'title'),
            'excerpt' => $this->text($request, 'excerpt'),
            'body' => $this->text($request, 'body'),
        ], fn (string $value) => $value !== '');

        $presence = $isNew ? 'required' : 'sometimes';

        Validator::validate($given, [
            'title' => [$presence, 'string', 'max:120'],
            'excerpt' => ['sometimes', 'string', 'max:300'],
            'body' => [$presence, 'string', 'max:20000'],
        ]);

        if ($isNew) {
            $base = Str::limit(Str::slug($slug ?: ($given['title'] ?? '')) ?: 'post', 120, '');
            $slug = $base;

            for ($counter = 2; isset($posts[$slug]) || $this->run->workspace->site->posts()->where('slug', $slug)->exists(); $counter++) {
                $slug = $base.'-'.$counter;
            }

            $given['published_at'] = null;
        }

        $publish = $request['publish'] ?? null;

        if ($publish !== null) {
            $given['published_at'] = filter_var($publish, FILTER_VALIDATE_BOOLEAN) ? now() : null;
        }

        $this->run->workspace->savePost($slug, $given);
        $this->run->changed($this->text($request, 'note'));

        $blogOff = ! in_array('blog', $this->run->workspace->document()['pages'] ?? [], true);

        return "Saved the post \"{$slug}\".".($blogOff ? ' The blog page is switched off; add "blog" to "pages" if visitors should see it.' : '');
    }
}
