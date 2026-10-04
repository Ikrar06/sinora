<?php

namespace App\Models;

use Database\Factories\SpeakerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pembicara hasil diarisasi. `label` = SPK_n; `name` dari pemetaan (UC-06).
 *
 * @property int $id
 * @property string $meeting_id
 * @property string $label
 * @property string|null $name
 * @property string|null $title
 * @property int|null $user_id
 * @property int|null $merged_into_id
 * @property int $talk_time_ms
 * @property int|null $sample_start_ms
 * @property int|null $sample_end_ms
 * @property string|null $suggested_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Speaker extends Model
{
    /** @use HasFactory<SpeakerFactory> */
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'label',
        'name',
        'title',
        'user_id',
        'merged_into_id',
        'talk_time_ms',
        'sample_start_ms',
        'sample_end_ms',
        'suggested_name',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'talk_time_ms' => 'integer',
            'sample_start_ms' => 'integer',
            'sample_end_ms' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pembicara tujuan bila label ini sudah digabungkan (UC-06).
     *
     * @return BelongsTo<Speaker, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Speaker::class, 'merged_into_id');
    }

    /**
     * @return HasMany<TranscriptSegment, $this>
     */
    public function segments(): HasMany
    {
        return $this->hasMany(TranscriptSegment::class)->orderBy('seq');
    }
}
