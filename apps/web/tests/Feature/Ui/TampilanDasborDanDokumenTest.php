<?php

namespace Tests\Feature\Ui;

use App\Enums\MeetingStatus;
use App\Livewire\Dashboard\MeetingList;
use App\Livewire\Signing\SignMinute;
use App\Models\Meeting;
use App\Models\PublishedDocument;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesPublishedMeeting;
use Tests\TestCase;

/**
 * Poles tampilan untuk demo: kartu ringkasan dasbor, keterangan baris rapat, dan kartu dokumen terbit.
 */
class TampilanDasborDanDokumenTest extends TestCase
{
    use CreatesPublishedMeeting;
    use RefreshDatabase;

    public function test_summary_cards_show_this_month_and_processed_recording_time(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $notulis = User::factory()->create();
        $bulanIni = Meeting::factory()->for($notulis, 'secretary')->create(['date' => '2026-12-08', 'status' => MeetingStatus::DraftReady]);
        Meeting::factory()->for($notulis, 'secretary')->create(['date' => '2026-11-20', 'status' => MeetingStatus::Final]);
        Recording::factory()->for($bulanIni)->create(['duration_ms' => 2 * 3600_000 + 5 * 60_000]);
        // Rekaman rapat orang lain tidak ikut dihitung.
        Recording::factory()->for(Meeting::factory())->create(['duration_ms' => 3600_000]);

        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertViewHas('thisMonth', 1)
            ->assertViewHas('recordedMs', 2 * 3600_000 + 5 * 60_000)
            ->assertSee('Rapat bulan ini')
            ->assertSee('2 jam 5 menit')
            ->assertSee('rekaman rapat diolah AI')
            ->assertSee('Menunggu tanda tangan');
    }

    public function test_summary_card_filters_the_list(): void
    {
        $notulis = User::factory()->create();
        Meeting::factory()->for($notulis, 'secretary')->create(['title' => 'Rapat Sudah Final', 'status' => MeetingStatus::Final]);
        Meeting::factory()->for($notulis, 'secretary')->create(['title' => 'Rapat Masih Draf', 'status' => MeetingStatus::DraftReady]);

        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->call('saring', MeetingStatus::Final->value)
            ->assertSee('Rapat Sudah Final')
            ->assertDontSee('Rapat Masih Draf');
    }

    public function test_missing_chair_is_shown_as_not_filled_and_empty_list_offers_create(): void
    {
        $notulis = User::factory()->create();
        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertSee('Belum ada rapat. Pilih Buat Notula Baru untuk memulai.')
            ->assertSee(route('meetings.create'), escape: false);

        Meeting::factory()->for($notulis, 'secretary')->create(['chair_name' => null]);
        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertSee('Pimpinan belum diisi');
    }

    public function test_final_document_card_shows_verification_details_and_signers(): void
    {
        Storage::fake('local');
        $meeting = $this->publishedMeeting();
        $document = PublishedDocument::query()->where('meeting_id', $meeting->id)->sole();
        $document->update(['verification_code' => 'ABCDEFGHJK']);

        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Notula final telah terbit')
            ->assertSee($document->document_no)
            ->assertSee('ABCDEFGHJK')
            ->assertSee($document->sha256)
            ->assertSee(route('verify.show', ['code' => 'ABCDEFGHJK']), escape: false)
            ->assertSee('Penanda tangan')
            ->assertSee($meeting->secretary->name)
            ->assertSee('Tanda tangan '.$meeting->secretary->name, escape: false);
    }
}
