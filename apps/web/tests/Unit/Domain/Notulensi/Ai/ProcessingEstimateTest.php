<?php

namespace Tests\Unit\Domain\Notulensi\Ai;

use App\Domain\Notulensi\Ai\ProcessingEstimate;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class ProcessingEstimateTest extends TestCase
{
    public function test_ekstrapolasi_dari_lama_berjalan_dan_progres(): void
    {
        $now = Carbon::parse('2026-12-04 10:10:00');
        // 4 menit berjalan pada 25% → 12 menit lagi.
        $this->assertSame(720, ProcessingEstimate::remainingSeconds(0.25, $now->copy()->subMinutes(4), null, $now));
        $this->assertSame(0, ProcessingEstimate::remainingSeconds(1.0, $now->copy()->subMinutes(4), null, $now));
    }

    public function test_progres_kecil_memakai_durasi_audio(): void
    {
        $now = Carbon::parse('2026-12-04 10:00:30');
        // 60 menit audio × 19,5 dtk = 1170 dtk, progres 2% → 1146,6 → 1147.
        $this->assertSame(1147, ProcessingEstimate::remainingSeconds(0.02, $now->copy()->subSeconds(30), 3_600_000, $now));
        $this->assertSame(1170, ProcessingEstimate::remainingSeconds(null, null, 3_600_000, $now));
        $this->assertNull(ProcessingEstimate::remainingSeconds(0.02, $now, null, $now));
    }

    public function test_label_durasi(): void
    {
        $this->assertSame('kurang dari 1 menit', ProcessingEstimate::duration(45));
        $this->assertSame('sekitar 12 menit', ProcessingEstimate::duration(691));
        $this->assertSame('sekitar 1 jam', ProcessingEstimate::duration(3600));
        $this->assertSame('sekitar 1 jam 5 menit', ProcessingEstimate::duration(3_870));
        $now = Carbon::parse('2026-12-04 10:10:00');
        $this->assertSame('4 menit', ProcessingEstimate::elapsed($now->copy()->subMinutes(4), $now));
    }
}
