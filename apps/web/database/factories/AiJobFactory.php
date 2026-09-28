<?php

namespace Database\Factories;

use App\Enums\AiJobStatus;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiJob>
 */
class AiJobFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meeting_id' => Meeting::factory(),
            'external_job_id' => 'job_'.Str::lower(Str::ulid()),
            'status' => AiJobStatus::Queued,
            'stage' => null,
            'progress' => 0,
            'last_seq' => null,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AiJobStatus::Succeeded,
            'stage' => 'done',
            'progress' => 1,
            'started_at' => now()->subMinutes(10),
            'finished_at' => now(),
        ]);
    }
}
