<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A phone number a workspace can call, tied to the lead it came from.
 *
 * @property int $id
 * @property int $team_id
 * @property int|null $lead_id
 * @property string|null $name
 * @property string $phone_e164
 * @property bool $do_not_call
 * @property string $consent_status none|granted|withdrawn
 * @property string|null $consent_basis
 * @property string|null $consent_evidence
 * @property Carbon|null $consent_recorded_at
 * @property int|null $consent_recorded_by
 * @property-read Lead|null $lead
 */
class VoiceContact extends Model
{
    public const CONSENT_NONE = 'none';

    public const CONSENT_GRANTED = 'granted';

    public const CONSENT_WITHDRAWN = 'withdrawn';

    /** How the person agreed. Each basis needs evidence stored with it. */
    public const CONSENT_BASES = ['written_form', 'web_form', 'verbal_recorded', 'existing_customer', 'other'];

    protected $guarded = [];

    protected $attributes = ['consent_status' => self::CONSENT_NONE];

    protected function casts(): array
    {
        return [
            'do_not_call' => 'boolean',
            'consent_recorded_at' => 'datetime',
        ];
    }

    public function hasConsent(): bool
    {
        return $this->consent_status === self::CONSENT_GRANTED;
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
