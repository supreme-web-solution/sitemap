<?php

namespace App\Ai\Support;

use App\Ai\Agents\SiteStudioAgent;
use App\Models\SiteChatMessage;
use App\Services\SiteBuilder\SiteEditProgress;
use App\Services\SiteBuilder\SiteStudioWorkspace;

/**
 * One request being worked on by {@see SiteStudioAgent}.
 */
final class SiteStudioRun
{
    /** Seconds after which the editor is asked to wrap up. */
    public const SOFT_SECONDS = 300;

    /** Seconds after which no further step is started. Leaves room inside the job's time limit. */
    public const HARD_SECONDS = 390;

    /**
     * @var list<string> what was done, in the user's words
     */
    public array $notes = [];

    public bool $stoppedEarly = false;

    protected float $startedAt;

    public function __construct(
        public readonly SiteStudioWorkspace $workspace,
        public readonly SiteChatMessage $message,
        public readonly SiteEditProgress $progress,
    ) {
        $this->startedAt = microtime(true);
    }

    /**
     * Show a line in the build log.
     */
    public function working(string $line): void
    {
        $this->progress->line($line);
    }

    /**
     * Remember a change that was made.
     */
    public function changed(string $note): void
    {
        if ($note !== '' && ! in_array($note, $this->notes, true)) {
            $this->notes[] = $note;
            $this->progress->line($note);
        }
    }

    public function cancelled(): bool
    {
        return $this->message->fresh()?->status !== SiteChatMessage::STATUS_PENDING;
    }

    public function seconds(): float
    {
        return microtime(true) - $this->startedAt;
    }

    public function outOfTime(): bool
    {
        return $this->seconds() >= self::HARD_SECONDS;
    }

    public function nearlyOutOfTime(): bool
    {
        return $this->seconds() >= self::SOFT_SECONDS;
    }
}
