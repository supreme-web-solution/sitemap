<?php

use App\Enums\MessageStatus;
use App\Jobs\ProcessUnipileEvent;
use App\Jobs\ProcessZernioEvent;
use App\Jobs\SendLeadMessage;
use App\Models\Lead;
use App\Models\Message;
use App\Models\MessagingAccount;
use App\Models\Plan;
use App\Models\User;
use App\Services\Messaging\MessagingException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function messagingSetup(array $accountAttributes = [], array $leadAttributes = []): array
{
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $account = new MessagingAccount;
    $account->forceFill([
        'team_id' => $team->id,
        'api_key' => 'zk_test',
        'webhook_secret' => 'whsec_test',
        'webhook_key' => 'hook-key-'.$team->id,
        'sms_from' => '+15550001111',
        'whatsapp_account_id' => 'wa_1',
        'unipile_account_id' => 'uni_1',
        'whatsapp_number' => '15550001111',
        'whatsapp_status' => 'connected',
        'timezone' => 'America/New_York',
        'quiet_start_hour' => 21,
        'quiet_end_hour' => 8,
        ...$accountAttributes,
    ])->save();

    $lead = Lead::factory()->for($team)->create([
        'phone' => '(555) 123-4567',
        'messaging_consent_at' => now(),
        ...$leadAttributes,
    ]);

    return [$user, $team, $lead, $account];
}

function sendArgs($team, $lead): array
{
    return ['current_team' => $team->slug, 'lead' => $lead];
}

function signedWebhook($test, MessagingAccount $account, array $payload, ?string $eventId = null)
{
    $body = json_encode($payload);

    return $test->call('POST', route('webhooks.zernio', $account->webhook_key), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_ZERNIO_SIGNATURE' => hash_hmac('sha256', $body, $account->webhook_secret),
        ...($eventId ? ['HTTP_X_ZERNIO_EVENT_ID' => $eventId] : []),
    ], $body);
}

test('lead phone numbers are normalised to e164 when saved', function () {
    $lead = Lead::factory()->create(['phone' => '(555) 123-4567']);

    expect($lead->phone_e164)->toBe('+15551234567');

    $lead->update(['phone' => '+44 20 7946 0958']);
    expect($lead->refresh()->phone_e164)->toBe('+442079460958');

    $lead->update(['phone' => null]);
    expect($lead->refresh()->phone_e164)->toBeNull();
});

function unipileSignedWebhook($test, array $payload, ?string $secret = 'unipile-secret')
{
    config(['services.unipile.webhook_secret' => 'unipile-secret']);
    $body = json_encode($payload);

    return $test->call('POST', route('webhooks.unipile'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_UNIPILE_SIGNATURE' => hash_hmac('sha256', $body, (string) $secret),
    ], $body);
}

test('connecting whatsapp sends the user to the QR code page', function () {
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response(['link' => 'https://hosted.unipile.test/qr'])]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('messaging.whatsapp.connect', $user->currentTeam->slug))
        ->assertRedirect('https://hosted.unipile.test/qr');

    Http::assertSent(fn ($request) => $request['providers'] === 'whatsapp'
        && str_contains($request['redirect_uri'], '/messaging/whatsapp/callback'));
});

test('connect shows an error when the messaging service is not configured', function () {
    config(['services.unipile.api_key' => null]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('messaging.whatsapp.connect', $user->currentTeam->slug))->assertRedirect();

    expect($user->currentTeam->refresh()->messagingAccount)->toBeNull();
});

test('coming back from the QR page stores the linked whatsapp', function () {
    config(['services.unipile.api_key' => 'key']);
    Http::fake([
        'api.unipile.com/*/auth/link' => Http::response(['link' => 'https://hosted.unipile.test/qr']),
        'api.unipile.com/*/accounts/uni_9' => Http::response(['id' => 'uni_9', 'name' => '15559998888@s.whatsapp.net']),
    ]);
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)->post(route('messaging.whatsapp.connect', $team->slug));
    $this->actingAs($user)->get(route('messaging.whatsapp.callback', $team->slug).'?account_id=uni_9')
        ->assertRedirect(route('messaging.index', $team->slug));

    $account = $team->refresh()->messagingAccount;

    expect($account->unipile_account_id)->toBe('uni_9')
        ->and($account->whatsapp_number)->toBe('15559998888')
        ->and($account->whatsappConnected())->toBeTrue();
});

