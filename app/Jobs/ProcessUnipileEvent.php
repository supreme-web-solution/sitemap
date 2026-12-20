<?php

namespace App\Jobs;

use App\Enums\LeadActivityType;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Models\Lead;
use App\Models\Message;
use App\Models\MessagingAccount;
use App\Models\Team;
use App\Services\Messaging\MessagingException;
use App\Services\Messaging\WhatsAppConnector;
use App\Support\PhoneNumber;
use App\Support\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessUnipileEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public int $teamId, public array $payload)
    {
        $this->onQueue(Queues::MESSAGING);
    }

    /**
     * Apply one webhook event: store a reply, or note that the WhatsApp was signed out.
     */
    public function handle(): void
    {
        $event = strtolower((string) ($this->payload['type'] ?? $this->payload['event'] ?? ''));
        $data = is_array($this->payload['payload'] ?? null) ? $this->payload['payload'] : $this->payload;

        Log::info('[WhatsApp] processing event', ['team_id' => $this->teamId, 'type' => $event]);

        match (true) {
            $event === 'account.add' => $this->linkNewAccount($data),
            $event === 'message.new' => $this->storeReply($data),
            in_array($event, ['account.status.disconnected', 'account.status.errored', 'account.remove'], true) => $this->setStatus('disconnected'),
            in_array($event, ['account.status.running', 'account.reconnect'], true) => $this->setStatus('connected'),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function storeReply(array $data): void
    {
        // Messages the owner types on their own phone are not replies.
        if (filter_var($data['is_sender'] ?? $data['is_from_me'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $sender = (string) ($data['sender_id'] ?? Arr::get($data, 'sender.attendee_provider_id') ?? '');
        $text = trim((string) ($data['text'] ?? ''));
        $externalId = (string) ($data['id'] ?? $data['message_id'] ?? '');
        $conversationId = (string) ($data['chat_id'] ?? '');

        $lead = $this->findLead(Str::before($sender, '@'), $conversationId);

        if ($lead === null || $text === '') {
            return;
        }

        if ($externalId !== '' && Message::query()->where('channel', MessageChannel::WhatsApp)->where('external_id', $externalId)->exists()) {
            return;
        }

        Message::query()->create([
            'team_id' => $this->teamId,
            'lead_id' => $lead->id,
            'channel' => MessageChannel::WhatsApp,
            'direction' => Message::INBOUND,
            'status' => MessageStatus::Received,
            'body' => $text,
            'phone' => $lead->phone_e164,
            'external_id' => $externalId !== '' ? $externalId : null,
            'external_conversation_id' => $conversationId !== '' ? $conversationId : null,
            'sent_at' => now(),
        ]);

        $lead->recordActivity(LeadActivityType::MessageReceived, __('WhatsApp reply: :text', ['text' => Str::limit($text, 120)]));

        $word = strtolower(trim($text, " \t\n\r\0\x0B.!"));

        if (in_array($word, ProcessZernioEvent::STOP_WORDS, true)) {
            $lead->forceFill(['messaging_opted_out_at' => now()])->save();
        } elseif (in_array($word, ProcessZernioEvent::START_WORDS, true)) {
            $lead->forceFill(['messaging_opted_out_at' => null, 'messaging_consent_at' => now()])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function linkNewAccount(array $data): void
    {
        $accountId = (string) ($data['account_id'] ?? $this->payload['account_id'] ?? '');
        $team = Team::query()->find($this->teamId);

        if ($accountId === '' || $team === null) {
            return;
        }

        try {
            app(WhatsAppConnector::class)->link($team, $accountId, 'webhook');
        } catch (MessagingException $exception) {
            Log::error('[WhatsApp] linking from webhook failed', ['team_id' => $this->teamId, 'account_id' => $accountId, 'error' => $exception->getMessage()]);
        }
    }

    protected function setStatus(string $status): void
    {
        MessagingAccount::query()->where('team_id', $this->teamId)->update(['whatsapp_status' => $status]);
    }

    protected function findLead(string $digits, string $conversationId): ?Lead
    {
        if ($conversationId !== '') {
            $leadId = Message::query()->where('team_id', $this->teamId)->where('external_conversation_id', $conversationId)->value('lead_id');

            if ($leadId !== null) {
                return Lead::query()->where('team_id', $this->teamId)->find($leadId);
            }
        }

        $e164 = PhoneNumber::e164('+'.ltrim($digits, '+'));

        return $e164 === null
            ? null
            : Lead::query()->where('team_id', $this->teamId)->where('phone_e164', $e164)->orderBy('id')->first();
    }
}
