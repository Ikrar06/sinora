<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use Database\Factories\MeetingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Rapat (ROLE_A_WEB.md A4). Nama field mengikuti SIGAP (A6.9).
 *
 * @property string $id
 * @property string|null $external_ref
 * @property string $title
 * @property Carbon $date
 * @property string $start_time
 * @property string|null $time_label
 * @property string $location
 * @property string|null $agenda
 * @property array<int, mixed>|null $participants
 * @property string|null $participants_summary
 * @property string|null $chair_name
 * @property int|null $chair_user_id
 * @property int $secretary_user_id
 * @property bool $require_chair_signature
 * @property MeetingStatus $status
 * @property int|null $current_minute_id
 * @property int $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Meeting extends Model
{
    /** @use HasFactory<MeetingFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'external_ref',
        'title',
        'date',
        'start_time',
        'time_label',
        'location',
        'agenda',
        'participants',
        'participants_summary',
        'chair_name',
        'chair_user_id',
        'secretary_user_id',
        'require_chair_signature',
        'status',
        'current_minute_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'participants' => 'array',
            'require_chair_signature' => 'boolean',
            'status' => MeetingStatus::class,
        ];
    }

    /**
     * Rapat yang boleh dilihat pengguna (KNF-03, ROLE_A_WEB.md A6.11), dengan
     * aturan yang sama seperti `MeetingPolicy::view()`: administrator semua,
     * pimpinan rapat yang ia pimpin, notulis rapat yang ia catat atau buat.
     *
     * @param  Builder<Meeting>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->hasRole(UserRole::Pimpinan)) {
            $query->where('chair_user_id', $user->id);

            return;
        }

        $query->where(fn (Builder $owned) => $owned
            ->where('secretary_user_id', $user->id)
            ->orWhere('created_by', $user->id));
    }

    /**
     * Isian wajib SIGAP yang belum diisi (rapat dari Rekam Sekarang). Notula tidak dapat diajukan
     * untuk tanda tangan sebelum daftar ini kosong.
     *
     * @return list<string>
     */
    public function missingDetails(): array
    {
        return array_values(array_filter([
            trim((string) $this->location) === '' ? 'tempat' : null,
            trim((string) $this->chair_name) === '' ? 'pimpinan rapat' : null,
        ]));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function secretary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secretary_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function chair(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chair_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<Minute, $this>
     */
    public function currentMinute(): BelongsTo
    {
        return $this->belongsTo(Minute::class, 'current_minute_id');
    }

    /**
     * @return HasMany<Recording, $this>
     */
    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    /**
     * @return HasMany<AiJob, $this>
     */
    public function aiJobs(): HasMany
    {
        return $this->hasMany(AiJob::class);
    }

    /**
     * @return HasMany<Speaker, $this>
     */
    public function speakers(): HasMany
    {
        return $this->hasMany(Speaker::class);
    }

    /**
     * @return HasMany<TranscriptSegment, $this>
     */
    public function transcriptSegments(): HasMany
    {
        return $this->hasMany(TranscriptSegment::class)->orderBy('seq');
    }

    /**
     * @return HasMany<Topic, $this>
     */
    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class)->orderBy('position');
    }

    /**
     * @return HasMany<Minute, $this>
     */
    public function minutes(): HasMany
    {
        return $this->hasMany(Minute::class)->orderBy('version');
    }

    /**
     * @return HasMany<PublishedDocument, $this>
     */
    public function publishedDocuments(): HasMany
    {
        return $this->hasMany(PublishedDocument::class);
    }
}
