<?php

namespace Tests\Unit\Domain\Notulensi\Ai;

use App\Domain\Notulensi\Ai\StageLabel;
use PHPUnit\Framework\TestCase;

class StageLabelTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function states(?string $stage, bool $failed = false): array
    {
        return array_column(StageLabel::steps($stage, $failed), 'state');
    }

    public function test_langkah_mengikuti_tahap_berjalan(): void
    {
        $this->assertSame(['selesai', 'selesai', 'berjalan', 'menunggu', 'menunggu', 'menunggu'], $this->states('clean'));
        $this->assertSame(['selesai', 'selesai', 'selesai', 'selesai', 'berjalan', 'menunggu'], $this->states('compose'));
        $this->assertSame(array_fill(0, 6, 'selesai'), $this->states('done'));
    }

    public function test_gagal_dan_tahap_tak_dikenal(): void
    {
        $this->assertSame(['selesai', 'gagal', 'menunggu', 'menunggu', 'menunggu', 'menunggu'], $this->states('diarize', failed: true));
        $this->assertSame(array_fill(0, 6, 'menunggu'), $this->states(null));
        $this->assertSame(array_fill(0, 6, 'menunggu'), $this->states('tahap_baru'));
    }

    public function test_semua_tahap_kontrak_terpetakan(): void
    {
        $stages = array_merge(...array_column(StageLabel::STEPS, 'stages'));
        $this->assertSame(['normalize', 'diarize', 'transcribe', 'clean', 'segment', 'extract', 'compose', 'validate'], $stages);
        $this->assertSame(['Audio', 'Pembicara', 'Transkripsi', 'Topik', 'Notula', 'Validasi'], array_column(StageLabel::steps('normalize'), 'label'));
    }
}
