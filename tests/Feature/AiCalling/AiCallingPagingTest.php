<?php

use App\Models\Lead;
use App\Models\User;
use App\Models\VoiceAgent;
use App\Models\VoiceAuditLog;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceUsageLedger;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'inertia.ssr.enabled' => false,
        'ai_calling.retell.api_key' => null,
        'ai_calling.zernio.api_key' => null,
    ]);
    Http::preventStrayRequests();

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

test('each calling list sends one page at a time', function (string $route, string $prop, int $perPage, Closure $make) {
    $make($this->team->id, $perPage + 3);
    $url = fn (int $page) => route($route, ['current_team' => $this->team->slug, 'page' => $page]);

    $this->actingAs($this->user)->get($url(1))->assertInertia(fn (Assert $page) => $page
        ->has("{$prop}.data", $perPage)
        ->where("{$prop}.total", $perPage + 3));
    $this->actingAs($this->user)->get($url(2))->assertInertia(fn (Assert $page) => $page
        ->has("{$prop}.data", 3));
})->with([
    'call history' => ['ai-calling.history', 'sessions', 25, function (int $teamId, int $count) {
        foreach (range(1, $count) as $i) {
            VoiceCallSession::query()->create([
                'team_id' => $teamId, 'idempotency_key' => "call-{$i}", 'from_number' => '+15125550100',
                'to_number' => '+15125550101', 'status' => 'ended',
            ]);
        }
    }],
    'campaigns' => ['ai-calling.campaigns.index', 'campaigns', 10, fn (int $teamId, int $count) => VoiceCampaign::factory()->count($count)->create(['team_id' => $teamId])],
    'voice agents' => ['ai-calling.agents.index', 'agents', 12, fn (int $teamId, int $count) => VoiceAgent::factory()->count($count)->create(['team_id' => $teamId])],
    'activity' => ['ai-calling.activity', 'logs', 30, function (int $teamId, int $count) {
        foreach (range(1, $count) as $i) {
            VoiceAuditLog::query()->create(['team_id' => $teamId, 'action' => 'test', 'summary' => "Entry {$i}"]);
        }
    }],
    'credit entries' => ['ai-calling.credits', 'ledger', 20, function (int $teamId, int $count) {
        foreach (range(1, $count) as $i) {
            VoiceUsageLedger::query()->create(['team_id' => $teamId, 'type' => 'admin_grant', 'credits' => 1]);
        }
    }],
]);

test('call history leaves transcripts out until a call is opened', function () {
    $session = VoiceCallSession::query()->create([
        'team_id' => $this->team->id, 'idempotency_key' => 'call-1', 'from_number' => '+15125550100',
        'to_number' => '+15125550101', 'status' => 'ended', 'transcript' => 'Agent: Hello there.',
    ]);

    $this->actingAs($this->user)->get(route('ai-calling.history', ['current_team' => $this->team->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sessions.data.0.has_transcript', true)
            ->missing('sessions.data.0.transcript'));
    $this->getJson(route('ai-calling.history.transcript', ['current_team' => $this->team->slug, 'session' => $session->id]))
        ->assertJsonPath('transcript', 'Agent: Hello there.');
});

test('the lead picker loads leads in batches as more are asked for', function () {
    Lead::factory()->count(53)->create(['team_id' => $this->team->id, 'phone' => fn () => '+1512'.fake()->unique()->numerify('#######')]);

    $this->actingAs($this->user)->getJson(route('ai-calling.leads', ['current_team' => $this->team->slug]))
        ->assertJsonCount(50, 'people')->assertJsonPath('total', 53)->assertJsonPath('next', 2);
    $this->getJson(route('ai-calling.leads', ['current_team' => $this->team->slug, 'page' => 2]))
        ->assertJsonCount(3, 'people')->assertJsonPath('next', null);
});
