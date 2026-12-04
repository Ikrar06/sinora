<?php

namespace Tests\Unit;

use App\Domain\Notulensi\Formatters\WordDiff;
use PHPUnit\Framework\TestCase;

class WordDiffTest extends TestCase
{
    public function test_identical_text_is_one_same_part(): void
    {
        $this->assertSame([['op' => 'same', 'text' => 'Rapat dibuka.']], WordDiff::between('Rapat dibuka.', 'Rapat dibuka.'));
        $this->assertSame([], WordDiff::between('', ''));
    }

    public function test_changed_word_is_marked_and_text_rebuilds_exactly(): void
    {
        $old = 'Berkas yang masuk berjumlah 174 berkas.';
        $new = 'Berkas yang masuk berjumlah 175 berkas inovasi.';
        $parts = WordDiff::between($old, $new);

        $this->assertContains(['op' => 'del', 'text' => '174'], $parts);
        $this->assertContains(['op' => 'ins', 'text' => '175'], $parts);
        $this->assertSame($old, implode('', array_column(array_filter($parts, fn ($p) => $p['op'] !== 'ins'), 'text')));
        $this->assertSame($new, implode('', array_column(array_filter($parts, fn ($p) => $p['op'] !== 'del'), 'text')));
    }

    public function test_very_long_text_falls_back_to_whole_replacement(): void
    {
        $old = str_repeat('kata ', 1500);
        $new = str_repeat('lain ', 1500);

        $this->assertSame([['op' => 'del', 'text' => $old], ['op' => 'ins', 'text' => $new]], WordDiff::between($old, $new));
    }
}
