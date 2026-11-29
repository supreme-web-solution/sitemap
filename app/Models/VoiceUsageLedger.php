<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int|null $call_session_id
 * @property string $type
 * @property string|float $credits
 * @property int $cost_cents
 * @property string|null $description
 * @property Carbon|null $created_at
 */
class VoiceUsageLedger extends Model
{
    protected $guarded = [];

    protected $table = 'voice_usage_ledger';
}
