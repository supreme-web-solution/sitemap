<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentToken;
use App\Models\Team;
use App\Services\Agent\AgentTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminAgentTokensController extends Controller
{
    /**
     * The agent keys, their limits and how much of each they have used.
     */
    public function index(): Response
    {
        return Inertia::render('admin/AgentTokens', [
            'tokens' => AgentToken::query()
                ->with('team:id,name')
                ->latest('id')
                ->get()
                ->map(fn (AgentToken $token) => [
                    'id' => $token->id,
                    'name' => $token->name,
                    'prefix' => $token->token_prefix,
                    'team' => $token->team?->name,
                    'limits' => [
                        'lead_searches' => $token->max_lead_searches,
                        'audits' => $token->max_audits,
                        'site_generations' => $token->max_site_generations,
                    ],
                    'used' => [
                        'lead_searches' => $token->lead_searches_used,
                        'audits' => $token->audits_used,
                        'site_generations' => $token->site_generations_used,
                    ],
                    'expires_at' => $token->expires_at?->toDateString(),
                    'last_used_at' => $token->last_used_at?->diffForHumans(),
                    'active' => $token->isActive(),
                    'revoked' => $token->revoked_at !== null,
                ]),
            'teams' => Team::query()->orderBy('name')->limit(300)->get(['id', 'name']),
        ]);
    }

    /**
     * Issue a key for a workspace. The key is shown once, here.
     */
    public function store(Request $request, AgentTokenService $tokens): RedirectResponse
    {
        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'name' => ['required', 'string', 'max:120'],
            'max_lead_searches' => ['required', 'integer', 'min:0', 'max:500'],
            'max_audits' => ['required', 'integer', 'min:0', 'max:1000'],
            'max_site_generations' => ['required', 'integer', 'min:0', 'max:200'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $issued = $tokens->issue(
            Team::query()->findOrFail($data['team_id']),
            $request->user(),
            $data['name'],
            [
                'max_lead_searches' => $data['max_lead_searches'],
                'max_audits' => $data['max_audits'],
                'max_site_generations' => $data['max_site_generations'],
                'expires_at' => $data['expires_at'] ?? null,
            ],
        );

        Inertia::flash('agent_key', ['key' => $issued['plain'], 'name' => $issued['token']->name]);

        return back();
    }

    /**
     * Revoke a key. Any agent using it is refused from then on.
     */
    public function revoke(AgentToken $agentToken): RedirectResponse
    {
        $agentToken->forceFill(['revoked_at' => now()])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$agentToken->name} is revoked. Agents using it are refused now."]);

        return back();
    }

    /**
     * Delete a revoked key from the list. An active key must be revoked first, so a key in use is never removed by accident.
     */
    public function destroy(AgentToken $agentToken): RedirectResponse
    {
        if ($agentToken->revoked_at === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "Revoke {$agentToken->name} before deleting it."]);

            return back();
        }

        $agentToken->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$agentToken->name} is deleted."]);

        return back();
    }
}
