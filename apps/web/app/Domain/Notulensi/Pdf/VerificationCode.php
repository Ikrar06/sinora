<?php

namespace App\Domain\Notulensi\Pdf;

use App\Models\PublishedDocument;

/**
 * Kode verifikasi dokumen (KF-16, A4): 10 karakter huruf besar dan angka,
 * acak dan unik. Karakter yang mudah tertukar saat dibaca dari kertas (0/O,
 * 1/I/L) tidak dipakai; hasilnya tetap sesuai pola kontrak `^[A-Z0-9]{10}$`.
 */
final class VerificationCode
{
    public const LENGTH = 10;

    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function random(): string
    {
        $code = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    /**
     * Kode yang belum dipakai dokumen lain. Indeks unik di
     * `published_documents.verification_code` tetap menjadi penjaga terakhir.
     */
    public static function unique(): string
    {
        do {
            $code = self::random();
        } while (PublishedDocument::query()->where('verification_code', $code)->exists());

        return $code;
    }
}
