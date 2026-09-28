<?php

namespace Database\Factories;

use App\Enums\MinuteSection;
use App\Models\Minute;
use App\Models\MinuteItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MinuteItem>
 */
class MinuteItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'minute_id' => Minute::factory(),
            'section' => MinuteSection::JalannyaRapat,
            'topic_id' => null,
            'position' => fake()->unique()->numberBetween(1, 1_000),
            'text' => fake()->paragraph(),
            'speaker_labels' => [],
            'evidence' => [],
            'item_keys' => [],
            'assignee' => null,
            'due_date' => null,
            'flagged' => false,
            'flag_reason' => null,
            'origin_key' => null,
        ];
    }

    public function flagged(string $reason = 'evidence_not_found'): static
    {
        return $this->state(fn (array $attributes) => [
            'flagged' => true,
            'flag_reason' => $reason,
        ]);
    }
}
