<?php

namespace App\Services\SiteBuilder;

use App\Ai\Agents\SiteStudioAgent;
use App\Ai\Support\SiteStudioRun;
use App\Enums\LeadActivityType;
use App\Models\SiteChatMessage;
use App\Models\SiteVersion;
use App\Services\Ai\AiAvailability;
use App\Services\Ai\AiProviderErrors;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\FinishReason;
use Throwable;

/**
 * Carries out one editor chat request with {@see SiteStudioAgent} and saves the outcome.
 */
class SiteStudio
{
    protected const MAX_REPLY = 4000;

    public static function enabled(): bool
    {
        return (bool) config('sites.ai_editor', true) && AiAvailability::anthropicConfigured();
    }

    /**
     * @param  list<string>  $attachmentPaths
     * @param  list<array<string, mixed>>  $previewEdits
     */
    public function run(
        SiteChatMessage $message,
        string $instruction,
        array $attachmentPaths = [],
        ?string $designTarget = null,
        array $previewEdits = [],
        ?string $pagePath = null,
        bool $forceApply = false,
    ): void {
        $progress = new SiteEditProgress($message->id);
        $progress->line(__('Reading your website'));

        $earlier = $attachmentPaths === [];
        $attachmentPaths = $earlier ? $this->earlierAttachments($message) : $attachmentPaths;

        $workspace = new SiteStudioWorkspace($message->site, $attachmentPaths);
        $run = new SiteStudioRun($workspace, $message, $progress);

        try {
            $response = SiteStudioAgent::make($run)->prompt(
                SiteStudioPrompt::request(
                    $workspace,
                    $message,
                    $instruction,
                    $earlier,
                    $designTarget,
                    $previewEdits,
                    $pagePath,
                    $forceApply,
                ),
                attachments: SiteChatAttachment::imagesForPrompt($attachmentPaths),
            );

            $this->finish($run, $response, $instruction);
        } catch (Throwable $exception) {
            $this->recover($run, $exception, $instruction);
        }
    }

    protected function finish(SiteStudioRun $run, AgentResponse $response, string $instruction): void
    {
        $last = $response->steps->last();
        $declined = $last?->finishReason === FinishReason::ContentFilter;
        // Stopped between steps, ran out of steps, or ran out of room while writing.
        $unfinished = $run->stoppedEarly
            || $last?->finishReason === FinishReason::ToolCalls
            || $last?->finishReason === FinishReason::Length;

        SiteEditLog::info('studio finished', [
            'chat_message_id' => $run->message->id,
            'model' => $response->meta->model ?? null,
            'steps' => $response->steps->count(),
            'seconds' => round($run->seconds(), 1),
            'finish_reason' => $last?->finishReason->value,
            'input_tokens' => $response->usage->inputTokens,
            'output_tokens' => $response->usage->outputTokens,
            'cache_read_tokens' => $response->usage->cacheReadInputTokens,
            'cache_write_tokens' => $response->usage->cacheWriteInputTokens,
        ]);

        // A step that stopped part way holds working notes, not an answer.
        $reply = $unfinished || $declined ? '' : $this->plain($response->text);
        $changed = $run->workspace->hasChanges();

        if ($reply === '' && ! $changed) {
            $this->fail($run, $declined
                ? __('The AI could not help with that request. Try describing the change another way.')
                : __('The website could not be edited. Please try again.'));

            return;
        }

        $this->save($run, $instruction, $reply, $unfinished
            ? (string) __('I ran out of time before finishing everything. Ask me to continue and I will pick up from here.')
            : null);
    }

    /**
     * Keep the work already done when the run breaks off.
     */
    protected function recover(SiteStudioRun $run, Throwable $exception, string $instruction): void
    {
        report($exception);
        SiteEditAiContext::record($exception);

        SiteEditLog::info('studio failed', [
            'chat_message_id' => $run->message->id,
            'exception' => $exception::class,
            'message' => Str::limit($exception->getMessage(), 500),
            'had_changes' => $run->workspace->hasChanges(),
        ]);

        if (! $run->workspace->hasChanges()) {
            $this->fail($run, SiteEditAiContext::hadQuotaFailure()
                ? AiProviderErrors::siteEditUnavailableMessage()
                : __('The website could not be edited. Please try again.'));

            return;
        }

        try {
            $this->save($run, $instruction, '', (string) __('I stopped before finishing everything. Ask me to continue and I will pick up from here.'));
        } catch (Throwable $failure) {
            report($failure);
            $this->fail($run, __('The website could not be edited. Please try again.'));
        }
    }

    protected function save(SiteStudioRun $run, string $instruction, string $reply, ?string $warning): void
    {
        if ($run->cancelled()) {
            $run->workspace->discard();
            SiteEditProgress::forget($run->message->id);

            return;
        }

        if ($run->workspace->hasChanges()) {
            $run->working(__('Saving your changes'));
        }

        $version = $run->workspace->commit($run->message->user_id);

        $body = $reply !== '' ? $reply : $this->summary($run, $version);

        if ($run->workspace->skippedChanges() > 0) {
            $body .= "\n\n".__('Some changes could not be saved because the website was edited while I was working. Check the result and ask again for anything missing.');
        }

        if ($warning !== null) {
            $body .= "\n\n".$warning;
        }

        $run->message->forceFill([
            'status' => SiteChatMessage::STATUS_DONE,
            'body' => Str::limit(trim($body), self::MAX_REPLY),
            'site_version_id' => $version?->id,
        ])->save();

        if ($version !== null) {
            $run->workspace->site->lead->recordActivity(
                LeadActivityType::SiteEdited,
                __('AI edit: :change', ['change' => Str::limit($instruction, 120)]),
                ['site_id' => $run->workspace->site->id, 'chat_message_id' => $run->message->id],
                $run->message->user_id,
            );
        }

        SiteEditProgress::forget($run->message->id);
    }

    protected function fail(SiteStudioRun $run, string $reason): void
    {
        $cancelled = $run->cancelled();
        $run->workspace->discard();

        if (! $cancelled) {
            $run->message->forceFill([
                'status' => SiteChatMessage::STATUS_FAILED,
                'body' => $reason,
            ])->save();
        }

        SiteEditProgress::forget($run->message->id);
    }

    /**
     * What was done, for when there is no written answer.
     */
    protected function summary(SiteStudioRun $run, ?SiteVersion $version): string
    {
        if ($version === null || $run->notes === []) {
            return $version === null ? __('Nothing changed on the website.') : __('Done.');
        }

        return __('Here is what changed:')."\n".collect($run->notes)->map(fn (string $note) => '• '.$note)->implode("\n");
    }

    /**
     * The chat shows plain text, so remove the markdown a model may add.
     */
    protected function plain(string $text): string
    {
        $text = preg_replace('/^\s{0,3}#{1,6}\s+/m', '', trim($text)) ?? $text;
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text) ?? $text;
        $text = preg_replace('/^(\s*)[-*]\s+/m', '$1• ', $text) ?? $text;

        return trim(str_replace('`', '', $text));
    }

    /**
     * Pictures sent a little earlier, for follow-ups such as "now put that photo in the header".
     *
     * @return list<string>
     */
    protected function earlierAttachments(SiteChatMessage $message): array
    {
        $paths = $message->site->chatMessages()
            ->where('role', SiteChatMessage::ROLE_USER)
            ->where('id', '<', $message->id)
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(fn (SiteChatMessage $earlier) => $earlier->attachmentPaths())
            ->first(fn (array $paths) => $paths !== []);

        return $paths ?? [];
    }
}
