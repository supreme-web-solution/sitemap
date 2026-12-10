<?php

use App\Enums\TeamRole;
use App\Jobs\PlaceVoiceCallJob;
use App\Models\Lead;
use App\Models\User;
use App\Models\VoiceCampaign;
use App\Models\VoiceCampaignContact;
use App\Models\VoiceContact;
use App\Models\VoiceUsageLedger;
use App\Services\Voice\VoiceCallScheduler;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create(['email' => 'boss@example.test']);
    config(['admin.emails' => ['boss@example.test'], 'ai_calling.enabled' => true]);
});

function aiCallingUrl(User $user, string $path = ''): string
{
    return '/'.$user->currentTeam->slug.'/ai-calling'.$path;
}

test('every calling page opens and the menu shows AI Calling', function (string $path, string $component) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(aiCallingUrl($user, $path))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component)->where('aiCalling', true));
})->with([
    ['', 'ai-calling/Index'],
    ['/agents', 'ai-calling/Agents'],
    ['/campaigns', 'ai-calling/Campaigns'],
    ['/history', 'ai-calling/History'],
    ['/credits', 'ai-calling/Credits'],
    ['/activity', 'ai-calling/Activity'],
]);

test('an admin can switch calling off for everyone', function () {
    $user = User::factory()->create();

    $this->actingAs($this->admin)->put(route('admin.ai-calling.settings.update'), ['enabled' => false])->assertRedirect();

    $this->actingAs($user)->get(aiCallingUrl($user))->assertNotFound();
    $this->actingAs($user)->get(route('leads.index', ['current_team' => $user->currentTeam->slug]))
        ->assertInertia(fn (Assert $page) => $page->where('aiCalling', false));
});

test('an admin can switch calling off for one account, including the workspaces it owns', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $member = User::factory()->create();
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($team);
    $other = User::factory()->create();

    $this->actingAs($this->admin)->put(route('admin.ai-calling.accounts.update', $owner), ['enabled' => false])->assertRedirect();

    $this->actingAs($owner->fresh())->get(aiCallingUrl($owner))->assertNotFound();
    $this->actingAs($member->fresh())->get('/'.$team->slug.'/ai-calling')->assertNotFound();
    $this->actingAs($owner->fresh())->get(route('leads.index', ['current_team' => $team->slug]))
        ->assertInertia(fn (Assert $page) => $page->where('aiCalling', false));
    $this->actingAs($other)->get(aiCallingUrl($other))->assertOk();

    $this->actingAs($this->admin)->put(route('admin.ai-calling.accounts.update', $owner), ['enabled' => true]);

    $this->actingAs($owner->fresh())->get(aiCallingUrl($owner))->assertOk();
});

test('no call is placed for an account that was switched off while a campaign was running', function () {
    Queue::fake();
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $campaign = VoiceCampaign::factory()->create(['team_id' => $team->id]);
    $contact = VoiceContact::query()->create([
        'team_id' => $team->id,
        'lead_id' => Lead::factory()->create(['team_id' => $team->id])->id,
        'phone_e164' => '+15125550100',
    ]);
    VoiceCampaignContact::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $contact->id]);
    VoiceUsageLedger::query()->create(['team_id' => $team->id, 'type' => 'admin_grant', 'credits' => 100]);
    $owner->forceFill(['ai_calling_disabled' => true])->save();

    app(VoiceCallScheduler::class)->dispatchDue();

    Queue::assertNotPushed(PlaceVoiceCallJob::class);

    $owner->forceFill(['ai_calling_disabled' => false])->save();
    app(VoiceCallScheduler::class)->dispatchDue();

    Queue::assertPushed(PlaceVoiceCallJob::class, 1);
});

test('the admin pages are for platform admins only', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.ai-calling.settings'))->assertForbidden();
    $this->actingAs($user)->put(route('admin.ai-calling.accounts.update', $this->admin), ['enabled' => false])->assertForbidden();
    $this->actingAs($user)->post(route('admin.ai-calling.credits.store'), ['team_id' => $user->currentTeam->id, 'credits' => 500])->assertForbidden();

    expect($this->admin->fresh()->ai_calling_disabled)->toBeFalsy();
});

test('an admin sees accounts and can set a workspace plan and add credits', function () {
    $user = User::factory()->create(['name' => 'Plan Person']);
    $team = $user->currentTeam;

    $this->actingAs($this->admin)->get(route('admin.ai-calling.settings', ['q' => 'Plan Person']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AiCallingSettings')
            ->where('accounts.data.0.email', $user->email)
            ->where('accounts.data.0.enabled', true)
            ->where('accounts.data.0.workspaces.0.id', $team->id));

    $this->actingAs($this->admin)->put(route('admin.ai-calling.workspaces.update', $team->id), [
        'unlimited' => 'on', 'max_numbers' => 7,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.ai-calling.credits.store'), [
        'team_id' => $team->id, 'credits' => 250,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('admin.ai-calling.credits'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/AiCallingCredits')->where('recent.0.credits', 250));
    $this->actingAs($user)->get(aiCallingUrl($user, '/credits'))
        ->assertInertia(fn (Assert $page) => $page->where('usage.balance', 250)->where('usage.unlimited', true));
});

test('a typed search finds an account that is on, even while the switched-off filter is set', function () {
    $on = User::factory()->create(['name' => 'Still On Person', 'email' => 'still.on@example.test', 'ai_calling_disabled' => false]);
    User::factory()->create(['name' => 'Off Person', 'email' => 'off.person@example.test', 'ai_calling_disabled' => true]);

    $this->actingAs($this->admin)->get(route('admin.ai-calling.settings', ['q' => 'still.on@example.test', 'only' => 'off']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accounts.total', 1)
            ->where('accounts.data.0.email', $on->email)
            ->where('accounts.data.0.enabled', true));
});

test('the switched-off filter still lists only switched-off accounts when nothing is searched', function () {
    User::factory()->create(['email' => 'on.only@example.test', 'ai_calling_disabled' => false]);
    $off = User::factory()->create(['email' => 'off.only@example.test', 'ai_calling_disabled' => true]);

    $this->actingAs($this->admin)->get(route('admin.ai-calling.settings', ['only' => 'off']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('accounts.total', 1)
            ->where('accounts.data.0.email', $off->email));
});
