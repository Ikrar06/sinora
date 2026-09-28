<?php

namespace App\Models;

use Database\Factories\PublishedDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * PDF notula final yang terbit. Dibaca halaman verifikasi publik milik C (C8).
 *
 * @property int $id
 * @property int $minute_id
 * @property string $meeting_id
 * @property string $document_no
 * @property string $pdf_path
 * @property string $sha256
 * @property string|null $verification_code
 * @property Carbon $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PublishedDocument extends Model
{
    /** @use HasFactory<PublishedDocumentFactory> */
    use HasFactory;

    protected $fillable = [
        'minute_id',
        'meeting_id',
        'document_no',
        'pdf_path',
        'sha256',
        'verification_code',
        'published_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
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
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
