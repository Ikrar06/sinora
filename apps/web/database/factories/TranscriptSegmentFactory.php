<?php

namespace Database\Factories;

use App\Models\Meeting;
use App\Models\TranscriptSegment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TranscriptSegment>
 */
class TranscriptSegmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seq = fake()->unique()->numberBetween(1, 10_000);
        $text = fake()->sentence();

        return [
            'meeting_id' => Meeting::factory(),
            'seq' => $seq,
            'start_ms' => $seq * 5_000,
            'end_ms' => $seq * 5_000 + 4_000,
            'speaker_id' => null,
            'text_raw' => $text,
            'text_clean' => $text,
        ];
    }
}
