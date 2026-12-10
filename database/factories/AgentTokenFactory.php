<?php

namespace Database\Factories;

use App\Models\AgentToken;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AgentToken>
 */
class AgentTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $plain = 'mma_'.Str::random(48);

        return [
            'team_id' => Team::factory(),
            'name' => fake()->words(2, true),
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => hash('sha256', $plain),
            'max_lead_searches' => 10,
            'max_audits' => 20,
            'max_site_generations' => 5,
        ];
    }
}
