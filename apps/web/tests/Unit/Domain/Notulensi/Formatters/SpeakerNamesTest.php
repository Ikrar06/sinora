<?php

namespace Tests\Unit\Domain\Notulensi\Formatters;

use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Models\Speaker;
use Tests\TestCase;

/**
 * Nama tampilan label pembicara (A6.4): hasil pemetaan atau "Pembicara n".
 */
class SpeakerNamesTest extends TestCase
{
    public function test_mapped_names_win_and_unmapped_labels_fall_back(): void
    {
        $names = SpeakerNames::fromSpeakers([
            new Speaker(['label' => 'SPK_1', 'name' => ' Kepala Bidang ']),
            new Speaker(['label' => 'SPK_2', 'name' => '   ']),
            new Speaker(['label' => 'SPK_3', 'name' => null]),
        ]);

        $this->assertSame('Kepala Bidang', $names->nameFor('SPK_1'));
        $this->assertSame('Pembicara 2', $names->nameFor('SPK_2'));
        $this->assertSame('Pembicara 3', $names->nameFor('SPK_3'));
        $this->assertSame('Pembicara 12', $names->nameFor('SPK_12'));
        $this->assertSame('Pembicara tidak dikenali', $names->nameFor(null));
    }

    public function test_narrative_uses_the_title_when_filled_and_transcript_shows_both(): void
    {
        $names = SpeakerNames::fromSpeakers([
            $this->speaker(1, 'SPK_1', name: 'Andi Saputra', title: 'Kepala Brida'),
            $this->speaker(2, 'SPK_2', name: 'Rina', title: '  '),
            $this->speaker(3, 'SPK_3', name: null, title: 'Sekretaris'),
        ]);

        $this->assertSame('Kepala Brida', $names->nameFor('SPK_1'));
        $this->assertSame('Andi Saputra (Kepala Brida)', $names->fullNameFor('SPK_1'));
        $this->assertSame('Rina', $names->nameFor('SPK_2'));
        $this->assertSame('Rina', $names->fullNameFor('SPK_2'));
        // Jabatan tanpa nama belum dianggap terpetakan.
        $this->assertSame('Pembicara 3', $names->nameFor('SPK_3'));
        $this->assertSame('Pembicara 3', $names->fullNameFor('SPK_3'));
        $this->assertSame('Pembicara tidak dikenali', $names->fullNameFor(null));
        $this->assertSame('Kepala Brida membuka rapat; Rina mencatat.', $names->replaceIn('SPK_1 membuka rapat; SPK_2 mencatat.'));
    }

    public function test_merged_labels_follow_their_target_including_chains_and_cycles(): void
    {
        $names = SpeakerNames::fromSpeakers([
            $this->speaker(1, 'SPK_1', name: 'Andi Saputra', title: 'Kepala Brida'),
            $this->speaker(2, 'SPK_2', mergedInto: 1),
            $this->speaker(3, 'SPK_3', mergedInto: 2),
            $this->speaker(4, 'SPK_4', name: 'Rina', mergedInto: 5),
            $this->speaker(5, 'SPK_5'),
            $this->speaker(6, 'SPK_6', mergedInto: 7),
            $this->speaker(7, 'SPK_7', mergedInto: 6),
            $this->speaker(8, 'SPK_8', mergedInto: 99),
        ]);

        $this->assertSame('Kepala Brida', $names->nameFor('SPK_2'));
        $this->assertSame('Andi Saputra (Kepala Brida)', $names->fullNameFor('SPK_3'));
        // Tujuan yang belum dipetakan: memakai label tujuan, bukan nama lama label asal.
        $this->assertSame('Pembicara 5', $names->nameFor('SPK_4'));
        // Putaran dan tujuan yang tidak ada tidak membuat galat.
        $this->assertContains($names->nameFor('SPK_6'), ['Pembicara 6', 'Pembicara 7']);
        $this->assertSame('Pembicara 8', $names->nameFor('SPK_8'));
    }

    public function test_replace_in_keeps_other_text_intact(): void
    {
        $names = new SpeakerNames(['SPK_1' => 'Ani']);

        $this->assertSame('Ani dan Pembicara 10 sepakat; SPK_ tetap.', $names->replaceIn('SPK_1 dan SPK_10 sepakat; SPK_ tetap.'));
    }

    private function speaker(int $id, string $label, ?string $name = null, ?string $title = null, ?int $mergedInto = null): Speaker
    {
        return (new Speaker)->forceFill(['id' => $id, 'label' => $label, 'name' => $name, 'title' => $title, 'merged_into_id' => $mergedInto]);
    }
}
