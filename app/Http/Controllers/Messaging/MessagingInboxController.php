<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\MessageChannel;
use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Team;
use App\Services\Billing\UsageMeter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MessagingInboxController extends Controller
{
    /**
     * Every WhatsApp conversation, newest first, with the open one beside it.
     */
    public function index(Request $request, Team $currentTeam, UsageMeter $usage): Response
    {
        $search = trim((string) $request->query('search', ''));

        $latestIds = Message::query()
            ->where('team_id', $currentTeam->id)
            ->where('channel', MessageChannel::WhatsApp)
            ->when($search !== '', fn ($query) => $query->whereHas('lead', fn ($lead) => $lead
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->selectRaw('max(id) as id')
            ->groupBy('lead_id');

        $conversations = Message::query()
            ->whereIn('id', $latestIds)
            ->with('lead:id,name,phone,phone_e164')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $unread = $this->unreadByLead($currentTeam);

        $selected = null;
        $leadId = (int) $request->query('lead', 0);

        if ($leadId > 0) {
            $lead = Lead::query()->where('team_id', $currentTeam->id)->find($leadId);

            if ($lead !== null) {
                Message::query()
                    ->where('team_id', $currentTeam->id)
                    ->where('lead_id', $lead->id)
                    ->where('direction', Message::INBOUND)
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);

                $unread->forget($lead->id);

                $selected = [
                    'id' => $lead->id,
                    'name' => $lead->name,
                    'phone' => $lead->phone_e164,
                    'consentAt' => $lead->messaging_consent_at?->toISOString(),
                    'optedOutAt' => $lead->messaging_opted_out_at?->toISOString(),
                    'messages' => $lead->messages()
                        ->where('channel', MessageChannel::WhatsApp)
                        ->latest('id')
                        ->limit(100)
                        ->get()
                        ->reverse()
                        ->values()
                        ->map(fn (Message $message) => [
                            'id' => $message->id,
                            'direction' => $message->direction,
                            'status' => $message->status->value,
                            'body' => $message->body,
                            'error' => $message->error,
                            'at' => ($message->sent_at ?? $message->created_at)->toISOString(),
                        ]),
                ];
            }
        }

        $account = $currentTeam->messagingAccount;

        return Inertia::render('messaging/Inbox', [
            'available' => $usage->allows($currentTeam, PlanFeature::Messaging),
            'connected' => $account?->whatsappConnected() ?? false,
            'search' => $search,
            'unreadTotal' => $unread->sum(),
            'conversations' => $conversations->through(fn (Message $message) => [
                'leadId' => $message->lead_id,
                'name' => $message->lead?->name ?? $message->phone,
                'phone' => $message->phone,
                'preview' => Str::limit($message->body, 80),
                'fromThem' => $message->direction === Message::INBOUND,
                'at' => ($message->sent_at ?? $message->created_at)->toISOString(),
                'unread' => (int) ($unread[$message->lead_id] ?? 0),
            ]),
            'selected' => $selected,
        ]);
    }

    /**
     * Unread replies per lead.
     *
     * @return Collection<int, int>
     */
    private function unreadByLead(Team $team): Collection
    {
        return Message::query()
            ->where('team_id', $team->id)
            ->where('channel', MessageChannel::WhatsApp)
            ->where('direction', Message::INBOUND)
            ->whereNull('read_at')
            ->selectRaw('lead_id, count(*) as total')
            ->groupBy('lead_id')
            ->pluck('total', 'lead_id');
    }
}
