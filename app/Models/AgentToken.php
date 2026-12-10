<?php

namespace App\Models;

use Database\Factories\AgentTokenFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A key an outside agent uses to run the lead-to-proposal flow for one workspace, within fixed limits.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $created_by_user_id
 * @property string $name
 * @property string $token_prefix
 * @property string $token_hash
 * @property int $max_lead_searches
 * @property int $max_audits
 * @property int $max_site_generations
 * @property int $lead_searches_used
 * @property int $audits_used
 * @property int $site_generations_used
 * @property Carbon|null $expires_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 */
#[UseFactory(AgentTokenFactory::class)]
class AgentToken extends Model
{
    protected $guarded = [];

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
            'max_lead_searches' => 'integer',
            'max_audits' => 'integer',
            'max_site_generations' => 'integer',
            'lead_searches_used' => 'integer',
            'audits_used' => 'integer',
            'site_generations_used' => 'integer',
        ];
    }

    /**
     * Whether the key can still be used: not revoked, not expired.
     */
    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
