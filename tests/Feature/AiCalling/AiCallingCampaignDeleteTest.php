<?php

use App\Models\User;
use App\Models\VoiceCampaign;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'inertia.ssr.enabled' => false,
    ]);

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

/** A campaign in the given status on the signed-in team. */
function campaignWithStatus(string $status): VoiceCampaign
{
    return VoiceCampaign::factory()->create([
        'team_id' => test()->team->id,
        'user_id' => test()->user->id,
        'status' => $status,
    ]);
}

test('a stopped campaign can be deleted', function () {
    $campaign = campaignWithStatus('stopped');

    $this->actingAs($this->user)
        ->delete(route('ai-calling.campaigns.destroy', ['current_team' => $this->team->slug, 'campaign' => $campaign->id]))
        ->assertRedirect();

    $this->assertDatabaseMissing('voice_campaigns', ['id' => $campaign->id]);
});

test('a running campaign cannot be deleted until it is stopped', function () {
    $campaign = campaignWithStatus('running');

    $this->actingAs($this->user)
        ->delete(route('ai-calling.campaigns.destroy', ['current_team' => $this->team->slug, 'campaign' => $campaign->id]))
        ->assertRedirect();

    $this->assertDatabaseHas('voice_campaigns', ['id' => $campaign->id, 'status' => 'running']);
});

test('bulk delete removes the ticked campaigns that are not running or paused', function () {
    $stopped = campaignWithStatus('stopped');
    $finished = campaignWithStatus('completed');
    $running = campaignWithStatus('running');
    $paused = campaignWithStatus('paused');

    $this->actingAs($this->user)
        ->post(route('ai-calling.campaigns.bulk-destroy', ['current_team' => $this->team->slug]), [
            'ids' => [$stopped->id, $finished->id, $running->id, $paused->id],
        ])
        ->assertRedirect();

    $this->assertDatabaseMissing('voice_campaigns', ['id' => $stopped->id]);
    $this->assertDatabaseMissing('voice_campaigns', ['id' => $finished->id]);
    $this->assertDatabaseHas('voice_campaigns', ['id' => $running->id, 'status' => 'running']);
    $this->assertDatabaseHas('voice_campaigns', ['id' => $paused->id, 'status' => 'paused']);
});

test('bulk delete never touches another team\'s campaigns', function () {
    $otherTeamCampaign = VoiceCampaign::factory()->create(['status' => 'stopped']);

    $this->actingAs($this->user)
        ->post(route('ai-calling.campaigns.bulk-destroy', ['current_team' => $this->team->slug]), [
            'ids' => [$otherTeamCampaign->id],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('voice_campaigns', ['id' => $otherTeamCampaign->id]);
});

test('bulk delete needs at least one campaign chosen', function () {
    $this->actingAs($this->user)
        ->post(route('ai-calling.campaigns.bulk-destroy', ['current_team' => $this->team->slug]), ['ids' => []])
        ->assertSessionHasErrors('ids');
});
