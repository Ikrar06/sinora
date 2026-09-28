<?php

namespace Database\Factories;

use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use App\Models\Meeting;
use App\Models\Recording;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Recording>
 */
class RecordingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'meeting_id' => Meeting::factory(),
            'source' => RecordingSource::Upload,
            'ai_upload_id' => 'upl_'.Str::lower(Str::ulid()),
            'filename' => 'rapat.m4a',
            'mime' => 'audio/mp4',
            'size_bytes' => 12_345_678,
            'duration_ms' => 1_800_000,
            'sha256' => hash('sha256', Str::random(16)),
            'upload_status' => UploadStatus::Ready,
            'playback_ready' => true,
            'purged_at' => null,
        ];
    }
}
