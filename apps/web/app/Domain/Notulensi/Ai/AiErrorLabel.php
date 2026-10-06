<?php

namespace App\Domain\Notulensi\Ai;

/**
 * Keterangan galat pemrosesan AI untuk pengguna (ROLE_A_WEB.md A6.3, kode
 * pekerjaan B6.2). Kode mentah tetap ditampilkan terpisah untuk dukungan teknis.
 */
final class AiErrorLabel
{
    public static function for(?string $code): string
    {
        return match ($code) {
            'AUDIO_NOT_FOUND' => 'Berkas rekaman tidak ditemukan di layanan AI.',
            'AUDIO_DECODE_FAILED' => 'Berkas rekaman tidak dapat dibaca.',
            'AUDIO_TOO_LONG' => 'Rekaman melebihi batas 4 jam.',
            'STT_FAILED' => 'Transkripsi suara gagal.',
            'DIARIZATION_FAILED' => 'Pengenalan pembicara gagal.',
            'LLM_UNAVAILABLE' => 'Model bahasa tidak dapat dihubungi.',
            'LLM_INVALID_OUTPUT' => 'Hasil model bahasa tidak valid.',
            'OUT_OF_MEMORY' => 'Memori GPU layanan AI tidak cukup.',
            'SUBMIT_ABANDONED' => 'Pekerjaan tidak pernah terkirim ke layanan AI.',
            default => 'Terjadi galat di layanan AI.',
        };
    }
}
