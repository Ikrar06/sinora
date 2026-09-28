<?php

namespace App\Models;

use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use Database\Factories\MinuteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Satu versi notula. Versi final tidak diubah; perubahan membuat versi baru
 * (KNF-06, ditegakkan lewat policy saat fitur penyuntingan dibangun).
 *
 * @property int $id
 * @property string $meeting_id
 * @property int $version
 * @property MinuteStatus $status
 * @property int|null $created_by
 * @property string|null $revision_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Minute extends Model
{
    /** @use HasFactory<MinuteFactory> */
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'version',
        'status',
        'created_by',
        'revision_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => MinuteStatus::class,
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<MinuteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MinuteItem::class)->orderBy('position');
    }

    /**
     * Paragraf kolom Jalannya Rapat, urut sesuai posisi.
     *
     * @return HasMany<MinuteItem, $this>
     */
    public function narrative(): HasMany
    {
        return $this->items()->where('section', MinuteSection::JalannyaRapat);
    }

    /**
     * @return HasMany<Signature, $this>
     */
    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class);
    }

    /**
     * @return HasOne<PublishedDocument, $this>
     */
    public function publishedDocument(): HasOne
    {
        return $this->hasOne(PublishedDocument::class);
    }

    public function isFinal(): bool
    {
        return $this->status === MinuteStatus::Final;
    }
}
