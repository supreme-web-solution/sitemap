<?php

use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->create(['email' => 'boss@example.test']);
    config(['admin.emails' => ['boss@example.test'], 'ai_calling.enabled' => true]);
});

test('an admin can switch calling off for the ticked accounts only', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $untouched = User::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.ai-calling.accounts.bulk'), [
            'enabled' => false,
            'scope' => 'selected',
            'ids' => [$first->id, $second->id],
        ])
        ->assertRedirect();

    expect($first->fresh()->ai_calling_disabled)->toBeTrue()
        ->and($second->fresh()->ai_calling_disabled)->toBeTrue()
        ->and($untouched->fresh()->ai_calling_disabled)->toBeFalsy();
});

test('select all matching switches every matching account, including pages not shown', function () {
    $match = User::factory()->create(['name' => 'Orla Matching']);
    $otherMatch = User::factory()->create(['name' => 'Orla Second']);
    $unrelated = User::factory()->create(['name' => 'Someone Else']);

    $this->actingAs($this->admin)
        ->post(route('admin.ai-calling.accounts.bulk'), [
            'enabled' => false,
            'scope' => 'matching',
            'q' => 'Orla',
            'only' => 'all',
        ])
        ->assertRedirect();

    expect($match->fresh()->ai_calling_disabled)->toBeTrue()
        ->and($otherMatch->fresh()->ai_calling_disabled)->toBeTrue()
        ->and($unrelated->fresh()->ai_calling_disabled)->toBeFalsy();
});

test('bulk switching back on only touches accounts that are off', function () {
    $off = User::factory()->create(['ai_calling_disabled' => true]);
    $on = User::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.ai-calling.accounts.bulk'), [
            'enabled' => true,
            'scope' => 'matching',
            'only' => 'off',
        ])
        ->assertRedirect();

    expect($off->fresh()->ai_calling_disabled)->toBeFalsy()
        ->and($on->fresh()->ai_calling_disabled)->toBeFalsy();
});

test('ticked accounts are required and only admins can bulk switch', function () {
    $user = User::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('admin.ai-calling.accounts.bulk'), ['enabled' => false, 'scope' => 'selected'])
        ->assertSessionHasErrors('ids');

    $this->actingAs($user)
        ->post(route('admin.ai-calling.accounts.bulk'), ['enabled' => false, 'scope' => 'matching'])
        ->assertForbidden();
});
