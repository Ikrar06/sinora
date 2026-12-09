<?php

namespace Tests\Feature\Editor;

use App\Livewire\Editor\NarrativeEditor;
use App\Livewire\Editor\TranscriptPanel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Bilah alat editor: kemajuan tinjauan, lompat ke bagian bertanda, dan tombol yang terkunci (KF-11, KNF-21).
 */
class BilahAlatEditorTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_toolbar_shows_review_progress_and_marks_flagged_cards(): void
    {
        $meeting = $this->importedMeeting();

        $html = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('2 bagian belum dikonfirmasi')
            ->assertSee('0 dari 2 bagian bertanda sudah ditinjau')
            ->assertSee('Berikutnya')
            ->assertSee('Dikunci sampai semua bagian bertanda dikonfirmasi atau dihapus')
            ->assertDontSee('wire:click="submitForSignature"', escape: false)
            ->html();

        $this->assertSame(2, preg_match_all('/\sdata-perlu-tinjau[\s>]/', $html));
        // Salin Teks terkunci tidak memuat teks SIGAP di halaman.
        $this->assertStringNotContainsString('x-ref="sigapText"', $html);
    }

    public function test_after_confirm_all_toolbar_unlocks_copy_and_submit(): void
    {
        $meeting = $this->importedMeeting();

        $html = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('confirmAll')
            ->assertSee('Semua 2 bagian bertanda sudah ditinjau')
            ->assertSee('x-ref="sigapText"', escape: false)
            ->assertSee('wire:click="submitForSignature"', escape: false)
            ->assertSee('Riwayat versi')
            ->html();

        $this->assertSame(0, preg_match_all('/\sdata-perlu-tinjau[\s>]/', $html));
    }

    public function test_cards_can_be_edited_by_double_click(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('x-on:dblclick="$wire.edit(', escape: false)
            ->assertSee('Klik dua kali untuk menyunting');
    }

    public function test_transcript_column_sticks_beside_page_scrolled_narrative(): void
    {
        $meeting = $this->importedMeeting();

        $html = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])->html();

        // Kolom kanan menempel di bawah bilah alat setinggi jendela; narasi tidak punya gulir sendiri.
        $this->assertStringContainsString('lg:sticky lg:top-[calc(var(--tinggi-bilah,5rem)+1rem)]', $html);
        $this->assertStringContainsString("setProperty('--tinggi-bilah'", $html);
        $this->assertStringNotContainsString('calc(100vh - 140px)', $html);
    }

    public function test_transcript_scrolls_inside_its_box_only(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(TranscriptPanel::class, ['meeting' => $meeting])
            ->assertSee('gulirKe(el, posisi)', escape: false)
            ->assertDontSee('scrollIntoView', escape: false);
    }
}
