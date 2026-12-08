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
 * Satu versi notula. Hanya versi kerja yang diubah: notula aktif berstatus
 * draf yang belum disimpan (`saved_at` null). "Simpan versi" membekukan versi
 * kerja dan menyalin isinya ke versi berikutnya (KF-12); notula yang diajukan
 * untuk tanda tangan atau final juga tidak diubah (KNF-06).
 *
 * @property int $id
 * @property string $meeting_id
 * @property int $version
 * @property MinuteStatus $status
 * @property int|null $created_by
 * @property string|null $revision_note
 * @property Carbon|null $edited_at
 * @property Carbon|null $saved_at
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
        'edited_at',
        'saved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => MinuteStatus::class,
            'edited_at' => 'datetime',
            'saved_at' => 'datetime',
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

    /**
     * Versi kerja: masih draf dan belum dibekukan lewat "Simpan versi".
     * Pemanggil memastikan notula ini notula aktif rapat.
     */
    public function isEditable(): bool
    {
        return $this->status === MinuteStatus::Draft && $this->saved_at === null;
    }

    /**
     * Versi kerja yang sedang aktif: satu-satunya versi yang boleh diubah.
     */
    public function isWorkingCopy(): bool
    {
        if (! $this->isEditable()) {
            return false;
        }

        // Tanpa memuat model rapat bila belum dimuat (KNF-11, tidak memicu N+1 di koleksi).
        $current = $this->relationLoaded('meeting')
            ? $this->meeting->current_minute_id
            : Meeting::query()->whereKey($this->meeting_id)->value('current_minute_id');

        return $current === $this->id;
    }

    /**
     * Menandai versi kerja berubah (indikator simpan otomatis, KNF-17).
     */
    public function markEdited(): void
    {
        $this->forceFill(['edited_at' => now()])->save();
    }
}
