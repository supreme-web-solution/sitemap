<?php

use App\Models\User;
use App\Models\VoiceAuditLog;
use App\Models\VoiceCallSession;
use App\Models\VoiceSetting;
use App\Services\Voice\VoiceOutcomeService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'inertia.ssr.enabled' => false,
        'ai_calling.retell.api_key' => 'retell-test-key',
        'ai_calling.zernio.api_key' => null,
    ]);
    Http::preventStrayRequests();

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

/** A finished call in this workspace. */
function recordedCall(int $teamId, array $attributes = []): VoiceCallSession
{
    static $made = 0;
    $made++;

    return VoiceCallSession::query()->create($attributes + [
        'team_id' => $teamId, 'idempotency_key' => "recorded-{$made}", 'from_number' => '+15125550100',
        'to_number' => '+15125550101', 'status' => 'ended', 'duration_seconds' => 30,
    ]);
}

test('a recording plays through the app for its own workspace only', function () {
    $url = 'https://recordings.example.test/abc/recording.wav';
    Http::fake([$url => fn (HttpRequest $request) => $request->hasHeader('Range')
        ? Http::response('RIFF', 206, ['Content-Range' => 'bytes 0-3/8'])
        : Http::response('RIFFWAVE')]);
    $call = recordedCall($this->team->id, ['recording_url' => $url]);
    $silent = recordedCall($this->team->id);
    $route = fn (VoiceCallSession $session, array $query = []) => route('ai-calling.history.recording', ['current_team' => $this->team->slug, 'session' => $session->id] + $query);

    $this->actingAs($this->user)->get(route('ai-calling.history', ['current_team' => $this->team->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sessions.data.0.has_recording', false)
            ->where('sessions.data.1.has_recording', true)
            ->missing('sessions.data.1.recording_url'));

    expect($this->get($route($call))->assertOk()->assertHeader('Content-Type', 'audio/wav')->streamedContent())->toBe('RIFFWAVE');
    expect($this->get($route($call), ['Range' => 'bytes=0-3'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-3/8')->streamedContent())->toBe('RIFF');
    $this->get($route($call, ['download' => 1]))->assertHeader('Content-Disposition', "attachment; filename=\"call-{$call->id}.wav\"");
    $this->get($route($silent))->assertNotFound();

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->get(route('ai-calling.history.recording', ['current_team' => $stranger->currentTeam->slug, 'session' => $call->id]))
        ->assertNotFound();
});

test('an expired recording address is looked up again', function () {
    $new = 'https://recordings.example.test/new.wav';
    Http::fake([
        '*/old.wav' => Http::response('', 403),
        $new => Http::response('RIFF'),
        '*/v2/get-call/call_1' => Http::response(['recording_url' => $new]),
    ]);
    $call = recordedCall($this->team->id, ['recording_url' => 'https://recordings.example.test/old.wav', 'provider_call_id' => 'call_1']);

    $response = $this->actingAs($this->user)->get(route('ai-calling.history.recording', ['current_team' => $this->team->slug, 'session' => $call->id]));

    expect($response->assertOk()->streamedContent())->toBe('RIFF')
        ->and($call->refresh()->recording_url)->toBe($new);
});

test('a recording that arrives with the summary is kept only when recording is on', function (bool $on) {
    VoiceSetting::query()->create(['team_id' => $this->team->id, 'recording_enabled' => $on]);
    $call = recordedCall($this->team->id, ['provider_call_id' => 'call_late']);

    app(VoiceOutcomeService::class)->handle([
        'event' => 'call_analyzed', 'call_id' => 'call_late',
        'call' => ['call_id' => 'call_late', 'recording_url' => 'https://recordings.example.test/late.wav'],
    ]);

    expect($call->refresh()->recording_url)->toBe($on ? 'https://recordings.example.test/late.wav' : null);
})->with([true, false]);

test('failures are shown to platform admins and not to the workspace', function () {
    config(['admin.emails' => ['boss@example.test']]);
    $admin = User::factory()->create(['email' => 'boss@example.test']);
    $entry = fn (string $action, string $severity, string $summary) => VoiceAuditLog::query()->create([
        'team_id' => $this->team->id, 'action' => $action, 'severity' => $severity, 'summary' => $summary,
        'meta' => ['error' => 'Zernio said no'],
    ]);
    $entry('agent_published', 'info', 'Published Sam');
    $entry('call_failed', 'error', 'Call could not be placed');
    $entry('number_connect_failed', 'warning', 'Setting up a number failed');

    $this->actingAs($this->user)->get(route('ai-calling.activity', ['current_team' => $this->team->slug, 'severity' => 'error']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.summary', 'Published Sam')
            ->where('logs.data.0.meta', null));

    $this->actingAs($admin)->get(route('admin.ai-calling.settings'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('failures.data', 2)
            ->where('failures.data.1.summary', 'Call could not be placed')
            ->where('failures.data.1.workspace', $this->team->name)
            ->where('failures.data.1.error', 'Zernio said no'));
});
