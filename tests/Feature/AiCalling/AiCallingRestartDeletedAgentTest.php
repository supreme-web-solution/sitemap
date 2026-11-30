<?php

use App\Models\User;
use App\Models\VoiceAgent;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'inertia.ssr.enabled' => false,
    ]);

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;

    $this->deletedAgent = VoiceAgent::factory()->create([
        'team_id' => $this->team->id,
        'status' => VoiceAgent::STATUS_DELETED,
    ]);

    // A stopped campaign that still has someone to call, tied to the deleted agent.
    $this->campaign = VoiceCampaign::factory()->create([
        'team_id' => $this->team->id,
        'user_id' => $this->user->id,
        'agent_id' => $this->deletedAgent->id,
        'status' => 'stopped',
    ]);
    VoiceCampaignContact::query()->create([
        'campaign_id' => $this->campaign->id,
        'contact_id' => VoiceContact::query()->create([
            'team_id' => $this->team->id,
            'phone_e164' => '+1512555'.random_int(1000, 9999),
        ])->id,
        'status' => 'pending',
    ]);
});

test('restarting a campaign whose agent was deleted does not start it without a new agent', function () {
    $this->actingAs($this->user)
        ->post(route('ai-calling.campaigns.status', ['current_team' => $this->team->slug, 'campaign' => $this->campaign->id]), [
            'action' => 'restart',
        ])
        ->assertRedirect();

    expect($this->campaign->fresh())
        ->status->toBe('stopped')
        ->agent_id->toBe($this->deletedAgent->id);
});

test('restarting with a chosen published agent starts the campaign on that agent', function () {
    $replacement = VoiceAgent::factory()->published()->create(['team_id' => $this->team->id]);

    $this->actingAs($this->user)
        ->post(route('ai-calling.campaigns.status', ['current_team' => $this->team->slug, 'campaign' => $this->campaign->id]), [
            'action' => 'restart',
            'agent_id' => $replacement->id,
        ])
        ->assertRedirect();

    expect($this->campaign->fresh())
        ->status->toBe('running')
        ->agent_id->toBe($replacement->id);
});

test('a deleted agent cannot be chosen as the replacement', function () {
    $this->actingAs($this->user)
        ->post(route('ai-calling.campaigns.status', ['current_team' => $this->team->slug, 'campaign' => $this->campaign->id]), [
            'action' => 'restart',
            'agent_id' => $this->deletedAgent->id,
        ])
        ->assertStatus(404);

    expect($this->campaign->fresh()->status)->toBe('stopped');
});
