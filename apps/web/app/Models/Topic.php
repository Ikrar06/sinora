<?php

namespace App\Models;

use App\Enums\TopicSource;
use Database\Factories\TopicFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Topik rapat. `key` = `topics[].id` dari AiResult (T1, T2, ...).
 *
 * @property int $id
 * @property string $meeting_id
 * @property string $key
 * @property string $title
 * @property int|null $start_ms
 * @property int|null $end_ms
 * @property TopicSource $source
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Topic extends Model
{
    /** @use HasFactory<TopicFactory> */
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'key',
        'title',
        'start_ms',
        'end_ms',
        'source',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => TopicSource::class,
            'start_ms' => 'integer',
            'end_ms' => 'integer',
            'position' => 'integer',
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
     * @return HasMany<MinuteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MinuteItem::class);
    }
}