test('the return from the QR page is ignored when nobody started a connection', function () {
    config(['services.unipile.api_key' => 'key']);
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('messaging.whatsapp.callback', $user->currentTeam->slug).'?account_id=uni_9')->assertRedirect();

    expect($user->currentTeam->refresh()->messagingAccount)->toBeNull();
});

test('a whatsapp linked to another team cannot be taken over', function () {
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response(['link' => 'https://hosted.unipile.test/qr'])]);
    messagingSetup();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('messaging.whatsapp.connect', $user->currentTeam->slug));
    $this->actingAs($user)->get(route('messaging.whatsapp.callback', $user->currentTeam->slug).'?account_id=uni_1');

    expect($user->currentTeam->refresh()->messagingAccount)->toBeNull();
});

test('disconnecting removes the linked whatsapp', function () {
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response([])]);
    [$user, $team] = messagingSetup();

    $this->actingAs($user)->delete(route('messaging.destroy', $team->slug))->assertRedirect();

    expect($team->refresh()->messagingAccount)->toBeNull();
    Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), '/accounts/uni_1'));
});

test('a whatsapp message is queued and sent through the linked number', function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response(['message_id' => 'msg_1', 'chat_id' => 'chat_1'])]);
    [$user, $team, $lead] = messagingSetup();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), [
        'body' => 'Hi, your new website is ready.',
    ])->assertRedirect();

    $message = Message::first();

    expect($message->status)->toBe(MessageStatus::Sent)
        ->and($message->external_id)->toBe('msg_1')
        ->and($message->external_conversation_id)->toBe('chat_1')
        ->and($message->phone)->toBe('+15551234567');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/uni_1/chats/send')
        && $request['users_ids'] === '15551234567@s.whatsapp.net');

    Carbon::setTestNow();
});

test('later messages continue the existing chat', function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response(['message_id' => 'msg_2'])]);
    [$user, $team, $lead] = messagingSetup();
    Message::create([
        'team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'in',
        'status' => 'received', 'body' => 'Hello', 'phone' => '+15551234567', 'external_conversation_id' => 'chat_1',
    ]);

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Thanks for replying']);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/uni_1/chats/chat_1/messages/send'));

    Carbon::setTestNow();
});

test('messages are dispatched to the messaging queue', function () {
    Queue::fake();
    [$user, $team, $lead] = messagingSetup();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Hello'])->assertRedirect();

    Queue::assertPushedOn('messaging', SendLeadMessage::class);
});

test('messages written during quiet hours wait until they end', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 23:30:00', 'America/New_York'));
    [$user, $team, $lead] = messagingSetup();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Late hello'])->assertRedirect();

    $message = Message::first();

    expect($message->status)->toBe(MessageStatus::Queued)
        ->and($message->send_after->setTimezone('America/New_York')->format('Y-m-d H:i'))->toBe('2026-06-11 08:00');

    Carbon::setTestNow();
});

