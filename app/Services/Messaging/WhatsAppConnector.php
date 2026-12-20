<?php

namespace App\Services\Messaging;

use App\Models\MessagingAccount;
use App\Models\Team;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WhatsAppConnector
{
    public function __construct(private readonly UnipileClient $unipile) {}

    /**
     * Save a freshly linked WhatsApp on the team.
     *
     * @throws MessagingException
     */
    public function link(Team $team, string $accountId, string $via): MessagingAccount
    {
        $taken = MessagingAccount::query()->where('unipile_account_id', $accountId)->where('team_id', '!=', $team->id)->exists();

        if ($taken) {
            Log::warning('[WhatsApp] account already belongs to another team', ['team_id' => $team->id, 'account_id' => $accountId, 'via' => $via]);

            throw new MessagingException(__('This WhatsApp number is connected to another team.'));
        }

        $details = $this->unipile->account($accountId);

        Log::info('[WhatsApp] linking account', ['team_id' => $team->id, 'account_id' => $accountId, 'via' => $via, 'details_keys' => array_keys($details)]);

        $kind = strtolower((string) ($details['provider'] ?? $details['type'] ?? ''));

        if ($kind !== '' && $kind !== 'whatsapp') {
            throw new MessagingException(__('That account is not a WhatsApp account.'));
        }

        $existing = $team->messagingAccount;

        if ($existing?->unipile_account_id !== null && $existing->unipile_account_id !== $accountId) {
            $this->unipile->deleteAccount($existing->unipile_account_id);
        }

        $number = collect([$details['phone_number'] ?? null, $details['identifier'] ?? null, $details['name'] ?? null])
            ->first(fn ($value) => is_string($value) && $value !== '');

        return $team->messagingAccount()->updateOrCreate([], [
            'unipile_account_id' => $accountId,
            'whatsapp_number' => $number === null ? null : Str::before($number, '@'),
            'whatsapp_status' => 'connected',
            'timezone' => $existing?->timezone ?? config('app.timezone'),
            'webhook_key' => $existing?->webhook_key ?? Str::random(32),
            'webhook_secret' => $existing?->webhook_secret ?? Str::random(40),
        ]);
    }
}
