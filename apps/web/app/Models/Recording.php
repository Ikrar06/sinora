<?php

namespace App\Models;

use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use Database\Factories\RecordingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Rekaman di layanan AI. Web hanya menyimpan `ai_upload_id` (kontrak 2.x).
 *
 * @property int $id
 * @property string $meeting_id
 * @property RecordingSource $source
 * @property string $ai_upload_id
 * @property string $filename
 * @property string $mime
 * @property int|null $size_bytes
 * @property int|null $duration_ms
 * @property string|null $sha256
 * @property UploadStatus $upload_status
 * @property bool $playback_ready
 * @property Carbon|null $purged_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Recording extends Model
{
    /** @use HasFactory<RecordingFactory> */
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'source',
        'ai_upload_id',
        'filename',
        'mime',
        'size_bytes',
        'duration_ms',
        'sha256',
        'upload_status',
        'playback_ready',
        'purged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => RecordingSource::class,
            'upload_status' => UploadStatus::class,
            'size_bytes' => 'integer',
            'duration_ms' => 'integer',
            'playback_ready' => 'boolean',
            'purged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * @return BelongsToMany<AiJob, $this>
     */
    public function aiJobs(): BelongsToMany
    {
        return $this->belongsToMany(AiJob::class, 'ai_job_recordings')->withPivot('position');
    }
}
