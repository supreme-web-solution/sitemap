<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\MessageStatus;
use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Jobs\SendLeadMessage;
use App\Models\Message;
use App\Models\MessagingAccount;
use App\Models\Team;
use App\Services\Billing\UsageMeter;
use App\Services\Messaging\MessagingException;
use App\Services\Messaging\UnipileClient;
use App\Services\Messaging\WhatsAppConnector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MessagingAccountController extends Controller
{
    /**
     * Show the team's WhatsApp connection.
     */
    public function index(Request $request, Team $currentTeam, UsageMeter $usage): Response
    {
        $account = $currentTeam->messagingAccount;

        return Inertia::render('messaging/Index', [
            'canManage' => $request->user()->can('update', $currentTeam),
            'available' => $usage->allows($currentTeam, PlanFeature::Messaging),
            'serviceReady' => UnipileClient::configured(),
            'connected' => $account?->whatsappConnected() ?? false,
            'needsReconnect' => filled($account?->unipile_account_id) && ! $account->whatsappConnected(),
            'defaultTimezone' => config('app.timezone'),
            'account' => $account === null ? null : [
                'number' => $account->whatsapp_number,
                'timezone' => $account->timezone,
                'quietStartHour' => $account->quiet_start_hour,
                'quietEndHour' => $account->quiet_end_hour,
            ],
        ]);
    }

    /**
     * Send the user to the QR code page where they link their own WhatsApp.
     */
    public function connect(Request $request, Team $currentTeam, UsageMeter $usage, UnipileClient $unipile): \Symfony\Component\HttpFoundation\Response
    {
        Gate::authorize('update', $currentTeam);
        $usage->ensureFeature($currentTeam, PlanFeature::Messaging);

        $state = Str::random(40);

        try {
            $link = $unipile->whatsappConnectLink(route('messaging.whatsapp.callback', $currentTeam->slug), 'team:'.$currentTeam->id);
        } catch (MessagingException $exception) {
            Log::error('[WhatsApp] could not create the QR link', ['team_id' => $currentTeam->id, 'error' => $exception->getMessage()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        Log::info('[WhatsApp] QR link created', ['team_id' => $currentTeam->id]);
        Cache::put($this->pendingKey($currentTeam), $state, now()->addHours(2));

        return Inertia::location($link['url']);
    }

    /**
     * The user comes back here after scanning the QR code.
     */
    public function callback(Request $request, Team $currentTeam, WhatsAppConnector $connector): RedirectResponse
    {
        Gate::authorize('update', $currentTeam);

        Log::info('[WhatsApp] returned from QR page', ['team_id' => $currentTeam->id, 'query' => $request->query()]);

        $accountId = trim((string) ($request->query('account_id') ?? $request->query('accountId') ?? $request->query('id') ?? ''));
        $started = Cache::pull($this->pendingKey($currentTeam)) !== null;

        // This WhatsApp is already linked in Unipile (for example from another app on the same key):
        // Unipile hands back the existing account id, so use it instead of failing.
        if ($started && $request->query('error_type') === 'api/already_exists' && str_starts_with((string) $request->query('error_detail'), 'acc_')) {
            $accountId = (string) $request->query('error_detail');
            Log::info('[WhatsApp] reusing the account that already exists in Unipile', ['team_id' => $currentTeam->id, 'account_id' => $accountId]);
        }

        if ($accountId === '' && ($request->query('error_type') !== null || $request->query('error') !== null)) {
            Log::warning('[WhatsApp] QR sign-in failed', ['team_id' => $currentTeam->id, 'query' => $request->query()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('WhatsApp was not connected. Please try again.')]);

            return to_route('messaging.index', $currentTeam->slug);
        }

        if ($accountId === '') {
            // Unipile also tells us through its webhook, which may already have saved the account.
            Log::warning('[WhatsApp] no account id on the return link; relying on the webhook', ['team_id' => $currentTeam->id]);

            if ($currentTeam->messagingAccount?->whatsappConnected()) {
                Inertia::flash('toast', ['type' => 'success', 'message' => __('WhatsApp connected.')]);
            } else {
                Inertia::flash('toast', ['type' => 'info', 'message' => __('Finishing the connection. Refresh this page in a moment.')]);
            }

            return to_route('messaging.index', $currentTeam->slug);
        }

        try {
            $connector->link($currentTeam, $accountId, 'redirect');
        } catch (MessagingException $exception) {
            Log::error('[WhatsApp] linking failed', ['team_id' => $currentTeam->id, 'account_id' => $accountId, 'error' => $exception->getMessage()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('messaging.index', $currentTeam->slug);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('WhatsApp connected.')]);

        return to_route('messaging.index', $currentTeam->slug);
    }

    /**
     * Save the hours when messages are held back.
     */
    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        Gate::authorize('update', $currentTeam);

        $data = $request->validate([
            'timezone' => ['required', 'timezone:all'],
            'quiet_start_hour' => ['required', 'integer', 'between:0,23'],
            'quiet_end_hour' => ['required', 'integer', 'between:0,23'],
        ]);

        abort_if($currentTeam->messagingAccount === null, 404);

        $account = $currentTeam->messagingAccount;
        $account->update($data);

        $this->rescheduleHeldMessages($account);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Quiet hours saved.')]);

        return back();
    }

    /**
     * Disconnect. Past conversations stay on each lead.
     */
    public function destroy(Team $currentTeam, UnipileClient $unipile): RedirectResponse
    {
        Gate::authorize('update', $currentTeam);

        $account = $currentTeam->messagingAccount;

        if ($account?->unipile_account_id !== null) {
            $unipile->deleteAccount($account->unipile_account_id);
        }

        $account?->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Messaging disconnected.')]);

        return back();
    }

    /**
     * Messages still waiting follow the new hours: sent now if it is allowed, otherwise held until the new end time.
     */
    private function rescheduleHeldMessages(MessagingAccount $account): void
    {
        Message::query()
            ->where('team_id', $account->team_id)
            ->where('direction', Message::OUTBOUND)
            ->where('status', MessageStatus::Queued)
            ->whereNotNull('send_after')
            ->each(function (Message $message) use ($account) {
                $sendAt = $account->isQuiet() ? $account->nextSendableAt() : null;

                $message->forceFill(['send_after' => $sendAt])->save();

                SendLeadMessage::dispatch($message)->delay($sendAt);
            });
    }

    private function pendingKey(Team $team): string
    {
        return 'whatsapp-connect:'.$team->id;
    }
}