test('nobody can be messaged without consent or after opting out', function () {
    Queue::fake();
    [$user, $team, $lead] = messagingSetup(leadAttributes: ['messaging_consent_at' => null]);

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Hi'])
        ->assertSessionHasErrors('body');

    $lead->forceFill(['messaging_consent_at' => now(), 'messaging_opted_out_at' => now()])->save();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Hi'])
        ->assertSessionHasErrors('body');

    expect(Message::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('sending needs a connected whatsapp', function () {
    Queue::fake();
    [$user, $team, $lead] = messagingSetup(['whatsapp_status' => 'disconnected']);

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Hi'])
        ->assertSessionHasErrors('body');

    expect(Message::count())->toBe(0);
});

test('a team cannot go past the daily whatsapp limit', function () {
    Queue::fake();
    config(['prospecting.whatsapp_daily_messages' => 1]);
    [$user, $team, $lead] = messagingSetup();

    $url = route('leads.messages.store', sendArgs($team, $lead));
    $this->actingAs($user)->post($url, ['body' => 'One']);
    $this->actingAs($user)->post($url, ['body' => 'Two'])->assertSessionHasErrors('body');

    expect(Message::count())->toBe(1);
});

test('a server error keeps the message queued so the job can retry', function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response(['detail' => 'down'], 503)]);
    [$user, $team, $lead] = messagingSetup();

    $message = Message::create([
        'team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'out',
        'status' => 'queued', 'body' => 'Hi', 'phone' => '+15551234567',
    ]);

    expect(fn () => (new SendLeadMessage($message))->handle())->toThrow(MessagingException::class)
        ->and($message->refresh()->status)->toBe(MessageStatus::Queued);

    Carbon::setTestNow();
});

test('the monthly message allowance is enforced', function () {
    Queue::fake();
    [$user, $team, $lead] = messagingSetup();
    $team->forceFill(['plan_id' => Plan::factory()->withAllFeatures()->limited(['messages' => 1])->create()->id])->save();

    $url = route('leads.messages.store', sendArgs($team, $lead));
    $this->actingAs($user)->post($url, ['body' => 'One']);
    $this->actingAs($user)->post($url, ['body' => 'Two']);

    expect(Message::count())->toBe(1);
});

test('messaging is blocked when the plan leaves it out', function () {
    Queue::fake();
    [$user, $team, $lead] = messagingSetup();
    $team->forceFill(['plan_id' => Plan::factory()->create(['features' => []])->id])->save();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Hi']);

    expect(Message::count())->toBe(0);
});

test('unipile webhooks need a valid signature', function () {
    Queue::fake();
    messagingSetup();

    unipileSignedWebhook($this, ['type' => 'message.new'], 'wrong-secret')->assertUnauthorized();

    Queue::assertNothingPushed();
});

test('a whatsapp reply is stored, and STOP opts the contact out', function () {
    [, , $lead] = messagingSetup();

    $reply = fn (string $text, string $id) => unipileSignedWebhook($this, [
        'type' => 'message.new', 'id' => 'evt-'.$id, 'account_id' => 'uni_1',
        'payload' => ['id' => $id, 'chat_id' => 'chat_1', 'text' => $text, 'sender_id' => '15551234567@s.whatsapp.net', 'is_sender' => false],
    ])->assertOk();

    $reply('Sounds good', 'in_1');
    $reply('STOP', 'in_2');

    expect(Message::where('direction', 'in')->count())->toBe(2)
        ->and($lead->refresh()->messaging_opted_out_at)->not->toBeNull();

    $reply('START', 'in_3');

    expect($lead->refresh()->messaging_opted_out_at)->toBeNull();
});

test('messages typed on the owners own phone are not stored as replies', function () {
    messagingSetup();

    unipileSignedWebhook($this, [
        'type' => 'message.new', 'account_id' => 'uni_1',
        'payload' => ['id' => 'out_1', 'chat_id' => 'chat_1', 'text' => 'sent by me', 'sender_id' => '15550001111@s.whatsapp.net', 'is_sender' => true],
    ])->assertOk();

    expect(Message::count())->toBe(0);
});

test('being signed out of whatsapp marks the connection as lost', function () {
    [, $team, , $account] = messagingSetup();

    unipileSignedWebhook($this, ['type' => 'account.status.disconnected', 'account_id' => 'uni_1', 'payload' => ['account_id' => 'uni_1']])->assertOk();

    expect($account->refresh()->whatsappConnected())->toBeFalse();
});

test('zernio webhooks need a valid signature', function () {
    Queue::fake();
    [, , , $account] = messagingSetup();

    $this->postJson(route('webhooks.zernio', $account->webhook_key), ['event' => 'message.received'], ['X-Zernio-Signature' => 'wrong'])
        ->assertStatus(400);

    Queue::assertNothingPushed();
});

