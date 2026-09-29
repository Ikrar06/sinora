<?php

namespace Tests\Unit\Domain\Notulensi\Formatters;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Format hari, tanggal, dan waktu rapat seperti formulir dan PDF SIGAP (A6.9).
 */
class MeetingTimeFormatterTest extends TestCase
{
    public function test_hari_tanggal_follows_the_sigap_format(): void
    {
        $this->assertSame('Senin, 21 September 2026', MeetingTimeFormatter::hariTanggal(new DateTimeImmutable('2026-09-21')));
        $this->assertSame('Jumat, 2 Oktober 2026', MeetingTimeFormatter::hariTanggal(new DateTimeImmutable('2026-10-02')));
    }

    /**
     * @return array<string, array{string, ?string, string}>
     */
    public static function times(): array
    {
        return [
            'dari isian jam' => ['08:30', null, '08.30 WITA - Selesai'],
            'dari kolom time basis data' => ['13:05:00', null, '13.05 WITA - Selesai'],
            'keterangan hanya spasi' => ['09:00:00', '   ', '09.00 WITA - Selesai'],
            'keterangan dari notulis' => ['09:00:00', ' 09.00 - 12.00 WITA ', '09.00 - 12.00 WITA'],
        ];
    }

    #[DataProvider('times')]
    public function test_waktu_pelaksanaan(string $startTime, ?string $label, string $expected): void
    {
        $this->assertSame($expected, MeetingTimeFormatter::waktuPelaksanaan($startTime, $label));
    }
}
