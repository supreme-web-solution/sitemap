<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\VoiceNumberOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceNumberOrder>
 */
class VoiceNumberOrderFactory extends Factory
{
    /**
     * Define the model's default state: a UK number whose documents have not been sent yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'country' => 'GB',
            'number_type' => 'local',
            'intent_id' => fn (array $attributes) => 'mapmatic-kyc-t'.$attributes['team_id'].'-'.fake()->unique()->uuid(),
            'verification_url' => 'https://verify.example.test/'.fake()->uuid(),
            'expires_at' => now()->addDays(7),
            'status' => VoiceNumberOrder::AWAITING_DOCUMENTS,
        ];
    }
}
