<?php

namespace App\Services\SiteBuilder;

use App\Data\SiteImageGenerationPlan;
use App\Http\Requests\Leads\UpdateLeadProfileRequest;
use App\Models\Lead;
use App\Models\Site;
use App\Models\SiteVersion;
use App\Services\Media\SiteImageStorage;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * A working copy of one website for the AI editor.
 *
 * Changes are made to the copy first, so the editor can look at the result and correct itself.
 * They are replayed on the latest saved website only when the work is finished, which keeps
 * anything the user changed in the meantime.
 */
class SiteStudioWorkspace
{
    public const MAX_NEW_IMAGES = 6;

    /**
     * @var array<string, mixed> the document as it was when the work started
     */
    protected array $start;

    /**
     * @var array<string, mixed>
     */
    protected array $document;

    /**
     * @var list<Closure(array<string, mixed>): array<string, mixed>>
     */
    protected array $changes = [];

    /**
     * @var list<string>
     */
    protected array $photos;

    /**
     * @var list<Closure(list<string>): list<string>>
     */
    protected array $photoChanges = [];

    /**
     * @var array<string, array{title?: string, excerpt?: string|null, body?: string, published_at?: mixed}> blog post changes keyed by slug
     */
    protected array $posts = [];

    /**
     * @var list<string> files made during this run
     */
    protected array $createdFiles = [];

    protected int $newImages = 0;

    protected int $skipped = 0;

    /**
     * @param  list<string>  $attachmentPaths  images the user attached, newest request first
     */
    public function __construct(
        public readonly Site $site,
        public readonly array $attachmentPaths = [],
    ) {
        $site->loadMissing(['lead', 'team', 'designTemplate', 'assistant']);

        $this->start = SiteEditApplier::document($site);
        $this->document = $this->start;
        $this->photos = $site->lead->photo_paths ?? [];
    }

    public function lead(): Lead
    {
        return $this->site->lead;
    }

    /**
     * The website as it would be saved right now.
     *
     * @return array{template: string, content: array<string, mixed>}
     */
    public function stored(): array
    {
        return SiteEditApplier::store($this->document, $this->start);
    }

