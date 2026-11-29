<?php

use App\Enums\TeamRole;
use App\Models\User;
use App\Models\VoiceAuditLog;
use App\Models\VoiceCallSession;
use App\Models\VoiceCampaign;
use App\Models\VoiceNumberOrder;
use App\Models\VoicePhoneNumber;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'inertia.ssr.enabled' => false,
        'ai_calling.retell.api_key' => 'retell-test-key',
        'ai_calling.zernio.api_key' => 'zernio-test-key',
        'ai_calling.zernio.profile_id' => 'profile_1',
    ]);
    Http::preventStrayRequests();

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

/**
 * Both providers, with one carrier number bought under the given order reference.
 *
 * @param  array<string, mixed>  $overrides  matched before the defaults
 */
function fakeNumberRemoval(string $intent, array $overrides = []): void
{
    Http::fake($overrides + [
        '*/v1/phone-numbers/sip-trunks/*' => Http::response([]),
        '*/v1/phone-numbers/num_1/sip-trunk' => Http::response([]),
        '*/v1/phone-numbers/num_1' => Http::response([]),
        '*/v1/phone-numbers' => Http::response(['numbers' => [
            ['_id' => 'num_1', 'phoneNumber' => '+447700900001', 'status' => 'active', 'profileId' => 'profile_1', 'purchaseIntentId' => $intent],
        ]]),
        '*/v1/voice/calls/estimate*' => Http::response(['perMinuteUsd' => 0.05]),
        '*/delete-phone-number/*' => Http::response(null, 204),
        '*/update-phone-number/*' => Http::response([]),
    ]);
}

/** @param  array<string, mixed>  $attributes */
function workspaceNumber(array $attributes = []): VoicePhoneNumber
{
    return VoicePhoneNumber::factory()->create($attributes + [
        'team_id' => test()->team->id, 'e164' => '+447700900001', 'zernio_number_id' => 'num_1', 'zernio_trunk_id' => 'trunk_1',
    ]);
}

/** @return list<string> every change asked of a provider, in order */
function providerChanges(): array
{
    return Http::recorded()->map(fn (array $pair) => $pair[0])
        ->reject(fn (HttpRequest $request) => $request->method() === 'GET')
        ->map(fn (HttpRequest $request) => $request->method().' '.preg_replace('#^https://[^/]+(/api)?#', '', $request->url()))
        ->values()->all();
}

function removeNumber(VoicePhoneNumber $number): mixed
{
    return test()->actingAs(test()->user)
        ->delete(route('ai-calling.numbers.destroy', ['current_team' => test()->team->slug, 'number' => $number->id]));
}

function forwardNumber(VoicePhoneNumber $number, ?string $to): mixed
{
    return test()->actingAs(test()->user)
        ->put(route('ai-calling.numbers.forwarding', ['current_team' => test()->team->slug, 'number' => $number->id]), ['forward_to' => $to]);
}

test('removing a number the workspace got through the app releases it for good', function (string $prefix) {
    fakeNumberRemoval($prefix.$this->team->id.'-abc');
    $number = workspaceNumber();
    $campaign = VoiceCampaign::factory()->create(['team_id' => $this->team->id, 'phone_number_id' => $number->id, 'status' => 'stopped']);
    $order = VoiceNumberOrder::factory()->create(['team_id' => $this->team->id, 'zernio_number_id' => 'num_1', 'status' => VoiceNumberOrder::IN_REVIEW]);

    removeNumber($number)->assertSessionHasNoErrors()->assertRedirect();

    // Off the trunk before the carrier will take it back.
    expect(providerChanges())->toBe([
        'DELETE /delete-phone-number/+447700900001',
        'DELETE /v1/phone-numbers/num_1/sip-trunk',
        'DELETE /v1/phone-numbers/sip-trunks/trunk_1',
        'DELETE /v1/phone-numbers/num_1',
    ])
        ->and(VoicePhoneNumber::query()->count())->toBe(0)
        ->and($campaign->refresh()->phone_number_id)->toBeNull()
        // An identity check still open for it must not connect it again.
        ->and($order->refresh()->status)->toBe(VoiceNumberOrder::READY)
        ->and(VoiceAuditLog::query()->where('action', 'number_removed')->sole()->meta)->toBe(['released' => true]);
})->with(['bought outright' => 'mapmatic-team', 'identity check' => 'mapmatic-kyc-t']);

