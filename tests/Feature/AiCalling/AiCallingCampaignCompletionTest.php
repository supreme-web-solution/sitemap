<?php

use App\Models\User;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;
use App\Services\Voice\VoiceCallScheduler;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'inertia.ssr.enabled' => false,
    ]);

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

/** A running campaign with one person on its call list, in the given state. */
function runningCampaignWithOnePerson(string $personStatus, string $campaignStatus = 'running'): VoiceCampaign
{
    $campaign = VoiceCampaign::factory()->create([
        'team_id' => test()->team->id,
        'user_id' => test()->user->id,
        'status' => $campaignStatus,
    ]);
    $contact = VoiceContact::query()->create([
        'team_id' => test()->team->id,
        'phone_e164' => '+1512555'.random_int(1000, 9999),
    ]);
    VoiceCampaignContact::query()->create([
        'campaign_id' => $campaign->id,
        'contact_id' => $contact->id,
        'status' => $personStatus,
    ]);

    return $campaign;
}

test('a running campaign completes once everyone has been called', function () {
    $campaign = runningCampaignWithOnePerson('completed');

    app(VoiceCallScheduler::class)->dispatchDue();

    expect($campaign->fresh()->status)->toBe('completed');
});

test('a campaign with someone still waiting keeps running', function () {
    $campaign = runningCampaignWithOnePerson('queued');

    app(VoiceCallScheduler::class)->dispatchDue();

    expect($campaign->fresh()->status)->toBe('running');
});

test('a campaign keeps running while a call is still in progress', function () {
    $campaign = runningCampaignWithOnePerson('completed');
    VoiceCallSession::query()->create([
        'team_id' => $campaign->team_id,
        'campaign_id' => $campaign->id,
        'from_number' => '+15125550000',
        'to_number' => '+15125550199',
        'idempotency_key' => 'test-in-progress-'.$campaign->id,
        'status' => 'ongoing',
    ]);

    app(VoiceCallScheduler::class)->dispatchDue();

    expect($campaign->fresh()->status)->toBe('running');
});

test('a paused campaign is not marked completed', function () {
    $campaign = runningCampaignWithOnePerson('completed', 'paused');

    app(VoiceCallScheduler::class)->dispatchDue();

    expect($campaign->fresh()->status)->toBe('paused');
});
