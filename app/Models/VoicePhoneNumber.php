<?php

namespace App\Models;

use Database\Factories\VoicePhoneNumberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property string $e164
 * @property string|null $label
 * @property string|null $forward_to
 * @property string|null $country
 * @property string|null $zernio_number_id
 * @property string|null $zernio_trunk_id
 * @property string $status
 * @property string|null $last_error
 * @property Carbon|null $fee_charged_at
 * @property Carbon|null $created_at
 */
class VoicePhoneNumber extends Model
{
    /** @use HasFactory<VoicePhoneNumberFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'fee_charged_at' => 'datetime',
        ];
    }
}