test('a number the workspace did not order is only disconnected', function (string $intent) {
    fakeNumberRemoval($intent);

    removeNumber(workspaceNumber())->assertSessionHasNoErrors();

    expect(providerChanges())->toContain('DELETE /v1/phone-numbers/num_1/sip-trunk')
        ->not->toContain('DELETE /v1/phone-numbers/num_1')
        ->and(VoicePhoneNumber::query()->count())->toBe(0);
})->with(['added outside the app' => '', 'bought by another workspace' => 'mapmatic-team999999-abc']);

test('a number a campaign still needs stays', function (string $status) {
    fakeNumberRemoval('');
    $number = workspaceNumber();
    VoiceCampaign::factory()->create(['team_id' => $this->team->id, 'phone_number_id' => $number->id, 'status' => $status, 'name' => 'Spring']);

    removeNumber($number)->assertSessionHasErrors([
        'remove_number' => '+447700900001 is used by the campaign "Spring". Stop that campaign first, then remove the number.',
    ]);

    expect($number->refresh()->status)->toBe('active');
    Http::assertNothingSent();
})->with(['draft', 'running', 'paused']);

test('a number with a call still going stays', function () {
    fakeNumberRemoval('');
    $number = workspaceNumber();
    VoiceCallSession::query()->create([
        'team_id' => $this->team->id, 'idempotency_key' => 'live-1', 'from_number' => $number->e164,
        'to_number' => '+447700900999', 'status' => 'ongoing',
    ]);

    removeNumber($number)->assertSessionHasErrors(['remove_number' => 'A call from this number is still going. Try again when it ends.']);

    expect($number->refresh()->status)->toBe('active');
    Http::assertNothingSent();
});

test('things already gone at the providers do not stop a removal', function () {
    fakeNumberRemoval('mapmatic-team'.$this->team->id.'-abc', [
        '*/delete-phone-number/*' => Http::response(['message' => 'Cannot find requested asset under given api key.'], 422),
        '*/v1/phone-numbers/sip-trunks/*' => Http::response(['error' => 'Not found'], 404),
        '*/v1/phone-numbers/num_1/sip-trunk' => Http::response(['error' => 'Not found'], 404),
        '*/v1/phone-numbers/num_1' => Http::response(['error' => 'Number already released'], 400),
    ]);

    removeNumber(workspaceNumber(['status' => 'error']))->assertSessionHasNoErrors();

    expect(VoicePhoneNumber::query()->count())->toBe(0);
});

test('a removal that fails partway keeps the number so it can be finished', function () {
    fakeNumberRemoval('mapmatic-team'.$this->team->id.'-abc', [
        '*/v1/phone-numbers/num_1' => Http::sequence()->push(['error' => 'Carrier is down'], 503)->push([]),
    ]);
    $number = workspaceNumber(['forward_to' => '+447700900555']);

    removeNumber($number)->assertSessionHasErrors([
        'remove_number' => 'We could not remove that number right now. Please try again, or contact support.',
    ]);

    expect($number->refresh()->status)->toBe('error')
        ->and($number->forward_to)->toBeNull()
        ->and(VoiceAuditLog::query()->failures()->sole()->meta['error'])->toContain('Carrier is down')
        ->and(VoiceAuditLog::query()->forCustomers()->count())->toBe(0);

    removeNumber($number)->assertSessionHasNoErrors();
    expect(VoicePhoneNumber::query()->count())->toBe(0);
});

