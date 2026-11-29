<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\VoiceAgent;
use App\Services\Voice\VoiceAgentTemplates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VoiceAgent>
 */
class VoiceAgentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $template = VoiceAgentTemplates::get('website_pitch');

        return [
            'team_id' => Team::factory(),
            'name' => fake()->firstName(),
            'business_name' => fake()->company(),
            'template' => 'website_pitch',
            'objective' => $template['objective'],
            'opening_line' => $template['opening_line'],
            'qualification_questions' => $template['questions'],
            'status' => 'draft',
        ];
    }

    /** Published to the calling service, so it can place calls. */
    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'version' => 1,
            'provider_llm_id' => 'llm_test',
            'provider_agent_id' => 'agent_test',
            'published_at' => now(),
        ]);
    }
}
