<?php

use App\Enums\TeamRole;
use App\Models\User;
use App\Models\VoiceNumberOrder;
use App\Models\VoicePhoneNumber;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'ai_calling.enabled' => true,
        'ai_calling.numbers.allow_purchase' => true,
        'ai_calling.numbers.monthly_fee_credits' => 0,
        'ai_calling.numbers.max_per_organization' => 3,
        'ai_calling.retell.api_key' => 'retell-test-key',
        'ai_calling.zernio.api_key' => 'zernio-test-key',
        'ai_calling.zernio.profile_id' => 'profile_1',
    ]);
    Http::preventStrayRequests();

    $this->user = User::factory()->create();
    $this->team = $this->user->currentTeam;
});

/** The carrier's list of countries: the US sells at once, the UK asks for documents. */
function carrierCountries(): array
{
    $type = fn (string $type, bool $needsKyc) => ['numberType' => $type, 'needsKyc' => $needsKyc, 'callsAvailable' => true, 'fulfilment' => 'instant'];

    return ['countries' => [
        ['code' => 'US', 'types' => [$type('local', false), $type('toll_free', false)]],
        ['code' => 'GB', 'types' => [$type('mobile', true), $type('local', true)]],
    ]];
}

/** The carrier and calling service answering a purchase and its setup. */
function fakeNumberPurchase(): void
{
    Http::fake([
        '*/v1/phone-numbers/countries' => Http::response(carrierCountries()),
        '*/v1/phone-numbers/purchase' => Http::response(['phoneNumber' => ['id' => 'num_1', 'phoneNumber' => '+15125550111']]),
        '*/v1/phone-numbers/sip-trunks' => Http::response([
            'id' => 'trunk_1', 'termination' => ['uri' => 'sip.example.test', 'username' => 'user'], 'digestPassword' => 'secret',
        ]),
        '*/v1/phone-numbers/num_1/voice' => Http::response([]),
        '*/v1/phone-numbers/num_1/sip-trunk' => Http::response([]),
        '*/import-phone-number' => Http::response([]),
    ]);
}

