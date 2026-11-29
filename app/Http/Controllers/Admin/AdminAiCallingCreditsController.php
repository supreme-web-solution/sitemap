<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\VoiceUsageLedger;
use App\Services\Voice\VoiceAudit;
use App\Services\Voice\VoiceCredits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Platform admins top up (or correct) a workspace's AI Calling credits. */
class AdminAiCallingCreditsController extends Controller
{
    public function index(Request $request, VoiceCredits $credits): Response
    {
        $search = trim((string) $request->query('q', ''));

        $workspaces = Team::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('members', fn (Builder $q) => $q->where('email', 'like', "%{$search}%"))))
            ->orderBy('name')
            ->limit(25)
            ->get()
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'email' => $team->contactEmail(),
                'balance' => round($credits->balance($team->id), 2),
            ]);

        $entries = VoiceUsageLedger::query()
            ->whereIn('type', ['credit_purchase', 'admin_grant', 'admin_adjustment'])
            ->latest('id')->limit(15)->get();
        $names = Team::query()->whereIn('id', $entries->pluck('team_id'))->pluck('name', 'id');

        return Inertia::render('admin/AiCallingCredits', [
            'workspaces' => $workspaces,
            'recent' => $entries->map(fn (VoiceUsageLedger $r) => [
                'id' => $r->id,
                'workspace' => $names[$r->team_id] ?? null,
                'credits' => (float) $r->credits,
                'description' => $r->description,
                'at' => $r->created_at?->toIso8601String(),
            ]),
            'q' => $search,
        ]);
    }

    public function grant(Request $request, VoiceCredits $credits): RedirectResponse
    {
        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'credits' => ['required', 'numeric', 'not_in:0', 'between:-100000,100000'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $teamId = (int) $data['team_id'];
        $amount = (float) $data['credits'];
        $note = trim((string) ($data['note'] ?? ''));

        // A negative amount is a correction; never let it push the balance below zero.
        if ($amount < 0 && $credits->balance($teamId) + $amount < 0) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'That would take the balance below zero.']);

            return back();
        }

        $description = mb_substr(($amount > 0 ? 'Admin credit grant' : 'Admin adjustment').' by '.$request->user()->name.($note !== '' ? ": {$note}" : ''), 0, 191);
        if ($amount > 0) {
            $credits->grant($teamId, $amount, $description, 'admin_grant');
        } else {
            VoiceUsageLedger::query()->create(['team_id' => $teamId, 'type' => 'admin_adjustment', 'credits' => $amount, 'description' => $description]);
        }

        app(VoiceAudit::class)->user($request->user(), $teamId, 'credits_'.($amount > 0 ? 'granted' : 'adjusted'), ($amount > 0 ? 'Granted ' : 'Removed ').abs($amount).' AI Calling credits', null, null, ['credits' => $amount, 'note' => $note], 'warning');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Credits updated.']);

        return back();
    }
}
