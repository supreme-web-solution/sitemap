<?php

use App\Enums\LeadActivityType;
use App\Enums\LeadStatus;
use App\Mail\OutreachEmail;
use App\Models\Lead;
use App\Models\Site;
use App\Models\User;
use App\Models\VoiceAgent;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceContact;
use App\Models\VoicePhoneNumber;
use App\Models\VoiceUsageLedger;
use App\Services\Voice\VoiceCallScheduler;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'inertia.ssr.enabled' => false,
        'ai_calling.billing.unlimited' => false,
        'ai_calling.retell.api_key' => 'retell-test-key',
        'ai_calling.zernio.api_key' => 'zernio-test-key',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        '*/v1/voice/calls/estimate*' => Http::response(['perMinuteUsd' => 0.02]),
        '*/v2/create-phone-call' => Http::response(['call_id' => 'call_123']),
        '*/create-retell-llm' => Http::response(['llm_id' => 'llm_1']),
        '*/create-agent' => Http::response(['agent_id' => 'agent_1']),
        '*/list-voices' => Http::response([]),
        '*/v2/get-call/*' => Http::response(['call_id' => 'call_123', 'call_status' => 'ongoing']),
    ]);

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
    VoiceUsageLedger::query()->create(['team_id' => $this->team->id, 'type' => 'admin_grant', 'credits' => 500]);
});

/** Post an event from the calling service, signed the way it signs them. */
function retellEvent(string $event, array $call): mixed
{
    $body = json_encode(['event' => $event, 'call' => $call]);
    $time = (string) (int) (microtime(true) * 1000);
    $signature = "v={$time},d=".hash_hmac('sha256', $body.$time, 'retell-test-key');

    return test()->call('POST', '/webhooks/retell', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_RETELL_SIGNATURE' => $signature,
    ], $body);
}

/** A campaign that has just rung one lead. */
function ringLead(Lead $lead): VoiceCallSession
{
    $campaign = VoiceCampaign::factory()->create(['team_id' => $lead->team_id, 'user_id' => test()->user->id]);

    test()->actingAs(test()->user)->post(
        route('ai-calling.campaigns.leads', ['current_team' => test()->team->slug, 'campaign' => $campaign->id]),
        ['selection' => ['lead_ids' => [$lead->id]]],
    )->assertSessionHasNoErrors();

    app(VoiceCallScheduler::class)->dispatchDue();

    return VoiceCallSession::query()->sole();
}

