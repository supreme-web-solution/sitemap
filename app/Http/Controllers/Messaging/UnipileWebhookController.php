<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessUnipileEvent;
use App\Models\MessagingAccount;
use App\Services\Messaging\UnipileClient;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class UnipileWebhookController extends Controller
{
    /**
     * Receive Unipile events. Only verifies and queues; the work happens in a job so the reply is instant.
     */
    public function __invoke(Request $request): Response
    {
        $signature = (string) ($request->header('Unipile-Signature') ?? $request->header('X-Unipile-Signature') ?? '');

        if (! UnipileClient::validSignature($signature, $request->getContent())) {
            Log::warning('[WhatsApp] webhook rejected: bad or missing signature', ['has_header' => $signature !== '', 'secret_set' => filled(config('services.unipile.webhook_secret'))]);

            abort(401, 'Invalid signature.');
        }

        $payload = $request->json()->all();
        $inner = is_array($payload['payload'] ?? null) ? $payload['payload'] : [];
        $accountId = (string) (Arr::get($payload, 'account_id') ?? Arr::get($inner, 'account_id') ?? '');
        $teamId = $accountId === '' ? null : MessagingAccount::query()->where('unipile_account_id', $accountId)->value('team_id');

        Log::info('[WhatsApp] webhook', ['type' => $payload['type'] ?? $payload['event'] ?? null, 'account_id' => $accountId, 'team_id' => $teamId, 'state' => Arr::get($inner, 'state') ?? Arr::get($payload, 'state')]);

        // A new account is not stored yet: its account.add event carries the `state` we set ("team:ID").
        if ($teamId === null && preg_match('/^team:(\d+)$/', (string) (Arr::get($inner, 'state') ?? Arr::get($payload, 'state') ?? ''), $match)) {
            $teamId = (int) $match[1];
        }

        if ($teamId === null || ($accountId === '' && ! isset($match))) {
            return response('ignored');
        }

        $eventId = (string) (Arr::get($payload, 'id') ?? Arr::get($payload, 'event_id') ?? Arr::get($inner, 'id') ?? '');

        if ($eventId !== '' && ! Cache::add("unipile-event:{$teamId}:{$eventId}", true, now()->addDay())) {
            return response('duplicate');
        }

        ProcessUnipileEvent::dispatch($teamId, $payload);

        return response('ok');
    }
}
