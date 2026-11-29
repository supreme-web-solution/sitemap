<?php

use App\Enums\TeamRole;
use App\Models\User;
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

/** The carrier and calling service answering a purchase and its setup. */
function fakeNumberPurchase(): void
{
    Http::fake([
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
