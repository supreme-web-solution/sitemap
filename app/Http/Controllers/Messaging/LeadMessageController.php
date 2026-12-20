<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\LeadActivityType;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\PlanFeature;
use App\Enums\UsageMetric;
use App\Http\Controllers\Controller;
use App\Jobs\SendLeadMessage;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Team;
use App\Services\Billing\UsageMeter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LeadMessageController extends Controller
{
    /**
     * Queue an SMS or WhatsApp message to a lead who agreed to receive them.
     */
    public function store(Request $request, Team $currentTeam, Lead $lead, UsageMeter $usage): RedirectResponse
    {
        $usage->ensureFeature($currentTeam, PlanFeature::Messaging);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ], ['body.required' => __('Write a message.')]);

        $account = $currentTeam->messagingAccount;

        if ($account === null || ! $account->whatsappConnected()) {
            throw ValidationException::withMessages(['body' => __('Connect WhatsApp on the Messaging page first.')]);
        }

        if ($lead->phone_e164 === null) {
            throw ValidationException::withMessages(['body' => __('This lead has no valid phone number.')]);
        }

        if ($lead->messaging_opted_out_at !== null) {
            throw ValidationException::withMessages(['body' => __('This contact opted out of messages.')]);
        }

        if ($lead->messaging_consent_at === null) {
            throw ValidationException::withMessages(['body' => __('Record that this contact agreed to receive messages first.')]);
        }

        $sentToday = Message::query()
            ->where('team_id', $currentTeam->id)
            ->where('direction', Message::OUTBOUND)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($sentToday >= (int) config('prospecting.whatsapp_daily_messages')) {
            throw ValidationException::withMessages(['body' => __('Daily WhatsApp limit reached. Sending too many messages from a personal number can get it banned. Try again tomorrow.')]);
        }

        $channel = MessageChannel::WhatsApp;
        $conversationId = Message::query()->where('lead_id', $lead->id)->where('channel', $channel)->whereNotNull('external_conversation_id')->latest('id')->value('external_conversation_id');

        $usage->consume($currentTeam, UsageMetric::Messages);

        $sendAt = $account->isQuiet() ? $account->nextSendableAt() : null;

        $message = Message::query()->create([
            'team_id' => $currentTeam->id,
            'lead_id' => $lead->id,
            'user_id' => $request->user()->id,
            'channel' => $channel,
            'direction' => Message::OUTBOUND,
            'status' => MessageStatus::Queued,
            'body' => $data['body'],
            'phone' => $lead->phone_e164,
            'external_conversation_id' => $conversationId,
            'send_after' => $sendAt,
        ]);

        SendLeadMessage::dispatch($message)->delay($sendAt);

        $lead->recordActivity(
            LeadActivityType::MessageSent,
            __(':channel message queued: :text', ['channel' => $channel->label(), 'text' => Str::limit($message->body, 100)]),
            ['message_id' => $message->id],
            $request->user()->id,
        );

        Inertia::flash('toast', $sendAt === null
            ? ['type' => 'success', 'message' => __('Message queued.')]
            : ['type' => 'info', 'message' => __('It is quiet hours, so this message is scheduled for :time (:zone). Change quiet hours on the Messaging page to send sooner.', [
                'time' => $sendAt->copy()->setTimezone($account->timezone)->format('g:i A'),
                'zone' => $account->timezone,
            ])]);

        return back();
    }
}
