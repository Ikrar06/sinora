<?php

namespace Tests\Unit\Domain\Notulensi\Formatters;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use DateTimeImmutable;
use DateTimeZone;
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

    public function test_offset_shows_position_in_the_recording(): void
    {
        $this->assertSame('00:00', MeetingTimeFormatter::offset(0));
        $this->assertSame('00:05', MeetingTimeFormatter::offset(5999));
        $this->assertSame('02:40', MeetingTimeFormatter::offset(160000));
        $this->assertSame('1:02:05', MeetingTimeFormatter::offset(3725000));
        $this->assertSame('00:00', MeetingTimeFormatter::offset(-1000));
    }

    public function test_stempel_is_shown_in_makassar_time(): void
    {
        $utc = new DateTimeImmutable('2026-09-29 05:05:00', new DateTimeZone('UTC'));

        $this->assertSame('29 September 2026, 13.05 WITA', MeetingTimeFormatter::stempel($utc));
    }

    public function test_jam_is_shown_in_makassar_time_with_seconds(): void
    {
        $utc = new DateTimeImmutable('2026-09-29 16:05:09', new DateTimeZone('UTC'));

        $this->assertSame('00.05.09 WITA', MeetingTimeFormatter::jam($utc));
    }
}
