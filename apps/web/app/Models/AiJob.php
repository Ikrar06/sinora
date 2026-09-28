<?php

namespace App\Models;

use App\Enums\AiJobStatus;
use Database\Factories\AiJobFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Pekerjaan AI untuk satu rapat; memproses satu atau beberapa rekaman
 * berurutan (`upload_ids[]`, kontrak 2.1).
 *
 * @property int $id
 * @property string $meeting_id
 * @property string|null $external_job_id
 * @property AiJobStatus $status
 * @property string|null $stage
 * @property float $progress
 * @property int|null $last_seq
 * @property string|null $error_code
 * @property string|null $error_message
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $result_imported_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiJob extends Model
{
    /** @use HasFactory<AiJobFactory> */
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'external_job_id',
        'status',
        'stage',
        'progress',
        'last_seq',
        'error_code',
        'error_message',
        'started_at',
        'finished_at',
        'result_imported_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AiJobStatus::class,
            'progress' => 'float',
            'last_seq' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'result_imported_at' => 'datetime',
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
     * Rekaman yang diproses, urut sesuai `upload_ids[]`.
     *
     * @return BelongsToMany<Recording, $this>
     */
    public function recordings(): BelongsToMany
    {
        return $this->belongsToMany(Recording::class, 'ai_job_recordings')
            ->withPivot('position')
            ->orderByPivot('position');
    }
}
