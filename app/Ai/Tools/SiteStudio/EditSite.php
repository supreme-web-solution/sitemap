<?php

namespace App\Ai\Tools\SiteStudio;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

class EditSite extends SiteStudioTool
{
    public function description(): Stringable|string
    {
        return 'Change wording, settings, lists, layout choices, colours and pages. Operations are applied together and saved only if the whole website is still valid.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'note' => $schema->string()->description('A short sentence the user sees, for example "Rewrote the services".')->required(),
            'operations' => $schema->string()->description(
                'A JSON array. Each item is {"op":"set","path":"…","value":…}, {"op":"insert","path":"<list>","index":0,"value":…}, {"op":"remove","path":"<list>","index":0} or {"op":"move","path":"<list>","from":0,"to":1}.'
            )->required(),
        ];
    }

    protected function run(Request $request): string
    {
        $raw = $request['operations'] ?? '';
        $operations = is_array($raw) ? $raw : json_decode((string) $raw, true);

        if (! is_array($operations) || ! array_is_list($operations) || $operations === []) {
            throw new RuntimeException('"operations" must be a JSON array with at least one operation.');
        }

        $operations = array_map($this->guard(...), $operations);

        $this->run->workspace->apply($operations);
        $this->run->changed($this->text($request, 'note'));

        return 'Saved '.count($operations).' change(s).';
    }

    /**
     * Keep this tool away from stylesheets and picture files, which have their own tools.
     *
     * @return array<string, mixed>
     */
    protected function guard(mixed $operation): array
    {
        if (! is_array($operation)) {
            throw new RuntimeException('Every operation must be an object.');
        }

        $path = (string) ($operation['path'] ?? '');

        if (preg_match('#^(custom_css|section_css(\.|$))#', $path) === 1 && ($operation['value'] ?? '') !== '') {
            throw new RuntimeException('Write stylesheets with the WriteCss tool.');
        }

        if (str_ends_with($path, '.image_path')) {
            throw new RuntimeException('Change pictures with the ManageImage tool.');
        }

        if (($operation['op'] ?? '') === 'insert' && $path === 'services' && is_array($operation['value'] ?? null)) {
            $operation['value'] = Arr::except($operation['value'], ['image_path']);
        }

        return $operation;
    }
}