test('nothing changes when the carrier cannot say whose the number is', function () {
    fakeNumberRemoval('', ['*/v1/phone-numbers' => Http::response(['error' => 'down'], 500)]);
    $number = workspaceNumber();

    removeNumber($number)->assertSessionHasErrors('remove_number');

    expect($number->refresh()->status)->toBe('active')
        ->and(providerChanges())->toBe([]);
});

test('only owners and admins of the workspace that holds a number can remove or forward it', function () {
    $number = workspaceNumber();
    $member = User::factory()->create();
    $this->team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($this->team);
    $stranger = User::factory()->create();

    foreach ([[$member, $this->team, 403], [$stranger, $stranger->currentTeam, 404]] as [$user, $team, $status]) {
        $this->actingAs($user)
            ->delete(route('ai-calling.numbers.destroy', ['current_team' => $team->slug, 'number' => $number->id]))
            ->assertStatus($status);
        $this->put(route('ai-calling.numbers.forwarding', ['current_team' => $team->slug, 'number' => $number->id]), ['forward_to' => '+447700900555'])
            ->assertStatus($status);
    }

    expect($number->refresh()->forward_to)->toBeNull();
    Http::assertNothingSent();
});

test('callbacks can be forwarded to a phone and switched off', function () {
    fakeNumberRemoval('');
    $number = workspaceNumber();

    forwardNumber($number, '+234 (903) 680-2000')->assertSessionHasNoErrors();

    expect($number->refresh()->forward_to)->toBe('+2349036802000');
    Http::assertSent(fn (HttpRequest $request) => $request->method() === 'PATCH'
        && str_ends_with($request->url(), '/update-phone-number/+447700900001')
        && $request['fallback_number'] === '+2349036802000' && $request['inbound_fallback_enabled'] === true);
    $this->get(route('ai-calling.index', ['current_team' => $this->team->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('numbers.0.forward_to', '+2349036802000')
            ->missing('numbers.0.last_error'));

    forwardNumber($number, null)->assertSessionHasNoErrors();

    expect($number->refresh()->forward_to)->toBeNull();
    Http::assertSent(fn (HttpRequest $request) => $request->method() === 'PATCH'
        && $request['fallback_number'] === null && $request['inbound_fallback_enabled'] === false);
});

test('callbacks are not forwarded to a phone that cannot take them', function (string $to, string $message) {
    fakeNumberRemoval('', ['*/v1/voice/calls/estimate*' => Http::response(['perMinuteUsd' => 1.2, 'trunk' => ['wouldBlock' => true]])]);
    $number = workspaceNumber();
    VoicePhoneNumber::factory()->create(['e164' => '+447700900002']);

    forwardNumber($number, $to)->assertSessionHasErrors(['forward_to' => $message]);

    expect($number->refresh()->forward_to)->toBeNull()
        ->and(providerChanges())->toBe([]);
})->with([
    'no country code' => ['07700 900555', 'Enter the full number, starting with + and the country code.'],
    'the number itself' => ['+447700900001', 'Enter a phone you can answer, not one of your calling numbers.'],
    'another calling number' => ['+447700900002', 'Enter a phone you can answer, not one of your calling numbers.'],
    'a blocked destination' => ['+8816000000000', 'Calls to that country are not enabled yet. Contact support to turn them on.'],
]);

test('a number that is not ready cannot be forwarded', function () {
    fakeNumberRemoval('');
    $number = workspaceNumber(['status' => 'error']);

    forwardNumber($number, '+447700900555')->assertSessionHasErrors(['forward_to' => 'This number is not ready yet.']);

    Http::assertNothingSent();
});

test('a forwarding change the provider rejects is not saved', function () {
    fakeNumberRemoval('', ['*/update-phone-number/*' => Http::response(['message' => 'No such number'], 400)]);
    $number = workspaceNumber();

    forwardNumber($number, '+447700900555')->assertSessionHasErrors([
        'forward_to' => 'We could not save that right now. Please try again, or contact support.',
    ]);

    expect($number->refresh()->forward_to)->toBeNull()
        ->and(VoiceAuditLog::query()->failures()->sole()->meta['error'])->toContain('No such number');
});