test('a campaign can be made from the leads that have a phone number but no email', function () {
    $noEmail = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550101', 'email' => null]);
    $unticked = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550102', 'email' => null]);
    Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550103', 'email' => 'has@example.test']);
    Lead::factory()->create(['team_id' => $this->team->id, 'phone' => null, 'email' => null]);
    Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550104', 'email' => null, 'status' => LeadStatus::Won]);
    Lead::factory()->create(['phone' => '+15125550105', 'email' => null]);
    $agent = VoiceAgent::factory()->published()->create(['team_id' => $this->team->id]);
    $number = VoicePhoneNumber::factory()->create(['team_id' => $this->team->id]);

    $this->actingAs($this->user)->post(route('ai-calling.campaigns.store', ['current_team' => $this->team->slug]), [
        'name' => 'No email leads', 'agent_id' => $agent->id, 'phone_number_id' => $number->id, 'timezone' => 'UTC',
        'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00', 'calling_days' => [1, 2, 3],
        'max_concurrent' => 2, 'daily_call_limit' => 50, 'max_attempts' => 2, 'retry_interval_minutes' => 60, 'max_call_seconds' => 300,
        'selection' => ['select_all' => true, 'excluded_ids' => [$unticked->id], 'filters' => ['no_email' => true]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(VoiceCampaign::query()->sole()->campaignContacts()->count())->toBe(1)
        ->and(VoiceContact::query()->sole()->lead_id)->toBe($noEmail->id);
});

test('the lead picker lists only this workspace and says who has no email or has a preview', function () {
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550101', 'email' => null]);
    Site::factory()->create(['lead_id' => $lead->id, 'team_id' => $this->team->id]);
    Lead::factory()->create(['phone' => '+15125550199']);

    $this->actingAs($this->user)
        ->getJson(route('ai-calling.leads', ['current_team' => $this->team->slug, 'has_preview' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'people')
        ->assertJsonPath('people.0.id', $lead->id)
        ->assertJsonPath('people.0.has_email', false)
        ->assertJsonPath('people.0.has_preview', true);
});

test('leads ticked on the Leads page arrive ready on the campaigns page', function () {
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550101']);
    $foreign = Lead::factory()->create(['phone' => '+15125550102']);

    $this->actingAs($this->user)
        ->get(route('ai-calling.campaigns.index', ['current_team' => $this->team->slug, 'leads' => "{$lead->id},{$foreign->id}"]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('preselected', 1)->where('preselected.0.id', $lead->id));
});

test('the agent is told about the business it rings', function () {
    $lead = Lead::factory()->create([
        'team_id' => $this->team->id, 'name' => 'Joe Plumbing', 'city' => 'Austin', 'phone' => '+15125550101', 'email' => null,
    ]);
    Site::factory()->create(['lead_id' => $lead->id, 'team_id' => $this->team->id]);

    $session = ringLead($lead);

    expect($session->fresh()->status)->toBe('dialing')
        ->and($session->fresh()->provider_call_id)->toBe('call_123');
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v2/create-phone-call')
        && $request['to_number'] === '+15125550101'
        && $request['retell_llm_dynamic_variables']['contact_company'] === 'Joe Plumbing'
        && $request['retell_llm_dynamic_variables']['business_city'] === 'Austin'
        && str_contains($request['retell_llm_dynamic_variables']['preview_status'], 'already built'));
});

test('an interested business that asks for the preview is emailed it once and moved along the pipeline', function () {
    Mail::fake();
    $lead = Lead::factory()->create([
        'team_id' => $this->team->id, 'phone' => '+15125550101', 'email' => null, 'status' => LeadStatus::SiteGenerated,
    ]);
    Site::factory()->create(['lead_id' => $lead->id, 'team_id' => $this->team->id]);
    ringLead($lead);

    $call = ['call_id' => 'call_123', 'disconnection_reason' => 'user_hangup', 'duration_ms' => 90000, 'call_cost' => ['combined_cost' => 12]];
    $analysed = $call + ['call_analysis' => [
        'call_summary' => 'They want to see the website.',
        'custom_analysis_data' => ['interested' => true, 'wants_preview' => true, 'email_address' => 'Joe@Example.test', 'interest_score' => 80],
    ]];

    retellEvent('call_ended', $call)->assertOk();
    retellEvent('call_analyzed', $analysed)->assertOk();
    retellEvent('call_analyzed', $analysed)->assertOk();

    $lead->refresh();
    $session = VoiceCallSession::query()->sole();

    expect($session->outcome)->toBe('interested')
        ->and($lead->status)->toBe(LeadStatus::Interested)
        ->and($lead->email)->toBe('joe@example.test')
        ->and($lead->next_follow_up_at?->isToday())->toBeTrue()
        ->and($lead->activities()->where('type', LeadActivityType::AiCall)->count())->toBe(1)
        ->and(VoiceUsageLedger::query()->where('type', 'call_charge')->count())->toBe(1);
    Mail::assertQueued(OutreachEmail::class, 1);
    Mail::assertQueued(OutreachEmail::class, fn (OutreachEmail $mail) => $mail->hasTo('joe@example.test'));

    $this->actingAs($this->user)->get(route('ai-calling.history', ['current_team' => $this->team->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sessions.data.0.preview_sent', true)
            ->where('sessions.data.0.lead_id', $lead->id));
});

test('a business that asks not to be called again is never rung or emailed again', function () {
    Mail::fake();
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550101', 'email' => 'old@example.test']);
    Site::factory()->create(['lead_id' => $lead->id, 'team_id' => $this->team->id]);
    ringLead($lead);

    retellEvent('call_ended', ['call_id' => 'call_123', 'disconnection_reason' => 'agent_hangup', 'duration_ms' => 20000])->assertOk();
    retellEvent('call_analyzed', ['call_id' => 'call_123', 'call_analysis' => [
        'custom_analysis_data' => ['opted_out' => true, 'wants_preview' => true],
    ]])->assertOk();

    expect(VoiceContact::query()->sole()->do_not_call)->toBeTrue()
        ->and(VoiceCampaign::query()->sole()->campaignContacts()->sole()->status)->toBe('excluded');
    Mail::assertNothingQueued();
    $this->actingAs($this->user)->getJson(route('ai-calling.leads', ['current_team' => $this->team->slug]))
        ->assertJsonPath('people.0.blocked', true);
});

test('an unanswered call is tried again later', function () {
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+15125550101']);
    ringLead($lead);

    retellEvent('call_ended', ['call_id' => 'call_123', 'disconnection_reason' => 'dial_no_answer', 'duration_ms' => 0])->assertOk();

    $enrolled = VoiceCampaign::query()->sole()->campaignContacts()->sole();
    expect($enrolled->status)->toBe('pending')
        ->and($enrolled->next_attempt_at?->isFuture())->toBeTrue()
        ->and(VoiceUsageLedger::query()->where('type', 'call_charge')->count())->toBe(0);
});

test('events without a valid signature are refused', function () {
    $this->postJson('/webhooks/retell', ['event' => 'call_ended', 'call' => ['call_id' => 'x']])->assertUnauthorized();
});

test('publishing an agent teaches it to sell the website', function () {
    $this->actingAs($this->user)->post(route('ai-calling.agents.store', ['current_team' => $this->team->slug]), [
        'name' => 'Sam', 'business_name' => 'Bright Sites', 'template' => 'website_pitch', 'personality' => 'friendly',
        'speaking_speed' => 'normal', 'knowledge' => ['pricing' => '$499 one time'], 'qualification_questions' => [],
    ])->assertSessionHasNoErrors();
    $agent = VoiceAgent::query()->sole();

    $this->actingAs($this->user)->post(route('ai-calling.agents.publish', ['current_team' => $this->team->slug, 'agent' => $agent->id]));

    expect($agent->fresh()->status)->toBe('published')
        ->and($agent->fresh()->provider_agent_id)->toBe('agent_1');
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/create-retell-llm')
        && str_contains($request['general_prompt'], '$499 one time')
        && str_contains($request['general_prompt'], '{{contact_company}}'));
});

test('a test call rings the typed number as if it were the chosen lead and leaves the lead alone', function () {
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'name' => 'Joe Plumbing', 'phone' => '+15125550101']);
    $agent = VoiceAgent::factory()->published()->create(['team_id' => $this->team->id]);
    $number = VoicePhoneNumber::factory()->create(['team_id' => $this->team->id]);

    $this->actingAs($this->user)->postJson(route('ai-calling.test-calls.store', ['current_team' => $this->team->slug]), [
        'agent_id' => $agent->id, 'phone_number_id' => $number->id, 'to' => '+15125550999', 'lead_id' => $lead->id,
    ])->assertOk();

    expect(VoiceCallSession::query()->sole()->contact_id)->toBeNull()
        ->and($lead->fresh()->status)->toBe($lead->status);
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v2/create-phone-call')
        && $request['to_number'] === '+15125550999'
        && $request['retell_llm_dynamic_variables']['contact_company'] === 'Joe Plumbing');
});

test('each business is only rung inside the calling hours of its own local time', function () {
    // Monday 15:00 UTC: 10:00 in New York, still 05:00 in Honolulu.
    $this->travelTo('2026-11-30 15:00:00');
    $hawaii = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+18085550101', 'state' => 'HI']);
    $newYork = Lead::factory()->create(['team_id' => $this->team->id, 'phone' => '+12125550101', 'state' => 'New York']);
    $campaign = VoiceCampaign::factory()->create([
        'team_id' => $this->team->id, 'user_id' => $this->user->id,
        'timezone' => 'Africa/Lagos', 'calling_hours_start' => '09:00', 'calling_hours_end' => '17:00',
    ]);
    $this->actingAs($this->user)->post(
        route('ai-calling.campaigns.leads', ['current_team' => $this->team->slug, 'campaign' => $campaign->id]),
        ['selection' => ['lead_ids' => [$hawaii->id, $newYork->id]]],
    )->assertSessionHasNoErrors();

    app(VoiceCallScheduler::class)->dispatchDue();

    expect(VoiceCallSession::query()->sole()->to_number)->toBe('+12125550101');
});
