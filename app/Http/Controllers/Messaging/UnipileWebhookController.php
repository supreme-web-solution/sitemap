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

class UnipileWebhookController extends Controller
{
    /**
     * Receive Unipile events. Only verifies and queues; the work happens in a job so the reply is instant.
     */
    public function __invoke(Request $request): Response
    {
        $signature = (string) ($request->header('Unipile-Signature') ?? $request->header('X-Unipile-Signature') ?? '');

        abort_unless(UnipileClient::validSignature($signature, $request->getContent()), 401, 'Invalid signature.');

        $payload = $request->json()->all();
        $inner = is_array($payload['payload'] ?? null) ? $payload['payload'] : [];
        $accountId = (string) (Arr::get($payload, 'account_id') ?? Arr::get($inner, 'account_id') ?? '');
        $teamId = $accountId === '' ? null : MessagingAccount::query()->where('unipile_account_id', $accountId)->value('team_id');

        if ($teamId === null) {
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
