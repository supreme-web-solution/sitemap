<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A phone number a workspace can call, tied to the lead it came from.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $lead_id
 * @property string|null $name
 * @property string $phone_e164
 * @property bool $do_not_call
 * @property-read Lead|null $lead
 */
class VoiceContact extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['do_not_call' => 'boolean'];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return HasMany<VoiceCallSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(VoiceCallSession::class, 'contact_id');
    }
}
