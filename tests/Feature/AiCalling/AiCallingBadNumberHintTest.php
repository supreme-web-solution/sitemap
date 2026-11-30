<?php

use App\Models\Lead;
use App\Models\User;
use App\Services\Voice\VoiceLeadSource;

test('leads whose phone number cannot be read are counted for the calling page', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    Lead::factory()->create(['team_id' => $team->id, 'phone' => '+1 512 555 0100']);
    Lead::factory()->create(['team_id' => $team->id, 'phone' => 'call the front desk']);
    Lead::factory()->create(['team_id' => $team->id, 'phone' => null]);

    $source = app(VoiceLeadSource::class);

    expect($source->badNumberCount($team))->toBe(1)
        ->and($source->counts($team)['bad_number'])->toBe(1)
        ->and($source->counts($team)['callable'])->toBe(1);
});
