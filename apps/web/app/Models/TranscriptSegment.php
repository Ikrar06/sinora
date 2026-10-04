<?php

namespace App\Models;

use Database\Factories\TranscriptSegmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Segmen transkrip resmi. `seq` = `segments[].id` dari AiResult.
 *
 * @property int $id
 * @property string $meeting_id
 * @property int $seq
 * @property int $start_ms
 * @property int $end_ms
 * @property int|null $speaker_id
 * @property int|null $original_speaker_id
 * @property string $text_raw
 * @property string $text_clean
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TranscriptSegment extends Model
{
    /** @use HasFactory<TranscriptSegmentFactory> */
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'seq',
        'start_ms',
        'end_ms',
        'speaker_id',
        'original_speaker_id',
        'text_raw',
        'text_clean',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'start_ms' => 'integer',
            'end_ms' => 'integer',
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
     * @return BelongsTo<Speaker, $this>
     */
    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Speaker::class);
    }
}
