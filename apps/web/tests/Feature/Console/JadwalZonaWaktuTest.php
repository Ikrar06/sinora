<?php

namespace Tests\Feature\Console;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Zona waktu aplikasi UTC (tampilan memakai WITA). Jadwal harian harus dinyatakan dalam WITA,
 * supaya retensi audio (KNF-07) berjalan dini hari di Makassar, bukan pukul 10.00 di jam kerja.
 */
class JadwalZonaWaktuTest extends TestCase
{
    private function purge(): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $e): bool => str_contains((string) $e->command, 'sinora:purge-recordings'));
        $this->assertNotNull($event);

        return $event;
    }

    public function test_retensi_audio_dijadwalkan_pukul_dua_dini_hari_wita(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame(MeetingTimeFormatter::TIMEZONE, $this->purge()->timezone);
    }

    public function test_retensi_audio_berjalan_pukul_18_utc(): void
    {
        // 12 Des 2026 pukul 12.00 UTC = 20.00 WITA; jalan berikutnya 13 Des pukul 02.00 WITA = 12 Des 18.00 UTC.
        Carbon::setTestNow(Carbon::parse('2026-12-12 12:00:00', 'UTC'));

        try {
            $next = $this->purge()->nextRunDate()->utc();
            $this->assertSame('2026-12-12 18:00', $next->format('Y-m-d H:i'));
        } finally {
            Carbon::setTestNow();
        }
    }
}
