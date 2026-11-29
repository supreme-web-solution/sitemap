<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\Team;
use App\Services\Voice\NumberSetupException;
use App\Services\Voice\VoiceNumberService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/** Choosing a calling number, including getting a brand-new one from the app. */
class NumberController extends AiCallingController
{
    public function __construct(private readonly VoiceNumberService $numbers) {}

    /** Numbers this workspace can pick (JSON, loaded when the picker opens). */
    public function free(Team $currentTeam): JsonResponse
    {
        $canBuy = (bool) config('ai_calling.numbers.allow_purchase') && $this->canManage($currentTeam);
        $options = ['can_buy' => $canBuy, 'monthly_fee' => (float) config('ai_calling.numbers.monthly_fee_credits')];

        try {
            return response()->json(['numbers' => $this->numbers->freeNumbers($currentTeam->id)] + $options);
        } catch (Throwable $e) {
            $this->lookupFailed($currentTeam, $e);

            return response()->json(['numbers' => [], 'message' => 'We could not load numbers right now. Please try again.'] + $options);
        }
    }

    public function search(Request $request, Team $currentTeam): JsonResponse
    {
        $data = $request->validate(['country' => ['required', 'alpha', 'size:2'], 'area_code' => ['nullable', 'string', 'max:20']]);

        try {
            return response()->json(['numbers' => $this->numbers->search($data['country'], $data['area_code'] ?? null)]);
        } catch (Throwable $e) {
            $this->lookupFailed($currentTeam, $e);

            return response()->json(['numbers' => [], 'message' => 'We could not search for numbers right now. Please try again.']);
        }
    }

    /** Pick a number that is already available. */
    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless($this->canManage($currentTeam), 403);
        $data = $request->validate(['e164' => ['required', 'regex:/^\+[1-9]\d{6,14}$/'], 'label' => ['nullable', 'string', 'max:120']]);

        return $this->setUp($currentTeam, $data['e164'], fn () => $this->numbers->connectFree($currentTeam->id, $data['e164'], $data['label'] ?? null), 'Number ready for calls.');
    }

    /** Get a brand-new number. */
    public function buy(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless($this->canManage($currentTeam), 403);
        $data = $request->validate(['e164' => ['required', 'regex:/^\+[1-9]\d{6,14}$/'], 'country' => ['required', 'alpha', 'size:2'], 'label' => ['nullable', 'string', 'max:120']]);

        return $this->setUp($currentTeam, $data['e164'], fn () => $this->numbers->buyAndConnect($currentTeam->id, $data['e164'], $data['country'], $data['label'] ?? null), 'Your new number is ready for calls.');
    }

    private function setUp(Team $team, string $e164, Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (NumberSetupException $e) {
            $this->audit($team, 'number_connect_failed', "Setting up {$e164} failed", 'phone_number', null, ['error' => $e->getMessage()], 'warning');
            $this->toast($e->getMessage(), 'error');

            return back();
        } catch (Throwable $e) {
            report($e);
            $this->audit($team, 'number_connect_failed', "Setting up {$e164} failed", 'phone_number', null, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');
            $this->toast('We could not set up that number right now. Please try again, or contact support.', 'error');

            return back();
        }

        $this->audit($team, 'number_connected', "Number {$e164} is ready", 'phone_number');
        $this->toast($success);

        return back();
    }

    /** One error entry per 10 minutes, so a broken carrier account shows in the Activity log without flooding it. */
    private function lookupFailed(Team $team, Throwable $e): void
    {
        report($e);
        if (cache()->add('ai_calling.lookup_failed.'.$team->id, 1, now()->addMinutes(10))) {
            $this->audit($team, 'number_lookup_failed', 'Could not load phone numbers', null, null, ['error' => mb_substr($e->getMessage(), 0, 300)], 'error');
        }
    }
}
