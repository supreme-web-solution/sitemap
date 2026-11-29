<?php

namespace App\Ai\Tools\SiteStudio;

use App\Services\SiteBuilder\SiteImageAspectRatio;
use App\Services\SiteBuilder\SiteImagePlacements;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Stringable;

class ManageImage extends SiteStudioTool
{
    protected const GALLERY = 'gallery';

    public function description(): Stringable|string
    {
        return 'Put a picture somewhere: one the user attached, one of the business photos, or a newly made one. Slots are '.implode(', ', SiteImagePlacements::KEYS).', "service:N" for the picture of service number N (from 0), or "gallery" for the business photos.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'note' => $schema->string()->description('A short sentence the user sees.')->required(),
            'action' => $schema->string()->enum(['use_attachment', 'use_photo', 'generate', 'remove'])->description('"remove" returns a slot to its default picture, or takes a photo out of the gallery.')->required(),
            'slot' => $schema->string()->required(),
            'attachment' => $schema->integer()->description('use_attachment: which attached image, counting from 0.'),
            'photo' => $schema->integer()->description('use_photo, or remove from the gallery: which business photo, counting from 0.'),
            'prompt' => $schema->string()->description('generate: a detailed description of a realistic photo, with no text or logos in it.'),
            'aspect_ratio' => $schema->string()->enum(SiteImageAspectRatio::OPENROUTER)->description('generate: shape of the picture.'),
        ];
    }

    protected function run(Request $request): string
    {
        $action = $this->text($request, 'action');
        $slot = $this->text($request, 'slot');
        $path = $this->contentPath($slot);
        $workspace = $this->run->workspace;

        if ($action === 'remove') {
            $path === null
                ? $workspace->removeGalleryPhoto($this->number($request, 'photo'))
                : $workspace->put($path, null);

            $this->run->changed($this->text($request, 'note'));

            return 'Removed.';
        }

        if ($action === 'generate') {
            $prompt = $this->text($request, 'prompt');

            if ($prompt === '') {
                throw new RuntimeException('Describe the picture to make.');
            }

            $this->run->working(__('Making a new picture'));
            $file = $workspace->generateImage($prompt, $this->text($request, 'aspect_ratio') ?: '16:9', $slot);
        } elseif ($action === 'use_attachment') {
            $file = $workspace->copyAttachment($this->number($request, 'attachment'));
        } elseif ($action === 'use_photo') {
            if ($path === null) {
                throw new RuntimeException('That photo is already in the gallery.');
            }

            $index = $this->number($request, 'photo');
            $file = $workspace->photos()[$index] ?? $workspace->photoUrls()[$index] ?? null;

            if ($file === null) {
                throw new RuntimeException('There is no business photo with that number.');
            }
        } else {
            throw new RuntimeException('Unknown picture action.');
        }

        $path === null ? $workspace->addGalleryPhoto($file) : $workspace->put($path, $file);

        $this->run->changed($this->text($request, 'note'));

        return $path === null ? 'Added to the business photos.' : "The picture is now in {$slot}.";
    }

    /**
     * Where a slot is stored in the content, or null for the gallery.
     */
    protected function contentPath(string $slot): ?string
    {
        if ($slot === self::GALLERY) {
            return null;
        }

        if (SiteImagePlacements::is($slot)) {
            return 'images.'.$slot;
        }

        if (preg_match('/^service:(\d+)$/', $slot, $match) === 1
            && isset($this->run->workspace->document()['services'][(int) $match[1]])) {
            return 'services.'.(int) $match[1].'.image_path';
        }

        throw new RuntimeException('Unknown picture slot.');
    }

    protected function number(Request $request, string $key): int
    {
        $value = $request[$key] ?? 0;

        return is_numeric($value) ? max(0, (int) $value) : 0;
    }
}