test('a workspace owner can buy a number in the app and it is ready for calls', function () {
    fakeNumberPurchase();

    $this->actingAs($this->user)->post(route('ai-calling.numbers.buy', ['current_team' => $this->team->slug]), [
        'e164' => '+15125550111', 'country' => 'US',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $number = VoicePhoneNumber::query()->sole();
    expect($number->team_id)->toBe($this->team->id)
        ->and($number->status)->toBe('active')
        ->and($number->zernio_trunk_id)->toBe('trunk_1');
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v1/phone-numbers/purchase')
        && $request['phoneNumber'] === '+15125550111' && $request['profileId'] === 'profile_1');
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/import-phone-number'));
});

test('a second purchase within minutes is only made once it is confirmed', function () {
    Http::fake(['*/v1/phone-numbers/purchase' => fn (HttpRequest $request) => ($request['allowMultiple'] ?? false)
        ? Http::response(['phoneNumber' => ['id' => 'num_1', 'phoneNumber' => '+15125550111']])
        : Http::response(['code' => 'PURCHASE_VELOCITY'], 409)]);
    fakeNumberPurchase();
    $url = route('ai-calling.numbers.buy', ['current_team' => $this->team->slug]);
    $number = ['e164' => '+15125550111', 'country' => 'US'];

    $this->actingAs($this->user)->post($url, $number)->assertSessionHasErrors('another_number');
    expect(VoicePhoneNumber::query()->count())->toBe(0);

    $this->post($url, $number + ['another' => true])->assertSessionHasNoErrors();
    expect(VoicePhoneNumber::query()->sole()->status)->toBe('active');
});

test('a team member cannot buy a number', function () {
    $member = User::factory()->create();
    $this->team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($this->team);

    $this->actingAs($member)->post(route('ai-calling.numbers.buy', ['current_team' => $this->team->slug]), [
        'e164' => '+15125550111', 'country' => 'US',
    ])->assertForbidden();

    Http::assertNothingSent();
});

test('nothing is bought once the workspace has its limit of numbers', function () {
    config(['ai_calling.numbers.max_per_organization' => 1]);
    VoicePhoneNumber::factory()->create(['team_id' => $this->team->id]);

    $this->actingAs($this->user)->post(route('ai-calling.numbers.buy', ['current_team' => $this->team->slug]), [
        'e164' => '+15125550111', 'country' => 'US',
    ]);

    expect(VoicePhoneNumber::query()->count())->toBe(1);
    Http::assertNothingSent();
});

test('a number claimed by another workspace is not offered', function () {
    VoicePhoneNumber::factory()->create(['e164' => '+15125550122', 'status' => 'error', 'zernio_number_id' => 'num_2']);
    Http::fake(['*/v1/phone-numbers' => Http::response(['numbers' => [
        ['_id' => 'num_2', 'phoneNumber' => '+15125550122', 'status' => 'active', 'profileId' => 'profile_1'],
        ['_id' => 'num_3', 'phoneNumber' => '+15125550133', 'status' => 'active', 'profileId' => 'profile_1'],
        ['_id' => 'num_4', 'phoneNumber' => '+15125550144', 'status' => 'active', 'profileId' => 'another_product'],
    ]])]);

    $this->actingAs($this->user)->getJson(route('ai-calling.numbers.free', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertJsonCount(1, 'numbers')
        ->assertJsonPath('numbers.0.e164', '+15125550133')
        ->assertJsonPath('can_buy', true);
});

/** A UK number as the carrier lists it once documents were sent for an order. */
function orderedNumber(VoiceNumberOrder $order, string $status, array $extra = []): array
{
    return $extra + [
        '_id' => 'num_1', 'phoneNumber' => '+442079460111', 'status' => $status, 'country' => 'GB',
        'profileId' => 'profile_1', 'purchaseIntentId' => $order->intent_id,
    ];
}

test('a country that needs documents sends the owner to the identity check instead of buying', function () {
    Http::fake([
        '*/v1/phone-numbers/countries' => Http::response(carrierCountries()),
        '*/v1/phone-numbers/kyc/share' => Http::response(['url' => 'https://verify.example.test/abc', 'expiresAt' => now()->addDays(7)->toIso8601String()]),
        '*/v1/phone-numbers' => Http::response(['numbers' => []]),
    ]);
    $url = fn (string $name) => route($name, ['current_team' => $this->team->slug]);

    $this->actingAs($this->user)->getJson($url('ai-calling.numbers.free'))
        ->assertJsonPath('rules.GB', ['local' => true, 'mobile' => true])
        ->assertJsonPath('rules.US', ['local' => false]);

    $this->post($url('ai-calling.numbers.buy'), ['e164' => '+442079460111', 'country' => 'GB']);
    Http::assertNotSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v1/phone-numbers/purchase'));

    $this->post($url('ai-calling.numbers.verify'), ['country' => 'GB', 'number_type' => 'local'])
        ->assertRedirect('https://verify.example.test/abc');
    // Asking again before sending anything reuses the same page.
    $this->post($url('ai-calling.numbers.verify'), ['country' => 'GB', 'number_type' => 'local'])
        ->assertRedirect('https://verify.example.test/abc');

    $order = VoiceNumberOrder::query()->sole();
    expect($order->team_id)->toBe($this->team->id)
        ->and($order->status)->toBe(VoiceNumberOrder::AWAITING_DOCUMENTS);
    Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v1/phone-numbers/kyc/share')
        && $request['purchaseIntentId'] === $order->intent_id && $request['numberType'] === 'local'
        && $request['profileId'] === 'profile_1'
        && $request['redirect_url'] === route('ai-calling.index', ['current_team' => $this->team->slug]));
    $this->getJson($url('ai-calling.numbers.free'))
        ->assertJsonPath('orders.0.continue_url', 'https://verify.example.test/abc');
});

test('an approved number is connected to the workspace that sent the documents', function () {
    $order = VoiceNumberOrder::factory()->create(['team_id' => $this->team->id]);
    fakeNumberPurchase();
    Http::fake(['*/v1/phone-numbers' => Http::sequence()
        ->push(['numbers' => [orderedNumber($order, 'pending_regulatory', ['verifyUrl' => 'https://id.example.test/x'])]])
        ->push(['numbers' => [orderedNumber($order, 'active')]])]);

    $this->artisan('voice:sync-number-orders')->assertSuccessful();
    expect($order->refresh()->status)->toBe(VoiceNumberOrder::IN_REVIEW)
        ->and($order->id_check_url)->toBe('https://id.example.test/x')
        ->and(VoicePhoneNumber::query()->count())->toBe(0);

    $this->artisan('voice:sync-number-orders')->assertSuccessful();
    $number = VoicePhoneNumber::query()->sole();
    expect($order->refresh()->status)->toBe(VoiceNumberOrder::READY)
        ->and($number->team_id)->toBe($this->team->id)
        ->and($number->e164)->toBe('+442079460111')
        ->and($number->status)->toBe('active');
});

test('a declined identity check shows the reason', function () {
    $order = VoiceNumberOrder::factory()->create(['team_id' => $this->team->id]);
    Http::fake(['*/v1/phone-numbers' => Http::response(['numbers' => [
        orderedNumber($order, 'regulatory_declined', ['regulatoryDeclineReason' => 'The address proof is too old.']),
    ]])]);

    $this->artisan('voice:sync-number-orders')->assertSuccessful();

    expect($order->refresh()->status)->toBe(VoiceNumberOrder::DECLINED)
        ->and($order->note)->toBe('The address proof is too old.');
});

test('a reviewer note that names a supplier is not shown to the customer', function () {
    $order = VoiceNumberOrder::factory()->create(['team_id' => $this->team->id]);
    Http::fake(['*/v1/phone-numbers' => Http::response(['numbers' => [
        orderedNumber($order, 'regulatory_declined', ['regulatoryDeclineReason' => 'Telnyx rejected the order.']),
    ]])]);

    $this->artisan('voice:sync-number-orders')->assertSuccessful();

    expect($order->refresh()->status)->toBe(VoiceNumberOrder::DECLINED)
        ->and($order->note)->toBeNull();
});

test('a number registered with the documents of one workspace is never offered to another', function () {
    $theirs = VoiceNumberOrder::factory()->create();
    Http::fake(['*/v1/phone-numbers' => Http::response(['numbers' => [orderedNumber($theirs, 'active')]])]);

    $this->actingAs($this->user)->getJson(route('ai-calling.numbers.free', ['current_team' => $this->team->slug]))
        ->assertJsonCount(0, 'numbers');
    $this->post(route('ai-calling.numbers.store', ['current_team' => $this->team->slug]), ['e164' => '+442079460111']);

    expect(VoicePhoneNumber::query()->count())->toBe(0);
});

test('a number under review counts toward the limit and cannot be removed', function () {
    config(['ai_calling.numbers.max_per_organization' => 1]);
    $order = VoiceNumberOrder::factory()->create(['team_id' => $this->team->id, 'status' => VoiceNumberOrder::IN_REVIEW]);
    Http::fake([
        '*/v1/phone-numbers/countries' => Http::response(carrierCountries()),
        '*/v1/phone-numbers' => Http::response(['numbers' => []]),
    ]);

    $this->actingAs($this->user)->post(route('ai-calling.numbers.verify', ['current_team' => $this->team->slug]), [
        'country' => 'GB', 'number_type' => 'mobile',
    ]);
    $this->delete(route('ai-calling.numbers.orders.destroy', ['current_team' => $this->team->slug, 'order' => $order->id]));

    expect(VoiceNumberOrder::query()->sole()->status)->toBe(VoiceNumberOrder::IN_REVIEW);
    Http::assertNotSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v1/phone-numbers/kyc/share'));
});

test('a team member cannot start an identity check', function () {
    $member = User::factory()->create();
    $this->team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($this->team);

    $this->actingAs($member)->post(route('ai-calling.numbers.verify', ['current_team' => $this->team->slug]), [
        'country' => 'GB', 'number_type' => 'local',
    ])->assertForbidden();

    Http::assertNothingSent();
});
