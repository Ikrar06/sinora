<?php

namespace App\Domain\Notulensi\Ai;

use Carbon\CarbonInterface;

/**
 * Perkiraan sisa waktu pemrosesan AI untuk ditampilkan ke notulis (KNF-13).
 *
 * Sejak layanan AI mengirim `progress` berbobot waktu (#100), sisa waktu bisa dihitung dari
 * lama berjalan: `lama × (1 − progress) / progress`. Sebelum progres cukup besar untuk
 * dipercaya, perkiraan memakai durasi audio × laju terukur di PC GPU (±19,5 detik proses
 * per menit audio; rapat 60 menit ≈ 19–20 menit).
 */
final class ProcessingEstimate
{
    public const SECONDS_PER_AUDIO_MINUTE = 19.5;

    /** Di bawah ini progres terlalu kecil untuk ekstrapolasi yang stabil. */
    public const MIN_PROGRESS = 0.05;

    public static function remainingSeconds(?float $progress, ?CarbonInterface $startedAt, ?int $audioMs, CarbonInterface $now): ?int
    {
        $p = max(0.0, min(1.0, $progress ?? 0.0));
        if ($p >= 1.0) {
            return 0;
        }

        if ($startedAt !== null && $p >= self::MIN_PROGRESS) {
            $elapsed = max(0.0, (float) $startedAt->diffInSeconds($now, false));

            return (int) round($elapsed * (1 - $p) / $p);
        }

        if ($audioMs !== null && $audioMs > 0) {
            return (int) round(self::totalSeconds($audioMs) * (1 - $p));
        }

        return null;
    }

    public static function totalSeconds(int $audioMs): int
    {
        return (int) round($audioMs / 60_000 * self::SECONDS_PER_AUDIO_MINUTE);
    }

    /** "sekitar 12 menit", "sekitar 1 jam 5 menit", "kurang dari 1 menit". */
    public static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return 'kurang dari 1 menit';
        }

        $minutes = max(1, (int) round($seconds / 60));
        if ($minutes < 60) {
            return "sekitar {$minutes} menit";
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest === 0 ? "sekitar {$hours} jam" : "sekitar {$hours} jam {$rest} menit";
    }

    /** "4 menit", "1 jam 2 menit", "kurang dari 1 menit" (lama berjalan, tanpa "sekitar"). */
    public static function elapsed(CarbonInterface $startedAt, CarbonInterface $now): string
    {
        $seconds = max(0, (int) $startedAt->diffInSeconds($now, false));

        return str_replace('sekitar ', '', self::duration($seconds));
    }
}
