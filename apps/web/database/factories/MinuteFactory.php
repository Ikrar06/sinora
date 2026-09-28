<?php

namespace Database\Factories;

use App\Enums\MinuteStatus;
use App\Models\Meeting;
use App\Models\Minute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Minute>
 */
class MinuteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meeting_id' => Meeting::factory(),
            'version' => 1,
            'status' => MinuteStatus::Draft,
            'created_by' => null,
            'revision_note' => null,
        ];
    }

    public function final(): static
    {
        return $this->state(fn (array $attributes) => ['status' => MinuteStatus::Final]);
    }
}
