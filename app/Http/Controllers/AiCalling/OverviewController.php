<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\Team;
use App\Models\VoiceAuditLog;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoicePhoneNumber;
use App\Models\VoiceSetting;
use App\Services\Voice\VoiceCredits;
use App\Services\Voice\VoiceLeadSource;
use App\Services\Voice\VoiceProviderInterface;
use App\Services\Voice\ZernioVoiceClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends AiCallingController
{
    public function index(Request $request, Team $currentTeam, VoiceCredits $credits, VoiceProviderInterface $provider, ZernioVoiceClient $zernio, VoiceLeadSource $leads): Response
    {
        $sessions = VoiceCallSession::query()->where('team_id', $currentTeam->id);
        $settings = VoiceSetting::query()->where('team_id', $currentTeam->id)->first();

        return Inertia::render('ai-calling/Index', [
            'usage' => $credits->summary($currentTeam->id),
            'kill_switch' => $settings?->kill_switch || config('ai_calling.kill_switch'),
            'recording_enabled' => (bool) $settings?->recording_enabled,
            'call_emails' => (bool) $request->user()->ai_call_emails,
            'needs_attention' => VoiceAuditLog::query()->where('team_id', $currentTeam->id)
                ->where('severity', 'error')->where('created_at', '>=', now()->subDays(7))->count(),
            'stats' => [
                'attempted' => (clone $sessions)->countsAsCall()->count(),
                'answered' => (clone $sessions)->where('duration_seconds', '>', 0)->count(),
                'interested' => (clone $sessions)->where('outcome', 'interested')->count(),
                'previews_sent' => (clone $sessions)->whereNotNull('followups->preview_sent')->count(),
                'opt_outs' => (clone $sessions)->where('outcome', 'opted_out')->count(),
                'in_progress' => (clone $sessions)->whereIn('status', VoiceCallSession::ACTIVE_STATUSES)->count(),
            ],
            'setup' => [
                'ready' => $provider->configured() && $zernio->configured(),
                'campaigns' => VoiceCampaign::query()->where('team_id', $currentTeam->id)->count(),
                'numbers' => VoicePhoneNumber::query()->where('team_id', $currentTeam->id)->where('status', 'active')->count(),
                'agents' => $this->agentQuery($currentTeam)->where('status', 'published')->count(),
                'credits' => $credits->unlimited($currentTeam->id) || $credits->balance($currentTeam->id) > 0,
            ],
            'leads' => $leads->counts($currentTeam),
            'numbers' => VoicePhoneNumber::query()->where('team_id', $currentTeam->id)->latest()->get(['id', 'e164', 'label', 'status', 'last_error']),
            'can_manage' => $this->canManage($currentTeam),
        ]);
    }

    public function toggleRecording(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless($this->canManage($currentTeam), 403);

        $on = $request->boolean('on');
        VoiceSetting::query()->updateOrCreate(['team_id' => $currentTeam->id], ['recording_enabled' => $on]);
        $this->audit($currentTeam, $on ? 'recording_enabled' : 'recording_disabled', $on ? 'Call recording turned ON' : 'Call recording turned OFF', null, null, [], $on ? 'warning' : 'info');

        $this->toast($on
            ? 'Call recording is on. Publish your agents again to apply it. Tell people they are recorded where the law requires it.'
            : 'Call recording is off. Publish your agents again to apply it.');

        return back();
    }

    /** Emails after calls are each person's own choice, and off until they turn them on. */
    public function toggleCallEmails(Request $request, Team $currentTeam): RedirectResponse
    {
        $on = $request->boolean('on');
        $request->user()->forceFill(['ai_call_emails' => $on])->save();
        $this->audit($currentTeam, $on ? 'call_emails_enabled' : 'call_emails_disabled', $on ? 'Turned on emails after calls' : 'Turned off emails after calls');

        $this->toast($on ? 'You will get an email after every call.' : 'Emails after calls are off.');

        return back();
    }

    /** Anyone in the workspace can stop calling; only owners and admins can start it again. */
    public function toggleKillSwitch(Request $request, Team $currentTeam): RedirectResponse
    {
        $on = $request->boolean('on');
        abort_unless($on || $this->canManage($currentTeam), 403);

        VoiceSetting::query()->updateOrCreate(['team_id' => $currentTeam->id], ['kill_switch' => $on]);
        $this->audit($currentTeam, $on ? 'kill_switch_on' : 'kill_switch_off', $on ? 'EMERGENCY STOP activated: all AI calling halted' : 'Emergency stop released', null, null, [], $on ? 'warning' : 'info');

        $this->toast($on ? 'Emergency stop is on. No calls will be placed.' : 'Emergency stop released.', $on ? 'warning' : 'success');

        return back();
    }
}
