<?php

namespace Database\Factories;

use App\Enums\TopicSource;
use App\Models\Meeting;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Topic>
 */
class TopicFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $position = fake()->unique()->numberBetween(1, 99);

        return [
            'meeting_id' => Meeting::factory(),
            'key' => 'T'.$position,
            'title' => fake()->sentence(4),
            'start_ms' => null,
            'end_ms' => null,
            'source' => TopicSource::Agenda,
            'position' => $position,
        ];
    }
}
