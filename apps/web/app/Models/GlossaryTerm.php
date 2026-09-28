<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Istilah glosarium (KF-13). Dikirim ke layanan AI di `glossary` pada POST /v1/jobs
 * dan dipakai untuk koreksi istilah di tahap `clean` (ADR-002).
 *
 * @property int $id
 * @property string $term
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GlossaryTerm extends Model
{
    protected $fillable = ['term', 'note'];

    /**
     * Bentuk untuk permintaan job AI (contracts/schemas/ai_job_request.schema.json).
     *
     * @return array<int, array{term: string, note: string|null}>
     */
    public static function forAiJob(): array
    {
        return self::query()->orderBy('term')->get()
            ->map(fn (self $t): array => ['term' => $t->term, 'note' => $t->note])
            ->all();
    }
}
