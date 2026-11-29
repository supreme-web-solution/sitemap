<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int|null $user_id
 * @property string $actor
 * @property string $action
 * @property string $severity
 * @property string|null $entity_type
 * @property int|null $entity_id
 * @property string $summary
 * @property array<string, mixed>|null $meta
 * @property string|null $ip
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class VoiceAuditLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
