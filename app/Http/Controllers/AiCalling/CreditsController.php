<?php

namespace App\Http\Controllers\AiCalling;

use App\Models\Team;
use App\Models\VoiceUsageLedger;
use App\Services\Voice\VoiceCredits;
use Inertia\Inertia;
use Inertia\Response;

class CreditsController extends AiCallingController
{
    public function __invoke(Team $currentTeam, VoiceCredits $credits): Response
    {
        return Inertia::render('ai-calling/Credits', [
            'usage' => $credits->summary($currentTeam->id),
            'ledger' => VoiceUsageLedger::query()->where('team_id', $currentTeam->id)->latest('id')
                ->paginate(self::PER_PAGE['ledger'], ['id', 'type', 'credits', 'description', 'created_at'])
                ->through(fn (VoiceUsageLedger $r) => ['id' => $r->id, 'type' => $r->type, 'credits' => (float) $r->credits, 'description' => $r->description, 'at' => $r->created_at?->toIso8601String()]),
            'rates' => [
                'credit_value_cents' => (float) config('ai_calling.billing.credit_value_cents'),
                'low_balance' => (float) config('ai_calling.billing.low_balance_credits'),
                'approx_credits_per_minute' => round(((float) config('ai_calling.billing.estimated_carrier_cents_per_minute') + 7) * (float) config('ai_calling.billing.markup') / max(0.01, (float) config('ai_calling.billing.credit_value_cents')), 1),
            ],
            'purchase_url' => config('ai_calling.billing.purchase_url'),
            'support_email' => config('ai_calling.billing.support_email'),
        ]);
    }
}
