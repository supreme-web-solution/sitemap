<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Models\VoiceAuditLog;
use App\Models\VoiceSetting;
use App\Services\Voice\AiCallingSettings;
use App\Services\Voice\PublicUrl;
use App\Services\Voice\VoiceAudit;
use App\Services\Voice\VoiceCredits;
use App\Services\Voice\VoiceProviderInterface;
use App\Services\Voice\ZernioVoiceClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/** Platform admins manage who has AI Calling, plus plan, number, pricing and capacity settings. */
class AdminAiCallingSettingsController extends Controller
{
    public function index(Request $request, AiCallingSettings $settings, VoiceCredits $credits, VoiceProviderInterface $provider, ZernioVoiceClient $zernio): Response
    {
        $search = trim((string) $request->query('q', ''));
        // A typed search looks through every account, on or off, so the filter only applies to browsing.
        $only = $search === '' && $request->query('only') === 'off' ? 'off' : 'all';

        $accounts = $this->matchingAccounts($search, $only)
            ->with('ownedTeams')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'enabled' => ! $user->ai_calling_disabled,
                'workspaces' => $user->ownedTeams->map(function (Team $team) use ($credits) {
                    $row = VoiceSetting::query()->where('team_id', $team->id)->first(['unlimited', 'max_numbers']);

                    return [
                        'id' => $team->id,
                        'name' => $team->name,
                        'balance' => round($credits->balance($team->id), 2),
                        'unlimited' => $row?->unlimited === null ? 'default' : ($row->unlimited ? 'on' : 'off'),
                        'max_numbers' => $row?->max_numbers,
                    ];
                })->values()->all(),
            ]);

        return Inertia::render('admin/AiCallingSettings', [
            'settings' => $settings->describe(),
            'accounts' => $accounts,
            'q' => $search,
            'only' => $only,
            'off_count' => User::query()->where('ai_calling_disabled', true)->count(),
            'matching_total' => $this->matchingAccounts($search, $only)->count(),
            // Workspaces never see these, so this is where they are noticed.
            'failures' => VoiceAuditLog::query()
                ->failures()
                ->with('team:id,name')
                ->latest('id')
                ->paginate(10, ['*'], 'failures_page')
                ->withQueryString()
                ->through(fn (VoiceAuditLog $log) => [
                    'id' => $log->id,
                    'at' => $log->created_at?->toIso8601String(),
                    'workspace' => $log->team?->name,
                    'summary' => $log->summary,
                    'error' => data_get($log->meta, 'error'),
                ]),
            'status' => [
                'voice' => $provider->configured(),
                'numbers' => $zernio->configured(),
                'public_address' => PublicUrl::reachable(),
            ],
        ]);
    }

    public function update(Request $request, AiCallingSettings $settings): RedirectResponse
    {
        $rules = [];
        foreach (AiCallingSettings::definitions() as $key => $definition) {
            $rules[$key] = ['sometimes', 'nullable', ...match ($definition['type']) {
                'bool' => ['boolean'],
                'int' => ['integer', 'min:0', 'max:100000'],
                'float' => ['numeric', 'min:0', 'max:1000000'],
                default => $key === 'support_email' ? ['email', 'max:191'] : ['url', 'max:500'],
            }];
        }
        $data = $request->validate($rules);

        $settings->save($data);

        Log::channel('ai_calling')->info('AI Calling settings changed', ['by' => $request->user()->id, 'keys' => array_keys($data)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Settings saved.']);

        return back();
    }

    /** Switch AI Calling on or off for one account. Off hides it from that account entirely. */
    public function updateAccount(Request $request, User $user): RedirectResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        $user->forceFill(['ai_calling_disabled' => ! $enabled])->save();

        Log::channel('ai_calling')->info('AI Calling account access changed', ['by' => $request->user()->id, 'user' => $user->id, 'enabled' => $enabled]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled
            ? "AI Calling is on for {$user->name}."
            : "AI Calling is off for {$user->name}. It no longer appears in their account."]);

        return back();
    }

    /**
     * Switch AI Calling on or off for many accounts at once: the ticked ones, or every account
     * that matches the search and filter on the page, including the pages not shown.
     */
    public function updateAccounts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'scope' => ['required', 'in:selected,matching'],
            'ids' => ['required_if:scope,selected', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'q' => ['nullable', 'string', 'max:191'],
            'only' => ['nullable', 'in:all,off'],
        ]);

        $enabled = (bool) $data['enabled'];
        $query = $data['scope'] === 'selected'
            ? User::query()->whereIn('id', $data['ids'] ?? [])
            : $this->matchingAccounts(trim((string) ($data['q'] ?? '')), $data['only'] ?? 'all');

        $changed = $query->update(['ai_calling_disabled' => ! $enabled]);

        Log::channel('ai_calling')->info('AI Calling account access changed in bulk', [
            'by' => $request->user()->id, 'enabled' => $enabled, 'scope' => $data['scope'], 'accounts' => $changed,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled
            ? "AI Calling is on for {$changed} ".($changed === 1 ? 'account' : 'accounts').'.'
            : "AI Calling is off for {$changed} ".($changed === 1 ? 'account' : 'accounts').'. It no longer appears in their accounts.']);

        return back();
    }

    /** @return Builder<User> */
    private function matchingAccounts(string $search, string $only): Builder
    {
        return User::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($search === '' && $only === 'off', fn (Builder $q) => $q->where('ai_calling_disabled', true));
    }

    public function updateWorkspace(Request $request, Team $team): RedirectResponse
    {
        $data = $request->validate([
            'unlimited' => ['required', 'in:default,on,off'],
            'max_numbers' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        VoiceSetting::query()->updateOrCreate(['team_id' => $team->id], [
            'unlimited' => match ($data['unlimited']) {
                'on' => true,
                'off' => false,
                default => null,
            },
            'max_numbers' => $data['max_numbers'] ?? null,
        ]);

        app(VoiceAudit::class)->user($request->user(), $team->id, 'org_settings_changed', 'Workspace AI Calling plan changed by an admin', null, null, [
            'unlimited' => $data['unlimited'], 'max_numbers' => $data['max_numbers'] ?? null,
        ], 'warning');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Workspace updated.']);

        return back();
    }
}
