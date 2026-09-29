<?php

namespace App\Domain\Notulensi\Formatters;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Hari, tanggal, dan waktu rapat dalam bentuk formulir dan PDF SIGAP
 * (ROLE_A_WEB.md A6.9): "Senin, 21 September 2026" dan "08.30 WITA - Selesai".
 * Dipakai tampilan, dan nanti data PDF, API, dan Salin Teks.
 */
final class MeetingTimeFormatter
{
    /** Zona waktu Brida Kota Makassar (UTC+8). */
    public const ZONE = 'WITA';

    public static function hariTanggal(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->locale('id')->translatedFormat('l, j F Y');
    }

    /**
     * Keterangan waktu dari notulis bila diisi; selain itu dibentuk dari waktu
     * mulai ("08:30" atau "08:30:00" menjadi "08.30 WITA - Selesai"), sehingga
     * tetap sesuai bila waktu mulai diubah.
     */
    public static function waktuPelaksanaan(string $startTime, ?string $label = null): string
    {
        $label = trim((string) $label);

        if ($label !== '') {
            return $label;
        }

        return str_replace(':', '.', substr($startTime, 0, 5)).' '.self::ZONE.' - Selesai';
    }
}