test('a reply is stored, and STOP opts the contact out', function () {
    [, , $lead, $account] = messagingSetup();

    signedWebhook($this, $account, ['event' => 'message.received', 'data' => ['from' => '+15551234567', 'text' => 'Sounds good', 'id' => 'in_1', 'platform' => 'sms']])->assertOk();
    signedWebhook($this, $account, ['event' => 'message.received', 'data' => ['from' => '+15551234567', 'text' => 'STOP', 'id' => 'in_2', 'platform' => 'sms']])->assertOk();

    expect(Message::where('direction', 'in')->count())->toBe(2)
        ->and($lead->refresh()->messaging_opted_out_at)->not->toBeNull();

    signedWebhook($this, $account, ['event' => 'message.received', 'data' => ['from' => '+15551234567', 'text' => 'START', 'id' => 'in_3', 'platform' => 'sms']]);

    expect($lead->refresh()->messaging_opted_out_at)->toBeNull();
});

test('delivery updates change the message status and duplicates are ignored', function () {
    Queue::fake();
    [, $team, $lead, $account] = messagingSetup();
    $message = Message::create([
        'team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'sms', 'direction' => 'out',
        'status' => 'sent', 'body' => 'Hi', 'phone' => '+15551234567', 'external_id' => 'msg_9',
    ]);

    $payload = ['event' => 'message.delivered', 'data' => ['messageId' => 'msg_9']];

    signedWebhook($this, $account, $payload, 'evt-1')->assertOk();
    signedWebhook($this, $account, $payload, 'evt-1')->assertSee('duplicate');

    Queue::assertPushed(ProcessZernioEvent::class, 1);

    (new ProcessZernioEvent($team->id, $payload))->handle();
    expect($message->refresh()->status)->toBe(MessageStatus::Delivered);
});

test('members cannot change messaging settings', function () {
    [$owner, $team] = messagingSetup();
    $member = User::factory()->create();
    $team->members()->attach($member, ['role' => 'member']);

    $this->actingAs($member)->put(route('messaging.store', $team->slug), [
        'timezone' => 'America/Chicago', 'quiet_start_hour' => 20, 'quiet_end_hour' => 9,
    ])->assertForbidden();
});

test('the account.add webhook links a new whatsapp even when the return link carries no account id', function () {
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*/accounts/uni_7' => Http::response(['id' => 'uni_7', 'name' => '15557776666@s.whatsapp.net'])]);
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)->get(route('messaging.whatsapp.callback', $team->slug))->assertRedirect(route('messaging.index', $team->slug));
    expect($team->refresh()->messagingAccount)->toBeNull();

    unipileSignedWebhook($this, [
        'type' => 'account.add', 'id' => 'evt-add',
        'payload' => ['account_id' => 'uni_7', 'state' => 'team:'.$team->id],
    ])->assertOk();

    expect($team->refresh()->messagingAccount->whatsappConnected())->toBeTrue()
        ->and($team->messagingAccount->whatsapp_number)->toBe('15557776666');
});

test('a whatsapp that already exists in unipile is reused instead of failing', function () {
    config(['services.unipile.api_key' => 'key']);
    Http::fake([
        'api.unipile.com/*/auth/link' => Http::response(['link' => 'https://hosted.unipile.test/qr']),
        'api.unipile.com/*/accounts/acc_old' => Http::response(['id' => 'acc_old', 'provider' => 'whatsapp', 'name' => '15551112222@s.whatsapp.net']),
    ]);
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)->post(route('messaging.whatsapp.connect', $team->slug));
    $this->actingAs($user)->get(route('messaging.whatsapp.callback', $team->slug).'?error_type=api/already_exists&error_detail=acc_old')->assertRedirect();

    expect($team->refresh()->messagingAccount->unipile_account_id)->toBe('acc_old');
});

test('an already-exists return is refused when nobody started a connection', function () {
    config(['services.unipile.api_key' => 'key']);
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('messaging.whatsapp.callback', $user->currentTeam->slug).'?error_type=api/already_exists&error_detail=acc_old')->assertRedirect();

    expect($user->currentTeam->refresh()->messagingAccount)->toBeNull();
});

