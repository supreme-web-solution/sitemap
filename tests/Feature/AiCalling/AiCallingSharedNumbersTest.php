<?php

use App\Jobs\PlaceVoiceCallJob;
use App\Models\User;
use App\Models\VoiceAuditLog;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;
use App\Models\VoicePhoneNumber;
use App\Models\VoiceUsageLedger;
use App\Services\Voice\NumberSetupException;
use App\Services\Voice\VoiceCallScheduler;
use App\Services\Voice\VoiceNumberService;
use App\Services\Voice\VoiceProviderInterface;
use App\Services\Voice\ZernioVoiceClient;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.kill_switch' => false,
        'ai_calling.billing.unlimited' => false,
        'ai_calling.numbers.shared_mode' => true,
        'inertia.ssr.enabled' => false,
        'admin.emails' => ['boss@example.test'],
    ]);

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
    $this->admin = User::factory()->create(['email' => 'boss@example.test']);
    VoiceUsageLedger::query()->create(['team_id' => $this->team->id, 'type' => 'admin_grant', 'credits' => 500]);
});

/** A number the platform admin set up for every workspace. */
function sharedNumber(string $e164, ?int $dailyLimit = null): VoicePhoneNumber
{
    return VoicePhoneNumber::factory()->create([
        'team_id' => null,
        'shared' => true,
        'e164' => $e164,
        'daily_call_limit' => $dailyLimit,
    ]);
}

/** A running campaign with no number of its own and one person to call. */
function sharedCampaign(): VoiceCampaign
{
    $campaign = VoiceCampaign::factory()->create([
        'team_id' => test()->team->id,
        'user_id' => test()->user->id,
        'status' => 'running',
        'timezone' => 'UTC',
        'calling_hours_start' => '00:00',
        'calling_hours_end' => '23:59',
        'phone_number_id' => null,
    ]);
    VoiceCampaignContact::query()->create([
        'campaign_id' => $campaign->id,
        'contact_id' => VoiceContact::query()->create([
            'team_id' => test()->team->id,
            'phone_e164' => '+15125559100',
        ])->id,
        'status' => 'pending',
    ]);

    return $campaign;
}

test('customers cannot buy or add a number while shared numbers are on', function () {
    $this->actingAs($this->user)
        ->post(route('ai-calling.numbers.store', ['current_team' => $this->team->slug]), ['e164' => '+15125550199'])
        ->assertRedirect();

    expect(VoicePhoneNumber::query()->where('team_id', $this->team->id)->count())->toBe(0);
});

test('getting a number is refused with the reason while shared numbers are on', function () {
    expect(fn () => app(VoiceNumberService::class)->buyAndConnect($this->team->id, '+15125550198', 'US'))
        ->toThrow(NumberSetupException::class, 'Shared numbers are on');
    expect(fn () => app(VoiceNumberService::class)->connectFree($this->team->id, '+15125550197'))
        ->toThrow(NumberSetupException::class, 'Shared numbers are on');
});

test('a campaign calls from the shared number and needs no number of its own', function () {
    Queue::fake();
    $shared = sharedNumber('+15125550300');
    $campaign = sharedCampaign();

    app(VoiceCallScheduler::class)->dispatchDue();

    $session = VoiceCallSession::query()->where('campaign_id', $campaign->id)->sole();
    expect($session->from_number)->toBe($shared->e164);
    Queue::assertPushed(PlaceVoiceCallJob::class);
});

test('a shared number stops taking calls once it reaches its daily limit', function () {
    Queue::fake();
    sharedNumber('+15125550301', 1);
    $campaign = sharedCampaign();
    VoiceCallSession::query()->create([
        'team_id' => $this->team->id,
        'campaign_id' => $campaign->id,
        'from_number' => '+15125550301',
        'to_number' => '+15125559999',
        'idempotency_key' => 'test-earlier-today-'.$campaign->id,
        'status' => 'completed',
    ]);

    app(VoiceCallScheduler::class)->dispatchDue();

    expect(VoiceCallSession::query()->where('campaign_id', $campaign->id)->count())->toBe(1)
        ->and(VoiceAuditLogCount('number_daily_limit_reached'))->toBe(1);
});

test('the admin sets a daily call limit for a shared number and clears it', function () {
    $number = sharedNumber('+15125550302');

    $this->actingAs($this->admin)
        ->patch(route('admin.ai-calling.numbers.daily-limit', $number), ['daily_call_limit' => 25])
        ->assertRedirect();
    expect($number->fresh()->daily_call_limit)->toBe(25);

    $this->actingAs($this->admin)
        ->patch(route('admin.ai-calling.numbers.daily-limit', $number), ['daily_call_limit' => null])
        ->assertRedirect();
    expect($number->fresh()->daily_call_limit)->toBeNull();
});

test('a customer cannot change or remove a shared number', function () {
    $number = sharedNumber('+15125550303');

    $this->actingAs($this->user)
        ->delete(route('ai-calling.numbers.destroy', ['current_team' => $this->team->slug, 'number' => $number->id]))
        ->assertNotFound();

    expect($number->fresh())->not->toBeNull();
});

test('shared numbers cannot be turned on without a number to call from', function () {
    config(['ai_calling.numbers.shared_mode' => false]);

    $this->actingAs($this->admin)
        ->put(route('admin.ai-calling.numbers.shared'), ['on' => true])
        ->assertRedirect();

    $this->assertDatabaseMissing('ai_calling_settings', ['key' => 'shared_numbers']);
});

/** How many activity entries of this kind were written for the team. */
function VoiceAuditLogCount(string $reason): int
{
    return VoiceAuditLog::query()
        ->where('action', 'campaign_waiting')
        ->where('meta->reason', $reason)
        ->count();
}

test('a shared number that is already set up cannot be retried', function () {
    $this->mock(VoiceProviderInterface::class, fn ($mock) => $mock->shouldReceive('configured')->andReturn(true));
    $this->mock(ZernioVoiceClient::class, fn ($mock) => $mock->shouldReceive('configured')->andReturn(true));
    $number = sharedNumber('+15125550303');

    expect(fn () => app(VoiceNumberService::class)->retryShared($number))
        ->toThrow(NumberSetupException::class, 'already set up');
});

test('a number still in WhatsApp verification keeps its row and asks for a retry', function () {
    $this->mock(ZernioVoiceClient::class, function ($mock) {
        $mock->shouldReceive('configured')->andReturn(true);
        $mock->shouldReceive('listNumbers')->andReturn([['id' => 'zn_304', 'e164' => '+15125550304', 'country' => 'US', 'intent' => '']]);
        $mock->shouldReceive('disableCalling')->andThrow(new RuntimeException('Zernio attach number failed (409): {"error":"This number is mid WhatsApp verification"}'));
    });
    $this->mock(VoiceProviderInterface::class, fn ($mock) => $mock->shouldReceive('configured')->andReturn(true));

    $number = null;
    try {
        app(VoiceNumberService::class)->connectShared('+15125550304', null);
    } catch (NumberSetupException $e) {
        expect($e->getMessage())->toContain('Try again');
    }

    $record = VoicePhoneNumber::query()->where('e164', '+15125550304')->first();
    expect($record)->not->toBeNull()
        ->and($record->status)->toBe('error')
        ->and($record->shared)->toBeTrue();
});
