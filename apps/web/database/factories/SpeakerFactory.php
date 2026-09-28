<?php

namespace Database\Factories;

use App\Models\Meeting;
use App\Models\Speaker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Speaker>
 */
class SpeakerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meeting_id' => Meeting::factory(),
            'label' => 'SPK_'.fake()->unique()->numberBetween(1, 99),
            'name' => null,
            'title' => null,
            'user_id' => null,
            'talk_time_ms' => fake()->numberBetween(10_000, 600_000),
            'sample_start_ms' => null,
            'sample_end_ms' => null,
            'suggested_name' => null,
        ];
    }
}
