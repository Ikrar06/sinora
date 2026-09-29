<?php

namespace Tests\Feature\Editor;

use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Livewire\Editor\NarrativeEditor;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Editor Jalannya Rapat v0 (UC-07, A6.4): tampilan, konfirmasi bagian bertanda
 * (KF-11), kunci KNF-21, dan Salin Teks (KF-24).
 */
class NarrativeEditorTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_editor_shows_numbered_paragraphs_details_and_transcript(): void
    {
        $meeting = $this->importedMeeting();

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSeeInOrder([
                '1.', 'Rapat dibuka oleh Pembicara 1 yang menyampaikan dua agenda',
                '4.', 'Pembicara 1 menyampaikan bahwa berkas yang masuk berjumlah 174',
                '8.', 'Rapat ditutup oleh Pembicara 1',
            ])
            ->assertDontSee('SPK_')
            // Chip waktu dan data sorotan paragraf 4 (segmen bukti 13, 14, 15, 17, 18).
            ->assertSee('00:05')
            ->assertSee('[13,14,15,17,18]', escape: false)
            // Tab Rincian.
            ->assertSeeInOrder(['Pokok Pembahasan', 'Keputusan', 'Tindak Lanjut'])
            ->assertSee('Penanggung jawab: Tim Verifikator')
            ->assertSee('Tenggat: Jumat, 25 September 2026')
            // Transkrip.
            ->assertSee('id="segmen-28"', escape: false)
            ->assertSee('Baik, assalamualaikum. Kita mulai saja rapatnya.')
            ->assertSee('Pemutar audio belum tersedia untuk rapat ini.');
    }

    public function test_flagged_parts_lock_sigap_text_until_confirmed(): void
    {
        $meeting = $this->importedMeeting();

        $component = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('2 bagian belum dikonfirmasi')
            ->assertSee('Perlu ditinjau: Isi tidak didukung transkrip')
            ->assertSee('Perlu ditinjau: Kutipan sumber tidak ditemukan di transkrip')
            ->assertDontSee('x-ref="sigapText"', escape: false)
            ->call('confirm', $this->part($meeting, '7')->id)
            ->assertSee('1 bagian belum dikonfirmasi')
            ->call('confirm', $this->part($meeting, 'I4')->id)
            ->assertDontSee('bagian belum dikonfirmasi')
            ->assertSee('Teks bernomor siap ditempel')
            ->assertSee('1. Rapat dibuka oleh Pembicara 1 yang menyampaikan dua agenda')
            ->assertSee('Dikonfirmasi oleh '.$meeting->secretary->name);

        $this->assertSame(2, Activity::query()->where('event', 'minute_item_confirmed')->count());

        $component->call('unconfirm', $this->part($meeting, 'I4')->id)
            ->assertSee('1 bagian belum dikonfirmasi')
            ->assertDontSee('x-ref="sigapText"', escape: false);
    }

    public function test_copy_is_logged_only_when_unlocked(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('recordCopy')
            ->assertForbidden();
        $this->assertSame(0, Activity::query()->where('event', 'minute_text_copied')->count());

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('confirm', $this->part($meeting, '7')->id)
            ->call('confirm', $this->part($meeting, 'I4')->id)
            ->call('recordCopy')
            ->assertOk();

        $log = Activity::query()->where('event', 'minute_text_copied')->sole();
        $this->assertTrue($log->subject->is($meeting));
    }

    public function test_chair_reads_the_editor_without_actions(): void
    {
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->importedMeeting(['chair_user_id' => $pimpinan->id]);

        $this->actingAs($pimpinan)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('2 bagian belum dikonfirmasi')
            ->assertDontSee('wire:click="confirm(', escape: false);

        Livewire::actingAs($pimpinan)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('confirm', $this->part($meeting, '7')->id)
            ->assertForbidden();

        $this->assertNull($this->part($meeting, '7')->confirmed_at);
    }

    public function test_other_notulis_cannot_open_the_editor(): void
    {
        $meeting = $this->importedMeeting();

        $this->actingAs(User::factory()->create())->get(route('meetings.editor', $meeting))->assertForbidden();
    }

    public function test_actions_are_rejected_once_the_minute_is_not_a_draft(): void
    {
        $meeting = $this->importedMeeting();
        $meeting->currentMinute->update(['status' => MinuteStatus::AwaitingSignature]);

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertDontSee('wire:click="confirm(', escape: false)
            ->call('confirm', $this->part($meeting, '7')->id)
            ->assertForbidden();
    }

    public function test_parts_of_another_meeting_cannot_be_confirmed(): void
    {
        $meeting = $this->importedMeeting();
        $other = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('confirm', $this->part($other, '7')->id)
            ->assertNotFound();

        $this->assertNull($this->part($other, '7')->confirmed_at);
    }

    public function test_editor_without_a_draft_explains_why(): void
    {
        $meeting = Meeting::factory()->create();

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('Draf notula belum tersedia');
    }

    public function test_meeting_page_links_to_the_editor_once_a_draft_exists(): void
    {
        $withDraft = $this->importedMeeting();
        $withoutDraft = Meeting::factory()->create();

        $this->actingAs($withDraft->secretary)->get(route('meetings.show', $withDraft))
            ->assertSee('Buka Editor Notula')
            ->assertSee(route('meetings.editor', $withDraft), escape: false);
        $this->actingAs($withoutDraft->secretary)->get(route('meetings.show', $withoutDraft))
            ->assertDontSee('Buka Editor Notula');
    }
}