test('the whatsapp inbox lists conversations with unread counts and marks them read when opened', function () {
    [$user, $team, $lead] = messagingSetup();
    Message::create(['team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'out', 'status' => 'sent', 'body' => 'Hello', 'phone' => '+15551234567']);
    Message::create(['team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'in', 'status' => 'received', 'body' => 'Yes please', 'phone' => '+15551234567']);
    $other = Lead::factory()->create(['phone' => '(555) 000-9999']);
    Message::create(['team_id' => $other->team_id, 'lead_id' => $other->id, 'channel' => 'whatsapp', 'direction' => 'in', 'status' => 'received', 'body' => 'Not yours', 'phone' => '+15550009999']);

    $this->actingAs($user)->get(route('messaging.inbox', $team->slug))
        ->assertInertia(fn ($page) => $page->component('messaging/Inbox')
            ->has('conversations.data', 1)
            ->where('conversations.data.0.unread', 1)
            ->where('unreadTotal', 1)
            ->where('selected', null));

    $this->actingAs($user)->get(route('messaging.inbox', [$team->slug, 'lead' => $lead->id]))
        ->assertInertia(fn ($page) => $page->has('selected.messages', 2)->where('unreadTotal', 0));

    expect(Message::where('lead_id', $lead->id)->whereNull('read_at')->where('direction', 'in')->count())->toBe(0);
});

test('the whatsapp inbox search narrows the list', function () {
    [$user, $team, $lead] = messagingSetup();
    Message::create(['team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'in', 'status' => 'received', 'body' => 'Hi', 'phone' => '+15551234567']);

    $this->actingAs($user)->get(route('messaging.inbox', [$team->slug, 'search' => 'zzzz-nobody']))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 0));
});

test('unsigned unipile webhooks are accepted on either url when no secret is configured', function () {
    config(['services.unipile.webhook_secret' => null]);
    Queue::fake();
    messagingSetup();
    $payload = ['type' => 'message.new', 'account_id' => 'uni_1', 'payload' => ['id' => 'm1', 'chat_id' => 'c1', 'text' => 'hi', 'sender_id' => '15551234567@s.whatsapp.net']];

    $this->postJson(route('webhooks.unipile'), $payload)->assertOk();
    $this->postJson('/unipile/callback', [...$payload, 'id' => 'evt-2'])->assertOk();

    Queue::assertPushed(ProcessUnipileEvent::class, 2);
});

test('a new chat saves the number as a lead with consent and opens its thread', function () {
    [$user, $team] = messagingSetup();

    $response = $this->actingAs($user)->post(route('messaging.inbox.start', $team->slug), ['phone' => '+234 903 680 2727', 'name' => 'Ada', 'agreed' => true]);

    $lead = Lead::where('team_id', $team->id)->where('phone_e164', '+2349036802727')->sole();

    $response->assertRedirect(route('messaging.inbox', [$team->slug, 'lead' => $lead->id]));
    expect($lead->name)->toBe('Ada')->and($lead->messaging_consent_at)->not->toBeNull();

    $this->actingAs($user)->post(route('messaging.inbox.start', $team->slug), ['phone' => '2349036802727', 'agreed' => true]);

    expect(Lead::where('team_id', $team->id)->where('phone_e164', '+2349036802727')->count())->toBe(1);
});

test('a new chat needs the consent box and a full number', function () {
    [$user, $team] = messagingSetup();

    $this->actingAs($user)->post(route('messaging.inbox.start', $team->slug), ['phone' => '+2349036802727'])->assertSessionHasErrors('agreed');
    $this->actingAs($user)->post(route('messaging.inbox.start', $team->slug), ['phone' => '12', 'agreed' => true])->assertSessionHasErrors('phone');
});

test('a new chat does not clear an opt-out', function () {
    [$user, $team, $lead] = messagingSetup(leadAttributes: ['phone' => '+2349036802727', 'messaging_consent_at' => null, 'messaging_opted_out_at' => now()]);

    $this->actingAs($user)->post(route('messaging.inbox.start', $team->slug), ['phone' => '+2349036802727', 'agreed' => true]);

    expect($lead->refresh()->messaging_opted_out_at)->not->toBeNull()->and($lead->messaging_consent_at)->toBeNull();
});

test('a whatsapp send that times out is not retried because it may already have been delivered', function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => fn () => throw new ConnectionException('timed out')]);
    [, $team, $lead] = messagingSetup();
    $message = Message::create([
        'team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'out',
        'status' => 'queued', 'body' => 'Hi', 'phone' => '+15551234567',
    ]);

    (new SendLeadMessage($message))->handle();

    expect($message->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($message->error)->toContain('Check WhatsApp');

    Carbon::setTestNow();
});

test('a conversation can be deleted without removing the lead', function () {
    [$user, $team, $lead] = messagingSetup();
    Message::create(['team_id' => $team->id, 'lead_id' => $lead->id, 'channel' => 'whatsapp', 'direction' => 'out', 'status' => 'sent', 'body' => 'Hello', 'phone' => '+15551234567']);

    $this->actingAs($user)->delete(route('messaging.inbox.destroy', [$team->slug, $lead->id]))->assertRedirect();

    expect(Message::count())->toBe(0)->and($lead->fresh())->not->toBeNull();
});

test('another teams conversation cannot be deleted', function () {
    [$user, $team] = messagingSetup();
    $other = Lead::factory()->create();
    Message::create(['team_id' => $other->team_id, 'lead_id' => $other->id, 'channel' => 'whatsapp', 'direction' => 'in', 'status' => 'received', 'body' => 'Hi', 'phone' => '+15550009999']);

    $this->actingAs($user)->delete(route('messaging.inbox.destroy', [$team->slug, $other->id]))->assertNotFound();

    expect(Message::count())->toBe(1);
});

test('a send whose answer holds nested or unexpected values is still marked sent exactly once', function () {
    Carbon::setTestNow('2026-06-10 15:00:00');
    config(['services.unipile.api_key' => 'key']);
    Http::fake(['api.unipile.com/*' => Http::response(['object' => 'Chat', 'id' => 'chat_9', 'chat_id' => ['x' => 1], 'message_id' => ['y' => 2], 'message' => ['id' => 'msg_9']])]);
    [$user, $team, $lead] = messagingSetup();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Hello']);

    $message = Message::first();

    expect($message->status)->toBe(MessageStatus::Sent)
        ->and($message->external_id)->toBe('msg_9')
        ->and($message->external_conversation_id)->toBe('chat_9');
    Http::assertSentCount(1);

    Carbon::setTestNow();
});

test('saving new quiet hours releases messages that were being held', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 22:00:00', 'UTC'));
    [$user, $team, $lead, $account] = messagingSetup(['timezone' => 'UTC']);

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Late']);

    $message = Message::first();
    expect($message->send_after)->not->toBeNull();

    $this->actingAs($user)->put(route('messaging.store', $team->slug), ['timezone' => 'Africa/Lagos', 'quiet_start_hour' => 0, 'quiet_end_hour' => 0])->assertRedirect();

    expect($message->refresh()->send_after)->toBeNull();
    Queue::assertPushed(SendLeadMessage::class, 2);

    Carbon::setTestNow();
});

test('the lead panel and the toast tell the user when a message is held', function () {
    Queue::fake();
    Carbon::setTestNow(Carbon::parse('2026-06-10 23:30:00', 'America/New_York'));
    [$user, $team, $lead] = messagingSetup();

    $this->actingAs($user)->post(route('leads.messages.store', sendArgs($team, $lead)), ['body' => 'Late'])
        ->assertSessionHas('inertia.flash_data.toast.message', fn ($message) => str_contains($message, '8:00 AM'));

    $this->actingAs($user)->get(route('messaging.inbox', [$team->slug, 'lead' => $lead->id]))
        ->assertInertia(fn ($page) => $page->whereNot('selected.messages.0.sendAfter', null));

    Carbon::setTestNow();
});
