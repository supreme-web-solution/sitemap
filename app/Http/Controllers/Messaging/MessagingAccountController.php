<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\PlanFeature;
use App\Http\Controllers\Controller;
use App\Models\MessagingAccount;
use App\Models\Team;
use App\Services\Billing\UsageMeter;
use App\Services\Messaging\MessagingException;
use App\Services\Messaging\UnipileClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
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
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        Cache::put($this->pendingKey($currentTeam), $state, now()->addHours(2));

        return Inertia::location($link['url']);
    }

    /**
     * The user comes back here after scanning the QR code.
     */
    public function callback(Request $request, Team $currentTeam, UnipileClient $unipile): RedirectResponse
    {
        Gate::authorize('update', $currentTeam);

        $accountId = trim((string) $request->query('account_id', ''));

        if ($request->query('error_type') !== null || $accountId === '' || ! Cache::pull($this->pendingKey($currentTeam))) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('WhatsApp was not connected. Please try again.')]);

            return to_route('messaging.index', $currentTeam->slug);
        }

        if (MessagingAccount::query()->where('unipile_account_id', $accountId)->where('team_id', '!=', $currentTeam->id)->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This WhatsApp number is connected to another team.')]);

            return to_route('messaging.index', $currentTeam->slug);
        }

        try {
            $details = $unipile->account($accountId);
        } catch (MessagingException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('messaging.index', $currentTeam->slug);
        }

        $existing = $currentTeam->messagingAccount;

        if ($existing?->unipile_account_id !== null && $existing->unipile_account_id !== $accountId) {
            $unipile->deleteAccount($existing->unipile_account_id);
        }

        $number = collect([$details['phone_number'] ?? null, $details['identifier'] ?? null, $details['name'] ?? null])
            ->first(fn ($value) => is_string($value) && $value !== '');

        $currentTeam->messagingAccount()->updateOrCreate([], [
            'unipile_account_id' => $accountId,
            'whatsapp_number' => $number === null ? null : Str::before($number, '@'),
            'whatsapp_status' => 'connected',
            'timezone' => $existing?->timezone ?? config('app.timezone'),
            'webhook_key' => $existing?->webhook_key ?? Str::random(32),
            'webhook_secret' => $existing?->webhook_secret ?? Str::random(40),
        ]);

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

        $currentTeam->messagingAccount->update($data);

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

    private function pendingKey(Team $team): string
    {
        return 'whatsapp-connect:'.$team->id;
    }
}
