<?php

namespace Tests\Unit\Domain\Notulensi\Formatters;

use App\Domain\Notulensi\Formatters\SigapTextFormatter;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use PHPUnit\Framework\TestCase;

/**
 * Teks Salin Teks untuk kolom Jalannya Rapat SIGAP (KF-24, A6.5).
 */
class SigapTextFormatterTest extends TestCase
{
    public function test_paragraphs_become_numbered_lines_with_speaker_names(): void
    {
        $text = SigapTextFormatter::format(
            ['Rapat dibuka oleh SPK_1.', 'SPK_2 menanyakan jadwal verifikasi.'],
            new SpeakerNames(['SPK_1' => 'Kepala Bidang']),
        );

        $this->assertSame("1. Rapat dibuka oleh Kepala Bidang.\n2. Pembicara 2 menanyakan jadwal verifikasi.", $text);
    }

    public function test_whitespace_is_tidied_and_empty_paragraphs_do_not_break_numbering(): void
    {
        $text = SigapTextFormatter::format(["  Baris\ndalam\t paragraf\u{00A0}ini  ", " \n ", 'Paragraf kedua.']);

        $this->assertSame("1. Baris dalam paragraf ini\n2. Paragraf kedua.", $text);
    }

    public function test_special_characters_are_kept_as_plain_text(): void
    {
        $paragraph = 'Tanda "kutip", \'tunggal\', & ampersan, <10 berkas>, 50%, dan 👍.';

        $this->assertSame('1. '.$paragraph, SigapTextFormatter::format([$paragraph]));
    }

    public function test_labels_are_replaced_whole(): void
    {
        $text = SigapTextFormatter::format(['SPK_10 menjawab SPK_1.'], new SpeakerNames(['SPK_1' => 'Ani']));

        $this->assertSame('1. Pembicara 10 menjawab Ani.', $text);
    }

    public function test_unnumbered_form_separates_paragraphs_with_a_blank_line(): void
    {
        $text = SigapTextFormatter::format(['Paragraf satu.', 'Paragraf dua.'], numbered: false);

        $this->assertSame("Paragraf satu.\n\nParagraf dua.", $text);
    }

    public function test_no_paragraphs_give_empty_text(): void
    {
        $this->assertSame('', SigapTextFormatter::format([]));
    }
}
