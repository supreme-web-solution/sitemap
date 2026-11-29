<?php

namespace App\Http\Controllers\AiCalling;

use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\VoiceAgent;
use App\Models\VoicePhoneNumber;
use App\Services\Voice\VoiceAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;

/** What the AI Calling screens share. */
abstract class AiCallingController extends Controller
{
    /** How many rows each list shows at a time, so pages stay quick however much there is. */
    public const PER_PAGE = ['agents' => 12, 'campaigns' => 10, 'history' => 25, 'ledger' => 20, 'activity' => 30];

    /** @param array<string, mixed> $meta */
    protected function audit(Team $team, string $action, string $summary, ?string $entityType = null, ?int $entityId = null, array $meta = [], string $severity = 'info'): void
    {
        app(VoiceAudit::class)->user(request()->user(), $team->id, $action, $summary, $entityType, $entityId, $meta, $severity);
    }

    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }

    /** Buying numbers and releasing the emergency stop are for workspace owners and admins. */
    protected function canManage(Team $team): bool
    {
        return (bool) request()->user()?->teamRole($team)?->isAtLeast(TeamRole::Admin);
    }

    /**
     * This workspace's agents, without the deleted ones.
     *
     * @return Builder<VoiceAgent>
     */
    protected function agentQuery(Team $team): Builder
    {
        return VoiceAgent::query()->where('team_id', $team->id)->where('status', '!=', VoiceAgent::STATUS_DELETED);
    }

    /** @return Collection<int, VoicePhoneNumber> */
    protected function activeNumbers(Team $team): Collection
    {
        return VoicePhoneNumber::query()->where('team_id', $team->id)->where('status', 'active')->get(['id', 'e164', 'label']);
    }
}
