<?php

namespace Tests\Feature\Editor;

use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\AiJobStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Livewire\Editor\NarrativeEditor;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\MinuteItem;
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

    public function test_audio_player_is_displayed_when_playback_is_available(): void
    {
        $meeting = $this->importedMeeting();
        config(['sinora.ai_jwt_secret' => 'rahasia-uji-jwt-hs256-panjang-dan-kuat-12345', 'sinora.ai_public_url' => 'http://ai-publik.test/']);

        $meeting->aiJobs()->create([
            'external_job_id' => 'job_test_playback_01',
            'status' => AiJobStatus::Succeeded,
        ]);

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('meeting-audio-player', escape: false)
            ->assertSee('http://ai-publik.test/v1/jobs/job_test_playback_01/playback?token=', escape: false)
            ->assertDontSee('Pemutar audio belum tersedia untuk rapat ini.');
    }

    public function test_playback_url_follows_the_host_the_browser_used(): void
    {
        $meeting = $this->importedMeeting();
        config([
            'sinora.ai_jwt_secret' => 'rahasia-uji-jwt-hs256-panjang-dan-kuat-12345',
            'sinora.ai_public_url' => 'https://ai.contoh.ts.net:8443',
            'sinora.ai_public_url_by_host' => '100.64.0.10=http://100.64.0.10:8100',
        ]);
        $meeting->aiJobs()->create(['external_job_id' => 'job_test_playback_02', 'status' => AiJobStatus::Succeeded]);
        $path = route('meetings.editor', $meeting, false);

        $this->actingAs($meeting->secretary)->get('http://100.64.0.10'.$path)
            ->assertOk()
            ->assertSee('http://100.64.0.10:8100/v1/jobs/job_test_playback_02/playback?token=', escape: false);

        // Regresi a8ba13c: host yang tidak dipetakan (termasuk localhost) memakai AI_PUBLIC_URL.
        foreach (['http://localhost', 'http://100.64.0.11'] as $origin) {
            $this->actingAs($meeting->secretary)->get($origin.$path)
                ->assertOk()
                ->assertSee('https://ai.contoh.ts.net:8443/v1/jobs/job_test_playback_02/playback?token=', escape: false);
        }
    }

    public function test_audio_player_is_hidden_without_a_public_ai_url(): void
    {
        $meeting = $this->importedMeeting();
        config(['sinora.ai_jwt_secret' => 'rahasia-uji-jwt-hs256-panjang-dan-kuat-12345', 'sinora.ai_public_url' => null]);
        $meeting->aiJobs()->create(['external_job_id' => 'job_test_playback_03', 'status' => AiJobStatus::Succeeded]);

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertDontSee('/v1/jobs/job_test_playback_03/playback', escape: false)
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

    public function test_confirm_all_resolves_all_flagged_parts_at_once(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('2 bagian belum dikonfirmasi')
            ->assertSee('Konfirmasi Semua')
            ->call('confirmAll')
            ->assertDontSee('bagian belum dikonfirmasi')
            ->assertDontSee('Konfirmasi Semua')
            ->assertSee('Teks bernomor siap ditempel');

        $this->assertSame(2, Activity::query()->where('event', 'minute_item_confirmed')->count());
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

    public function test_notulis_edits_a_paragraph_with_speaker_names_shown(): void
    {
        $meeting = $this->importedMeeting();
        $paragraph = $this->part($meeting, '1');

        $component = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('Belum ada perubahan sejak versi 1')
            ->call('edit', $paragraph->id)
            ->assertSet('editingId', $paragraph->id)
            ->assertSet('draft', 'Rapat dibuka oleh Pembicara 1 yang menyampaikan dua agenda, yaitu verifikasi berkas inovasi dan pembagian tim verifikator per OPD.')
            ->assertSee('Isi paragraf');

        // Tanpa perubahan selain penggantian label, teks tersimpan tetap memuat label.
        $component->call('saveDraft');
        $this->assertStringContainsString('SPK_1', $paragraph->fresh()->text);

        $component->set('draft', '  Rapat dibuka oleh Kepala Bidang   Inovasi.  ')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertSee('Perubahan tersimpan otomatis')
            ->assertSet('editingId', $paragraph->id)
            ->call('finishEdit')
            ->assertSet('editingId', null)
            ->assertSee('Rapat dibuka oleh Kepala Bidang Inovasi.');

        $this->assertSame('Rapat dibuka oleh Kepala Bidang Inovasi.', $paragraph->fresh()->text);
        $this->assertSame(1, Activity::query()->where('event', 'minute_item_updated')->count());
    }

    public function test_empty_text_is_rejected_in_indonesian(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('edit', $this->part($meeting, '1')->id)
            ->set('draft', '   ')
            ->call('finishEdit')
            ->assertHasErrors(['draft' => 'required'])
            ->assertSee('Kolom isi wajib diisi.')
            ->assertSet('editingId', $this->part($meeting, '1')->id);
    }

    public function test_text_changed_in_another_tab_is_reported_not_overwritten(): void
    {
        $meeting = $this->importedMeeting();
        $paragraph = $this->part($meeting, '1');

        $component = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('edit', $paragraph->id);
        $paragraph->update(['text' => 'Dari tab lain.']);

        $component->set('draft', 'Dari tab ini.')
            ->call('saveDraft')
            ->assertHasErrors('draft')
            ->assertSee('Bagian ini sudah diubah di tab atau perangkat lain.');

        $this->assertSame('Dari tab lain.', $paragraph->fresh()->text);
    }

    public function test_paragraphs_are_added_removed_and_reordered(): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;

        $component = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('startNew', 'jalannya_rapat', 2)
            ->assertSee('Paragraf baru')
            // Bagian baru yang masih kosong belum disimpan.
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->set('draft', 'Paragraf tulisan notulis.')
            ->call('finishEdit')
            ->assertSee('Ditulis notulis, tanpa sumber transkrip');

        $this->assertSame('Paragraf tulisan notulis.', $minute->narrative()->where('position', 3)->sole()->text);

        $component->call('startNew', 'jalannya_rapat')->call('cancelNew')->assertSet('newSection', null);
        $this->assertSame(9, $minute->narrative()->count());

        $component->call('moveDown', $this->part($meeting, '1')->id)
            ->call('sortItem', $this->part($meeting, '8')->id, 0)
            ->call('delete', $this->part($meeting, '7')->id)
            ->call('delete', $this->part($meeting, 'I4')->id)
            ->assertDontSee('bagian belum dikonfirmasi')
            ->assertSee('Teks bernomor siap ditempel');

        $this->assertSame(['8', '2', '1', null, '3', '4', '5', '6'], $minute->narrative()->pluck('origin_key')->all());
    }

    public function test_follow_up_items_get_an_assignee_and_due_date(): void
    {
        $meeting = $this->importedMeeting();
        $item = $this->part($meeting, 'I9');

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('edit', $item->id)
            ->assertSet('draftAssignee', 'Staf Verifikasi')
            ->assertSee('Tenggat')
            ->set('draftDueDate', '9 Oktober')
            ->call('finishEdit')
            ->assertHasErrors(['draftDueDate' => 'date_format'])
            ->set('draftAssignee', 'Sekretariat')
            ->set('draftDueDate', '2026-10-09')
            ->call('finishEdit')
            ->assertHasNoErrors()
            ->assertSee('Penanggung jawab: Sekretariat')
            ->assertSee('Tenggat: Jumat, 9 Oktober 2026');

        $this->assertSame('Sekretariat', $item->fresh()->assignee);
    }

    public function test_save_version_freezes_the_working_copy(): void
    {
        $meeting = $this->importedMeeting();

        $component = Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('saveVersion');
        $this->assertSame(2, $meeting->minutes()->count());

        $component->call('edit', $this->part($meeting, '1')->id)
            ->set('draft', 'Teks yang disunting.')
            ->set('versionNote', 'Setelah dicek dengan rekaman')
            // Isian yang terbuka disimpan dulu, lalu ditutup.
            ->call('saveVersion')
            ->assertSet('editingId', null)
            ->assertSet('versionNote', '')
            ->assertSee('Versi kerja 3')
            ->assertSee('Setelah dicek dengan rekaman');

        $this->assertSame(3, $meeting->minutes()->count());
        $this->assertSame('Teks yang disunting.', $meeting->minutes()->where('version', 2)->sole()->items()->where('origin_key', '1')->sole()->text);
        $this->assertSame('Teks yang disunting.', $this->part($meeting->fresh(), '1')->text);
    }

    public function test_header_and_history_refer_to_the_latest_saved_version(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('edit', $this->part($meeting, '1')->id)
            ->set('draft', 'Teks yang disunting.')
            ->set('versionNote', 'Diperiksa notulis')
            ->call('saveVersion')
            ->assertSee('Versi kerja 3')
            ->assertSee('Belum ada perubahan sejak versi 2')
            ->assertSeeInOrder(['Versi 2', 'Diperiksa notulis', 'Versi 1', AiResultImporter::AI_DRAFT_NOTE]);
    }

    public function test_chair_cannot_edit(): void
    {
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->importedMeeting(['chair_user_id' => $pimpinan->id]);
        $paragraph = $this->part($meeting, '1');

        $this->actingAs($pimpinan)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertDontSee('Simpan versi')
            ->assertDontSee('wire:click="edit(', escape: false)
            ->assertDontSee('wire:sort', escape: false);

        foreach ([['edit', $paragraph->id], ['delete', $paragraph->id], ['moveDown', $paragraph->id], ['startNew', 'jalannya_rapat'], ['saveVersion']] as $call) {
            Livewire::actingAs($pimpinan)->test(NarrativeEditor::class, ['meeting' => $meeting])
                ->call(...$call)
                ->assertForbidden();
        }

        $this->assertSame(8, $meeting->currentMinute->narrative()->count());
    }

    public function test_editing_is_rejected_on_a_saved_version(): void
    {
        $meeting = $this->importedMeeting();
        $meeting->currentMinute->update(['saved_at' => now()]);

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertDontSee('wire:click="edit(', escape: false)
            ->call('edit', $this->part($meeting, '1')->id)
            ->assertForbidden();
    }

    public function test_minutes_imported_before_versioning_edit_as_version_1(): void
    {
        $meeting = Meeting::factory()->create();
        $minute = Minute::factory()->for($meeting)->create(['version' => 1]);
        $meeting->update(['current_minute_id' => $minute->id]);
        MinuteItem::factory()->for($minute)->create(['position' => 1, 'text' => 'Paragraf lama.']);

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('Versi kerja 1')
            ->assertSee('Belum ada perubahan')
            ->assertDontSee('sejak versi 0')
            ->assertSee('Riwayat versi (0 tersimpan)');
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