    /**
     * @return array<string, mixed>
     */
    public function document(): array
    {
        $stored = $this->stored();

        return ['template' => $stored['template'], ...Arr::except($stored['content'], ['brand'])];
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     *
     * @throws ValidationException
     */
    public function apply(array $operations): void
    {
        $this->change(fn (array $document): array => app(SiteEditApplier::class)->apply($document, $operations));
    }

    /**
     * Write or clear one value that the editing operations do not cover, such as a picture slot.
     *
     * @throws ValidationException
     */
    public function put(string $path, mixed $value): void
    {
        $this->change(function (array $document) use ($path, $value): array {
            if ($value === null) {
                Arr::forget($document, $path);
            } else {
                Arr::set($document, $path, $value);
            }

            return $document;
        });
    }

    /**
     * Add to or replace the website stylesheet (`site`) or one section's stylesheet.
     *
     * @throws ValidationException
     */
    public function writeCss(string $scope, string $css, bool $append): void
    {
        $path = $scope === 'site' ? 'custom_css' : 'section_css.'.$scope;
        $limit = $scope === 'site' ? SiteCustomCss::MAX_LENGTH : SiteSectionCss::MAX_LENGTH;

        $this->change(function (array $document) use ($scope, $path, $limit, $css, $append): array {
            $current = (string) Arr::get($document, $path, '');
            $next = trim($append ? $current."\n\n".$css : $css);

            if ($next === '') {
                Arr::forget($document, $path);

                return $document;
            }

            $errors = $scope === 'site' ? [] : SiteSectionCss::validate($scope, $next);

            if (Str::length($next) > $limit) {
                $errors[] = "The stylesheet would be longer than {$limit} characters. Replace older rules instead of adding more.";
            }

            if ($errors !== []) {
                throw ValidationException::withMessages(['css' => $errors]);
            }

            Arr::set($document, $path, $next);

            return $document;
        });
    }

    /**
     * The business photos, including any added during this run.
     *
     * @return list<string>
     */
    public function photos(): array
    {
        return $this->photos;
    }

    /**
     * @return list<string> the photo addresses the website would show
     */
    public function photoUrls(): array
    {
        return $this->previewLead()->photoUrls();
    }

    public function addGalleryPhoto(string $path): void
    {
        if (count($this->photos) >= UpdateLeadProfileRequest::MAX_PHOTOS) {
            throw new RuntimeException('The website already has the most photos it can hold ('.UpdateLeadProfileRequest::MAX_PHOTOS.').');
        }

        $this->changePhotos(fn (array $photos): array => count($photos) >= UpdateLeadProfileRequest::MAX_PHOTOS
            ? $photos
            : [...$photos, $path]);
    }

    public function removeGalleryPhoto(int $index): void
    {
        $path = $this->photos[$index] ?? null;

        if ($path === null) {
            throw new RuntimeException('There is no uploaded photo with that number.');
        }

        $this->changePhotos(fn (array $photos): array => array_values(array_filter($photos, fn (string $photo) => $photo !== $path)));
    }

    /**
     * Copy an attached image to the business's own files.
     */
    public function copyAttachment(int $index): string
    {
        $source = $this->attachmentPaths[$index] ?? null;
        $disk = Storage::disk(SiteChatAttachment::DISK);

        if ($source === null || ! $disk->exists($source)) {
            throw new RuntimeException('That attached image could not be found.');
        }

        $destination = sprintf(
            'teams/%s/leads/%s/chat-upload-%s.%s',
            $this->lead()->team_id,
            $this->lead()->id,
            Str::lower(Str::random(12)),
            pathinfo($source, PATHINFO_EXTENSION) ?: 'png',
        );

        $disk->copy($source, $destination);

        return $this->createdFiles[] = $destination;
    }

    public function generateImage(string $prompt, string $aspectRatio, string $placement): string
    {
        $generator = app(LeadPhotoGenerator::class);

        if (! $generator->configured()) {
            throw new RuntimeException('Making new pictures is not available. Ask the user to upload a photo.');
        }

        if ($this->newImages >= self::MAX_NEW_IMAGES) {
            throw new RuntimeException('No more pictures can be made in this request.');
        }

        $this->newImages++;

        $image = $generator->generate(
            new SiteImageGenerationPlan($prompt, SiteImageAspectRatio::normalize($aspectRatio), $placement, 'AI editor', true),
            (int) $this->lead()->team_id,
            (int) $this->lead()->id,
        );

        return $this->createdFiles[] = $image['path'];
    }

    /**
     * Create or update a blog post.
     *
     * @param  array{title?: string, excerpt?: string|null, body?: string, published_at?: mixed}  $attributes
     */
    public function savePost(string $slug, array $attributes): void
    {
        $this->posts[$slug] = [...($this->posts[$slug] ?? []), ...$attributes];
    }

    /**
     * Every post, as it would be after this run.
     *
     * @return array<string, array{title: string, excerpt: string|null, body: string, published: bool}>
     */
    public function posts(): array
    {
        $posts = [];

        foreach ($this->site->posts()->latest('id')->limit(50)->get() as $post) {
            $posts[$post->slug] = [
                'title' => $post->title,
                'excerpt' => $post->excerpt,
                'body' => $post->body,
                'published' => $post->published_at !== null,
            ];
        }

        foreach ($this->posts as $slug => $attributes) {
            $existing = $posts[$slug] ?? ['title' => '', 'excerpt' => null, 'body' => '', 'published' => false];

            $posts[$slug] = [
                'title' => $attributes['title'] ?? $existing['title'],
                'excerpt' => $attributes['excerpt'] ?? $existing['excerpt'],
                'body' => $attributes['body'] ?? $existing['body'],
                'published' => array_key_exists('published_at', $attributes) ? $attributes['published_at'] !== null : $existing['published'],
            ];
        }

        return $posts;
    }

    /**
     * @return list<string> the address of every page
     */
    public function pagePaths(): array
    {
        return app(SitePages::class)->paths($this->previewSite());
    }

    /**
     * Draw one page of the working copy, or null when there is no such page.
     */
    public function render(string $path = ''): ?string
    {
        return app(SiteRenderer::class)->render($this->previewSite(), path: trim($path, '/'));
    }

    public function hasChanges(): bool
    {
        return $this->changes !== [] || $this->photoChanges !== [] || $this->posts !== [];
    }

    /**
     * How many changes could not be replayed because the website changed during the run.
     */
    public function skippedChanges(): int
    {
        return $this->skipped;
    }

    /**
     * Save the changes onto the website as it is now, keeping a version to return to.
     *
     * Returns null when there was nothing to save.
     */
    public function commit(?int $userId): ?SiteVersion
    {
        if (! $this->hasChanges()) {
            return null;
        }

        return DB::transaction(function () use ($userId): ?SiteVersion {
            $site = Site::query()->whereKey($this->site->getKey())->lockForUpdate()->firstOrFail();
            $site->load('lead');

            $before = SiteEditApplier::document($site);
            $document = $before;
            $this->skipped = 0;

            foreach ($this->changes as $change) {
                try {
                    $next = $change($document);
                    SiteEditApplier::store($next, $before);
                    $document = $next;
                } catch (ValidationException) {
                    $this->skipped++;
                }
            }

            $savedPhotos = $site->lead->photo_paths ?? [];
            $photos = $savedPhotos;

            foreach ($this->photoChanges as $change) {
                $photos = $change($photos);
            }

            if ($document == $before && $photos === $savedPhotos && $this->posts === []) {
                return null;
            }

            $version = $site->snapshot($userId, __('Before AI edit'));

            if ($photos !== $savedPhotos) {
                $site->lead->forceFill(['photo_paths' => $photos])->save();
            }

            if ($document != $before) {
                $site->update(SiteEditApplier::store($document, $before));
            }

            foreach ($this->posts as $slug => $attributes) {
                $post = $site->posts()->firstOrNew(['slug' => $slug]);

                // A post that is already live keeps its original publishing date.
                if ($post->published_at !== null && ($attributes['published_at'] ?? null) !== null) {
                    unset($attributes['published_at']);
                }

                $post->fill($attributes)->save();
            }

            return $version;
        });
    }

    /**
     * Remove the files made for changes that will not be saved.
     */
    public function discard(): void
    {
        foreach ($this->createdFiles as $path) {
            app(SiteImageStorage::class)->delete($path);
        }

        $this->createdFiles = [];
        $this->changes = [];
        $this->photoChanges = [];
        $this->posts = [];
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $change
     *
     * @throws ValidationException
     */
    protected function change(Closure $change): void
    {
        $next = $change($this->document);

        SiteEditApplier::store($next, $this->start);

        $this->document = $next;
        $this->changes[] = $change;
    }

    /**
     * @param  Closure(list<string>): list<string>  $change
     */
    protected function changePhotos(Closure $change): void
    {
        $this->photos = $change($this->photos);
        $this->photoChanges[] = $change;
    }

    protected function previewLead(): Lead
    {
        $lead = clone $this->lead();
        $lead->photo_paths = $this->photos;

        return $lead;
    }

    /**
     * An unsaved copy of the website, so drawing it can never write anything.
     */
    protected function previewSite(): Site
    {
        $stored = $this->stored();
        $preview = clone $this->site;
        $preview->setAttribute('template', $stored['template']);
        $preview->setAttribute('content', $stored['content']);
        $preview->setRelation('lead', $this->previewLead());
        $preview->exists = false;

        return $preview;
    }
}
