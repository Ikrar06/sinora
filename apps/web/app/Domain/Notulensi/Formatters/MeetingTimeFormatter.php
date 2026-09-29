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

    public const TIMEZONE = 'Asia/Makassar';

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

    /**
     * Stempel waktu kejadian (disimpan UTC) dalam waktu Makassar:
     * "29 September 2026, 13.05 WITA".
     */
    public static function stempel(DateTimeInterface $moment): string
    {
        return Carbon::instance($moment)->setTimezone(self::TIMEZONE)->locale('id')
            ->translatedFormat('j F Y, H.i').' '.self::ZONE;
    }

    /**
     * Jam kejadian hari ini dalam waktu Makassar, misalnya untuk indikator
     * simpan otomatis: "13.05.20 WITA".
     */
    public static function jam(DateTimeInterface $moment): string
    {
        return Carbon::instance($moment)->setTimezone(self::TIMEZONE)->format('H.i.s').' '.self::ZONE;
    }

    /**
     * Posisi di dalam rekaman untuk chip waktu dan transkrip: 160000 menjadi
     * "02:40", 3725000 menjadi "1:02:05".
     */
    public static function offset(int $milliseconds): string
    {
        $seconds = intdiv(max(0, $milliseconds), 1000);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60)
            : sprintf('%02d:%02d', $minutes, $seconds % 60);
    }
}
