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

    public function test_replace_in_keeps_other_text_intact(): void
    {
        $names = new SpeakerNames(['SPK_1' => 'Ani']);

        $this->assertSame('Ani dan Pembicara 10 sepakat; SPK_ tetap.', $names->replaceIn('SPK_1 dan SPK_10 sepakat; SPK_ tetap.'));
    }
}
