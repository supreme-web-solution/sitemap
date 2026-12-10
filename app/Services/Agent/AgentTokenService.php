<?php

namespace App\Services\Agent;

use App\Models\AgentToken;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Str;

class AgentTokenService
{
    /**
     * Create a key for a workspace. The plain key is returned once and never stored.
     *
     * @param  array{max_lead_searches: int, max_audits: int, max_site_generations: int, expires_at: ?string}  $limits
     * @return array{token: AgentToken, plain: string}
     */
    public function issue(Team $team, ?User $creator, string $name, array $limits): array
    {
        $plain = 'mma_'.Str::random(48);

        $token = AgentToken::query()->create([
            'team_id' => $team->id,
            'created_by_user_id' => $creator?->id,
            'name' => $name,
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => hash('sha256', $plain),
            'max_lead_searches' => $limits['max_lead_searches'],
            'max_audits' => $limits['max_audits'],
            'max_site_generations' => $limits['max_site_generations'],
            'expires_at' => $limits['expires_at'] ?? null,
        ]);

        return ['token' => $token, 'plain' => $plain];
    }

    /**
     * Find the active key for a plain value sent by an agent, or null.
     */
    public function resolve(string $plain): ?AgentToken
    {
        if (! str_starts_with($plain, 'mma_')) {
            return null;
        }

        $token = AgentToken::query()->where('token_hash', hash('sha256', $plain))->first();

        return $token !== null && $token->isActive() ? $token : null;
    }
}
