<?php

namespace App\Services\Agent;

use App\Models\AgentToken;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class AgentBudget
{
    /**
     * Use one unit of a key's allowance, or stop the request when it is spent.
     *
     * The check and the count happen in one update, so two requests at once cannot both take the last unit.
     */
    public function spend(AgentToken $token, string $column, string $limitColumn): void
    {
        $spent = AgentToken::query()
            ->whereKey($token->id)
            ->whereColumn($column, '<', $limitColumn)
            ->update([$column => DB::raw("{$column} + 1")]);

        if ($spent === 0) {
            throw new HttpResponseException(response()->json([
                'message' => 'This agent key has used its allowance for this action.',
            ], 429));
        }

        $token->refresh();
    }
}
