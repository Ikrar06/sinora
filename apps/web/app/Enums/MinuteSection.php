<?php

namespace App\Enums;

/**
 * Bagian butir notula (B6.7). `jalannya_rapat` menyimpan `narrative[]` dari
 * AiResult; bagian lain menyimpan `items[]` sebagai tab Rincian.
 */
enum MinuteSection: string
{
    case JalannyaRapat = 'jalannya_rapat';
    case Pembukaan = 'pembukaan';
    case PokokPembahasan = 'pokok_pembahasan';
    case Keputusan = 'keputusan';
    case TindakLanjut = 'tindak_lanjut';
    case Usulan = 'usulan';
    case Penutup = 'penutup';

    public function label(): string
    {
        return match ($this) {
            self::JalannyaRapat => 'Jalannya Rapat',
            self::Pembukaan => 'Pembukaan',
            self::PokokPembahasan => 'Pokok Pembahasan',
            self::Keputusan => 'Keputusan',
            self::TindakLanjut => 'Tindak Lanjut',
            self::Usulan => 'Usulan',
            self::Penutup => 'Penutup',
        };
    }
}
