<?php

namespace Database\Factories;

use App\Models\Minute;
use App\Models\PublishedDocument;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PublishedDocument>
 */
class PublishedDocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 999_999);

        return [
            'minute_id' => Minute::factory()->final(),
            'meeting_id' => fn (array $attributes) => Minute::query()->findOrFail($attributes['minute_id'])->meeting_id,
            'document_no' => sprintf('NTL-%06d', $number),
            'pdf_path' => "pdf/{$number}/v1.pdf",
            'sha256' => hash('sha256', (string) $number),
            'verification_code' => Str::upper(Str::random(10)),
            'published_at' => now(),
        ];
    }
}
