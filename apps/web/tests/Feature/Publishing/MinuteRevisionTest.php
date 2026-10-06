<?php

namespace Tests\Feature\Publishing;

use App\Domain\Notulensi\Exceptions\CannotReviseMinute;
use App\Domain\Notulensi\Services\MinuteEditing;
use App\Domain\Notulensi\Services\MinutePublishing;
use App\Domain\Notulensi\Services\MinuteRevision;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Http\Controllers\MeetingDocumentController;
use App\Livewire\Dashboard\MeetingList;
use App\Livewire\Editor\NarrativeEditor;
use App\Livewire\Meetings\MeetingShow;
use App\Models\Minute;
use App\Models\PublishedDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\CreatesPublishedMeeting;
use Tests\TestCase;

/**
 * Versi revisi setelah notula final (KNF-06, siklus hidup notula SRS):
 * notula final dan PDF-nya tidak berubah, isi disalin ke versi kerja baru,
 * ditandatangani ulang, dan terbit dengan nomor dokumen baru; dokumen lama
 * tetap dapat diunduh.
 */
class MinuteRevisionTest extends TestCase
{
    use CreatesPublishedMeeting;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['sinora.verifikasi_qr' => false, 'sinora.kota_ttd' => 'Makassar']);
    }

    public function test_only_the_owner_notulis_or_an_admin_can_revise_a_final_meeting(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->publishedMeeting(['chair_user_id' => $chair->id]);

        $this->assertTrue(Gate::forUser($meeting->secretary)->allows('revise', $meeting));
        $this->assertTrue(Gate::forUser(User::factory()->role(UserRole::Admin)->create())->allows('revise', $meeting));
        $this->assertFalse(Gate::forUser($chair)->allows('revise', $meeting));
        $this->assertFalse(Gate::forUser(User::factory()->role(UserRole::Notulis)->create())->allows('revise', $meeting));

        $draft = $this->importedMeeting();
        $this->assertFalse(Gate::forUser($draft->secretary)->allows('revise', $draft));
    }

    public function test_a_revision_copies_the_final_minute_without_changing_it(): void
    {
        $meeting = $this->publishedMeeting();
        $final = $meeting->currentMinute;
        $document = PublishedDocument::query()->sole();
        $pdf = Storage::disk(MinutePublishing::DISK)->get($document->pdf_path);
        $before = $this->snapshot($final);

        $next = app(MinuteRevision::class)->start($meeting, $meeting->secretary, '  Salah ketik nama peserta.  ');

        $this->assertEquals($before, $this->snapshot($final->refresh()));
        $this->assertSame(MinuteStatus::Final, $final->status);
        $this->assertSame($pdf, Storage::disk(MinutePublishing::DISK)->get($document->pdf_path));
        $this->assertSame($document->only(['document_no', 'sha256', 'minute_id']), $document->refresh()->only(['document_no', 'sha256', 'minute_id']));

        $this->assertSame($final->version + 1, $next->version);
        $this->assertTrue($next->isEditable());
        $this->assertSame($next->id, $meeting->refresh()->current_minute_id);
        $this->assertSame(MeetingStatus::DraftReady, $meeting->status);
        $this->assertSame(
            $final->items()->pluck('lineage_id')->sort()->values()->all(),
            $next->items()->pluck('lineage_id')->sort()->values()->all(),
        );
        $this->assertSame(0, $next->signatures()->count());

        $revision = app(MinuteRevision::class)->active($meeting);
        $this->assertSame('NTL-000001', $revision['document_no'] ?? null);
        $this->assertSame('Salah ketik nama peserta.', $revision['note'] ?? null);
        $this->assertSame($meeting->secretary->name, $revision['by'] ?? null);
        $this->assertDatabaseHas('activity_log', ['event' => 'minute_revision_started', 'subject_id' => $meeting->id]);
    }

    public function test_a_revision_needs_a_final_meeting_and_starts_only_once(): void
    {
        $meeting = $this->publishedMeeting();
        app(MinuteRevision::class)->start($meeting, $meeting->secretary, 'Perbaikan pertama.');

        $this->expectException(CannotReviseMinute::class);
        app(MinuteRevision::class)->start($meeting, $meeting->secretary, 'Perbaikan kedua.');
    }

    public function test_the_revision_is_signed_again_and_published_with_a_new_number(): void
    {
        $meeting = $this->publishedMeeting();
        $old = PublishedDocument::query()->sole();
        $oldSignatures = $old->minute->signatures()->count();

        app(MinuteRevision::class)->start($meeting, $meeting->secretary, 'Salah ketik.');
        $paragraph = $this->part($meeting->refresh(), '1');
        app(MinuteEditing::class)->updateText($paragraph, 'Paragraf yang sudah diperbaiki.', $paragraph->text);
        $this->submitAndSign($meeting);
        $new = app(MinutePublishing::class)->publish($meeting->currentMinute);

        $this->assertSame('NTL-000002', $new->document_no);
        $this->assertNotSame($old->pdf_path, $new->pdf_path);
        $this->assertSame(MeetingStatus::Final, $meeting->refresh()->status);
        $this->assertSame(2, $meeting->publishedDocuments()->count());
        $this->assertSame($oldSignatures, $old->minute->signatures()->count());
        $this->assertNull(app(MinuteRevision::class)->active($meeting));

        $this->actingAs($meeting->secretary)->get(MeetingDocumentController::urlFor($meeting))
            ->assertOk()->assertDownload('Notula-NTL-000002.pdf');
        $this->actingAs($meeting->secretary)->get(MeetingDocumentController::urlFor($meeting, $old))
            ->assertOk()->assertDownload('Notula-NTL-000001.pdf');

        Livewire::actingAs($meeting->secretary)->test(MeetingShow::class, ['meeting' => $meeting])
            ->assertSee('NTL-000002')
            ->assertSee('Digantikan NTL-000002')
            ->assertSee('Buat Versi Revisi')
            ->assertDontSee('Revisi dari notula final');
        Livewire::actingAs(User::query()->findOrFail($meeting->secretary_user_id))->test(MeetingList::class)
            ->assertDontSee('Revisi');
    }

    public function test_the_old_document_stays_downloadable_during_the_revision(): void
    {
        $meeting = $this->publishedMeeting();
        app(MinuteRevision::class)->start($meeting, $meeting->secretary, 'Salah ketik.');

        $this->actingAs($meeting->secretary)->get(MeetingDocumentController::urlFor($meeting))
            ->assertOk()->assertDownload('Notula-NTL-000001.pdf');
    }

    public function test_a_document_of_another_meeting_is_not_found(): void
    {
        $meeting = $this->publishedMeeting();
        $other = $this->publishedMeeting();
        $foreign = $other->publishedDocuments()->sole();

        $this->actingAs($meeting->secretary)->get(MeetingDocumentController::urlFor($meeting, $foreign))->assertNotFound();
    }

    public function test_the_chair_cannot_create_a_revision_from_the_meeting_page(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->publishedMeeting(['chair_user_id' => $chair->id]);

        Livewire::actingAs($chair)->test(MeetingShow::class, ['meeting' => $meeting])
            ->assertSee('Dokumen terbit')
            ->assertDontSee('Buat Versi Revisi')
            ->call('buatRevisi')
            ->assertForbidden();
        $this->assertSame(MeetingStatus::Final, $meeting->refresh()->status);
    }

    public function test_the_meeting_page_creates_a_revision_with_a_required_reason(): void
    {
        $meeting = $this->publishedMeeting();
        // MeetingShow::mount() memuat `secretary:id,name` ke objek rapat yang sama; pakai objek pengguna sendiri.
        $notulis = User::query()->findOrFail($meeting->secretary_user_id);

        Livewire::actingAs($notulis)->test(MeetingShow::class, ['meeting' => $meeting])
            ->assertSee('Buat Versi Revisi')
            ->assertSee('Dokumen terbit')
            ->assertSee('Berlaku')
            ->set('alasanRevisi', '   ')
            ->call('buatRevisi')
            ->assertHasErrors(['alasanRevisi' => 'required'])
            ->set('alasanRevisi', str_repeat('a', MinuteRevision::REASON_MAX + 1))
            ->call('buatRevisi')
            ->assertHasErrors(['alasanRevisi' => 'max'])
            ->set('alasanRevisi', 'Salah ketik nama peserta.')
            ->call('buatRevisi')
            ->assertHasNoErrors()
            ->assertRedirect(route('meetings.editor', $meeting));

        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);

        Livewire::actingAs($notulis)->test(MeetingShow::class, ['meeting' => $meeting])
            ->assertSee('Revisi dari notula final NTL-000001')
            ->assertSee('Salah ketik nama peserta.')
            ->assertSee('Berlaku, sedang direvisi')
            ->assertDontSee('Buat Versi Revisi');
        Livewire::actingAs($notulis)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('Revisi dari notula final NTL-000001')
            ->assertSee('Simpan versi');
        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertSee('Revisi');
    }

    public function test_the_editor_of_a_final_minute_points_to_the_revision(): void
    {
        $meeting = $this->publishedMeeting();

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->assertSee('Notula final')
            ->assertSee('Buat versi revisi di halaman rapat');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Minute $minute): array
    {
        return [
            'minute' => DB::table('minutes')->where('id', $minute->id)->first(),
            'items' => DB::table('minute_items')->where('minute_id', $minute->id)->orderBy('id')->get()->all(),
            'signatures' => DB::table('signatures')->where('minute_id', $minute->id)->orderBy('id')->get()->all(),
        ];
    }
}
