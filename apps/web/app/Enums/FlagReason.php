<?php

namespace App\Enums;

/**
 * Alasan paragraf atau butir ditandai (`flag_reason` di AiResult 2.0,
 * contracts/schemas/ai_result.schema.json).
 */
enum FlagReason: string
{
    case EvidenceNotFound = 'evidence_not_found';
    case EvidenceEmpty = 'evidence_empty';
    case NewFactInText = 'new_fact_in_text';

    public function label(): string
    {
        return match ($this) {
            self::EvidenceNotFound => 'Kutipan sumber tidak ditemukan di transkrip',
            self::EvidenceEmpty => 'Tidak ada rujukan sumber',
            // Sejak ai#42 juga dipakai untuk isi yang bertentangan dengan transkrip, jadi labelnya umum.
            self::NewFactInText => 'Isi tidak didukung transkrip',
        };
    }

    public static function labelFor(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Perlu ditinjau';
    }
}
