<?php

use App\Models\User;
use App\Models\VoiceAuditLog;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;
use App\Models\VoiceUsageLedger;
use App\Services\Voice\VoiceCallScheduler;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'ai_calling.billing.unlimited' => false,
        'inertia.ssr.enabled' => false,
    ]);

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
    VoiceUsageLedger::query()->create(['team_id' => $this->team->id, 'type' => 'admin_grant', 'credits' => 500]);

    // Campaign hours are 09:00-17:00 UTC; the lead has no location, so the campaign's zone applies.
    $this->campaign = VoiceCampaign::factory()->create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'status' => 'running',
        'timezone' => 'UTC',
        'calling_hours_start' => '09:00',
        'calling_hours_end' => '17:00',
    ]);
    VoiceCampaignContact::query()->create([
        'campaign_id' => $this->campaign->id,
        'contact_id' => VoiceContact::query()->create([
            'team_id' => $this->team->id,
            'phone_e164' => '+15125559001',
        ])->id,
        'status' => 'pending',
    ]);
});

afterEach(fn () => Carbon::setTestNow());

/** Activity entries written for this campaign with the given action. */
function campaignLogCount(VoiceCampaign $campaign, string $action): int
{
    return VoiceAuditLog::query()
        ->where('entity_type', 'voice_campaign')
        ->where('entity_id', $campaign->id)
        ->where('action', $action)
        ->count();
}

test('a running campaign logs why it is waiting when every lead is outside calling hours', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-30 03:00:00', 'UTC'));

    app(VoiceCallScheduler::class)->dispatchDue();

    $log = VoiceAuditLog::query()->where('action', 'campaign_waiting')->sole();
    expect($log)
        ->team_id->toBe($this->team->id)
        ->severity->toBe('info')
        ->and($log->summary)->toContain('Waiting for calling hours')
        ->and($log->meta)->toBe(['reason' => 'outside_calling_hours']);
    expect(VoiceCallSession::query()->count())->toBe(0);
});

test('the same wait is not logged again on every minute', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-30 03:00:00', 'UTC'));
    app(VoiceCallScheduler::class)->dispatchDue();

    Carbon::setTestNow(Carbon::parse('2026-11-30 03:01:00', 'UTC'));
    app(VoiceCallScheduler::class)->dispatchDue();

    expect(campaignLogCount($this->campaign, 'campaign_waiting'))->toBe(1);
});

test('the log says when calls go out again once the lead is inside calling hours', function () {
    Queue::fake();

    Carbon::setTestNow(Carbon::parse('2026-11-30 03:00:00', 'UTC'));
    app(VoiceCallScheduler::class)->dispatchDue();

    Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00', 'UTC'));
    app(VoiceCallScheduler::class)->dispatchDue();

    expect(campaignLogCount($this->campaign, 'campaign_waiting'))->toBe(1)
        ->and(campaignLogCount($this->campaign, 'campaign_resumed'))->toBe(1)
        ->and(VoiceCallSession::query()->where('campaign_id', $this->campaign->id)->count())->toBe(1);
});
