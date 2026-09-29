<?php

namespace App\Domain\Notulensi\Ai;

/**
 * Label tahap pemrosesan AI untuk pengguna (ROLE_A_WEB.md A6.3).
 */
final class StageLabel
{
    public static function for(?string $stage): string
    {
        return match ($stage) {
            'normalize' => 'Menormalkan audio',
            'diarize' => 'Mengenali pembicara',
            'transcribe' => 'Mentranskripsi',
            'clean' => 'Membersihkan transkrip',
            'segment' => 'Membagi topik',
            'extract' => 'Mengekstrak pokok bahasan',
            'compose' => 'Menyusun jalannya rapat',
            'validate' => 'Memvalidasi sumber',
            'done' => 'Selesai',
            default => 'Memproses',
        };
    }
}
