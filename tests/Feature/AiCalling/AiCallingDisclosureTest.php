<?php

use App\Models\Team;
use App\Models\VoiceAgent;
use App\Models\VoiceContact;
use App\Services\Voice\VoiceAgentTemplates;

test('the agent tells the person at the start of the call that it is an AI assistant', function () {
    $agent = VoiceAgent::factory()->published()->create();

    $prompt = VoiceAgentTemplates::buildPrompt($agent);

    expect($prompt)
        ->toContain('say in the first sentence that you are an AI assistant')
        ->toContain('tell them truthfully that you are an AI assistant, then carry on')
        ->not->toContain('Do not bring up AI');
});

test('calling consent is stored per number and starts as none, so calls are not held back', function () {
    $team = Team::factory()->create();
    $contact = VoiceContact::query()->create(['team_id' => $team->id, 'phone_e164' => '+15125550100']);

    expect($contact->consent_status)->toBe(VoiceContact::CONSENT_NONE)
        ->and($contact->hasConsent())->toBeFalse();

    $contact->forceFill([
        'consent_status' => VoiceContact::CONSENT_GRANTED,
        'consent_basis' => 'written_form',
        'consent_evidence' => 'Signed form, filed on the lead record',
        'consent_recorded_at' => now(),
    ])->save();

    expect($contact->fresh()->hasConsent())->toBeTrue()
        ->and($contact->fresh()->consent_basis)->toBe('written_form');
});
