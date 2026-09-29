<?php

namespace App\Models;

use App\Enums\MinuteSection;
use Database\Factories\MinuteItemFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Butir notula: paragraf Jalannya Rapat atau butir Rincian (B6.7).
 * Butir bertanda (`flagged`) mengunci salin, tanda tangan, dan ekspor
 * sampai dikonfirmasi (`confirmed_by`, `confirmed_at`). `lineage_id` diisi
 * saat dibuat dan ikut tersalin ke versi berikutnya.
 *
 * @property int $id
 * @property int $minute_id
 * @property string $lineage_id
 * @property MinuteSection $section
 * @property int|null $topic_id
 * @property int $position
 * @property string $text
 * @property list<string>|null $speaker_labels
 * @property list<array{segment_seq: int, quote: string}>|null $evidence
 * @property list<string>|null $item_keys
 * @property string|null $assignee
 * @property Carbon|null $due_date
 * @property bool $flagged
 * @property string|null $flag_reason
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property string|null $origin_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MinuteItem extends Model
{
    /** @use HasFactory<MinuteItemFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'minute_id',
        'lineage_id',
        'section',
        'topic_id',
        'position',
        'text',
        'speaker_labels',
        'evidence',
        'item_keys',
        'assignee',
        'due_date',
        'flagged',
        'flag_reason',
        'confirmed_by',
        'confirmed_at',
        'origin_key',
    ];

    /**
     * ULID hanya untuk `lineage_id`; kunci utama tetap bilangan bertambah.
     * Eloquent mengisinya saat insert tanpa lewat event model, jadi tetap
     * terisi di seeder yang memakai `WithoutModelEvents`.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['lineage_id'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'section' => MinuteSection::class,
            'position' => 'integer',
            'speaker_labels' => 'array',
            'evidence' => 'array',
            'item_keys' => 'array',
            'due_date' => 'date',
            'flagged' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Minute, $this>
     */
    public function minute(): BelongsTo
    {
        return $this->belongsTo(Minute::class);
    }

    /**
     * @return BelongsTo<Topic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * Masih bertanda dan belum dikonfirmasi pengguna.
     */
    public function isUnresolvedFlag(): bool
    {
        return $this->flagged && $this->confirmed_at === null;
    }
}
