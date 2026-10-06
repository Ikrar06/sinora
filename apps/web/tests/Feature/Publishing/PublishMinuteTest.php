<?php

namespace Tests\Feature\Publishing;

use App\Domain\Notulensi\Events\MinuteSignaturesCompleted;
use App\Domain\Notulensi\Pdf\NotulaPdfDataFactory;
use App\Domain\Notulensi\Pdf\PdfRenderer;
use App\Domain\Notulensi\Schema\ContractSchemas;
use App\Domain\Notulensi\Services\MinutePublishing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Domain\Notulensi\Services\MinuteSigning;
use App\Domain\Notulensi\Signing\SignatureImage;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Http\Controllers\MeetingDocumentController;
use App\Jobs\PublishMinute;
use App\Listeners\QueueMinutePublication;
use App\Livewire\Editor\NarrativeEditor;
use App\Livewire\Signing\SignMinute;
use App\Models\Meeting;
use App\Models\PublishedDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\Support\SignaturePng;
use Tests\TestCase;

/**
 * Penerbitan PDF notula final (UC-09, KF-15, KF-16, A6.8): data PDF sesuai
 * kontrak, render DomPDF dengan templat C, SHA-256, nomor dokumen, kode
 * verifikasi bila QR aktif, status Final, coba ulang, dan unduh lewat signed
 * URL (KNF-04).
 */
class PublishMinuteTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['sinora.verifikasi_qr' => false, 'sinora.kota_ttd' => 'Makassar']);
    }

    public function test_completed_signatures_queue_the_publication(): void
    {
        Event::fake();

        Event::assertListening(MinuteSignaturesCompleted::class, QueueMinutePublication::class);

        Queue::fake();
        (new QueueMinutePublication)->handle(new MinuteSignaturesCompleted($this->importedMeeting()->currentMinute));
        Queue::assertPushed(PublishMinute::class);
    }

    public function test_pdf_data_follows_the_contract_with_speaker_names_and_signatures(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Rina Wulandari', 'jabatan' => 'Kepala Brida', 'nip' => '197001012000031001']);
        $meeting = $this->signedMeeting(['require_chair_signature' => true, 'chair_user_id' => $chair->id, 'chair_name' => 'Kepala BRIDA Kota Makassar']);
        $meeting->speakers()->where('label', 'SPK_1')->update(['name' => 'Andi Saputra', 'title' => 'Kepala Bidang Inovasi']);

        $data = NotulaPdfDataFactory::fromMinute($meeting->currentMinute, 'NTL-000042', null, now());
        $json = json_decode((string) json_encode($data));

        $this->assertSame([], app(ContractSchemas::class)->errors('notula_pdf_data.schema.json', $json));
        $this->assertCount(8, $data->jalannya_rapat);
        $this->assertStringStartsWith('Rapat dibuka oleh Kepala Bidang Inovasi yang menyampaikan', $data->jalannya_rapat[0]);
        $this->assertStringNotContainsString('SPK_', implode(' ', $data->jalannya_rapat));
        $this->assertCount(3, (array) $data->tindak_lanjut);
        $this->assertSame('Kepala BRIDA Kota Makassar', $data->rapat['pimpinan']);
        $this->assertSame(['notulis', 'pimpinan'], array_column($data->tanda_tangan, 'peran'));
        $this->assertSame(['Notulis Kegiatan,', 'Pimpinan Rapat,'], array_column($data->tanda_tangan, 'label'));
        $this->assertSame('197001012000031001', $data->tanda_tangan[1]['nip']);
        $this->assertSame(SignaturePng::dataUri(), $data->tanda_tangan[0]['gambar_data_uri']);
        $this->assertNull($data->verifikasi);
        $this->assertSame('NTL-000042', $data->meta['id_dokumen']);
        $this->assertSame($meeting->currentMinute->version, $data->meta['versi']);
        $this->assertStringStartsWith('Makassar, ', $data->tempat_tanggal_ttd);
    }

    public function test_publishing_renders_the_pdf_stores_its_hash_and_finalizes_the_minute(): void
    {
        $meeting = $this->signedMeeting();
        $minute = $meeting->currentMinute;

        (new PublishMinute($minute->id))->handle(app(MinutePublishing::class));

        $document = PublishedDocument::query()->sole();
        $bytes = (string) Storage::disk('local')->get($document->pdf_path);
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertSame(hash('sha256', $bytes), $document->sha256);
        $this->assertSame('NTL-000001', $document->document_no);
        $this->assertSame('pdf/'.$meeting->id.'/v'.$minute->version.'.pdf', $document->pdf_path);
        // QR tidak aktif: tidak ada kode verifikasi (A4).
        $this->assertNull($document->verification_code);

        $this->assertSame(MinuteStatus::Final, $minute->refresh()->status);
        $this->assertSame(MeetingStatus::Final, $meeting->refresh()->status);
        $this->assertSame('minute_published', Activity::query()->latest('id')->value('event'));

        // Idempoten: dijalankan ulang tidak membuat dokumen baru.
        (new PublishMinute($minute->id))->handle(app(MinutePublishing::class));
        app(MinutePublishing::class)->publish($minute->refresh());
        $this->assertSame(1, PublishedDocument::query()->count());

        // Nomor dokumen berikutnya berurutan.
        $other = $this->signedMeeting();
        app(MinutePublishing::class)->publish($other->currentMinute);
        $this->assertSame('NTL-000002', PublishedDocument::query()->latest('id')->value('document_no'));
    }

    public function test_final_minutes_are_locked(): void
    {
        $meeting = $this->publishedMeeting();
        $paragraph = $this->part($meeting, '1');

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('edit', $paragraph->id)
            ->assertForbidden();
        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Notula final telah terbit')
            ->assertSee('NTL-000001')
            ->assertDontSee('Tarik pengajuan')
            ->call('withdraw')
            ->assertForbidden();

        $this->actingAs($meeting->secretary)->get(route('meetings.edit', $meeting))->assertForbidden();
        $this->actingAs($meeting->secretary)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('Unduh PDF');
    }

    public function test_qr_verification_adds_a_code_and_a_png_qr_when_enabled(): void
    {
        config(['sinora.verifikasi_qr' => true, 'app.url' => 'https://sinora.contoh.go.id']);
        $meeting = $this->signedMeeting();

        app(MinutePublishing::class)->publish($meeting->currentMinute);

        $code = PublishedDocument::query()->sole()->verification_code;
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}$/', (string) $code);

        $data = NotulaPdfDataFactory::fromMinute($meeting->refresh()->currentMinute, 'NTL-000001', (string) $code, now());
        $this->assertSame('https://sinora.contoh.go.id/v/'.$code, $data->verifikasi['url'] ?? null);
        $png = SignatureImage::fromDataUri((string) ($data->verifikasi['qr_png_data_uri'] ?? ''));
        $this->assertNotSame('', $png->bytes);
    }

    public function test_a_withdrawn_submission_is_not_published(): void
    {
        $meeting = $this->signedMeeting();
        $minuteId = $meeting->current_minute_id;
        app(MinuteSigning::class)->withdraw($meeting, $meeting->secretary);

        (new PublishMinute($minuteId))->handle(app(MinutePublishing::class));

        $this->assertSame(0, PublishedDocument::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('pdf'));
    }

    public function test_a_failed_publication_is_shown_and_can_be_retried(): void
    {
        $meeting = $this->signedMeeting();
        $minute = $meeting->currentMinute;
        $this->app->bind(PdfRenderer::class, fn () => new class implements PdfRenderer
        {
            public function render($data): string
            {
                throw new RuntimeException('DomPDF kehabisan memori.');
            }
        });

        $job = new PublishMinute($minute->id);
        try {
            $job->handle(app(MinutePublishing::class));
            $this->fail('Galat render seharusnya dilempar agar job dicoba ulang.');
        } catch (RuntimeException) {
            $job->failed(new RuntimeException('DomPDF kehabisan memori.'));
        }

        $this->assertSame(MinuteStatus::AwaitingSignature, $minute->refresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles('pdf'));

        Queue::fake();
        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Penerbitan PDF gagal')
            ->assertSee('PDF notula gagal dibentuk karena galat internal.')
            ->assertDontSee('kehabisan memori')
            ->call('republish')
            ->assertDontSee('Penerbitan PDF gagal')
            ->assertSee('PDF notula sedang diterbitkan');
        Queue::assertPushed(PublishMinute::class, fn (PublishMinute $job): bool => $job->minuteId === $minute->id);

        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting->update(['chair_user_id' => $chair->id]);
        Livewire::actingAs($chair)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('republish')
            ->assertForbidden();
    }

    public function test_the_pdf_is_downloaded_only_through_a_fresh_signed_url(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->publishedMeeting(['chair_user_id' => $chair->id]);
        $url = MeetingDocumentController::urlFor($meeting);

        $this->actingAs($meeting->secretary)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('Notula-NTL-000001.pdf');
        $this->actingAs($chair)->get($url)->assertOk();

        $this->actingAs($meeting->secretary)->get(route('meetings.document', $meeting))->assertForbidden();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->travel(MeetingDocumentController::TTL_MINUTES + 1)->minutes();
        $this->actingAs($meeting->secretary)->get($url)->assertForbidden();
    }

    public function test_download_is_not_found_before_the_minute_is_final(): void
    {
        $meeting = $this->signedMeeting();

        $this->actingAs($meeting->secretary)->get(MeetingDocumentController::urlFor($meeting))->assertNotFound();
        $this->actingAs($meeting->secretary)->get(route('meetings.show', $meeting))->assertDontSee('Unduh PDF');
    }

    /**
     * Rapat fixture yang diajukan dan ditandatangani lengkap, tanpa diterbitkan.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function signedMeeting(array $attributes = []): Meeting
    {
        Event::fakeFor(function () use (&$meeting, $attributes): void {
            $meeting = $this->importedMeeting($attributes);
            app(MinuteReview::class)->confirmAll($meeting->currentMinute, $meeting->secretary);
            $signing = app(MinuteSigning::class);
            $signing->submit($meeting, $meeting->secretary);

            foreach (MinuteSigning::requiredRoles($meeting) as $role) {
                $signer = MinuteSigning::signerFor($meeting, $role);
                $signing->sign($meeting, $role, $signer, SignatureImage::fromDataUri(SignaturePng::dataUri()), $signer);
            }
        }, [MinuteSignaturesCompleted::class]);

        /** @var Meeting $meeting */
        return $meeting->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function publishedMeeting(array $attributes = []): Meeting
    {
        $meeting = $this->signedMeeting($attributes);
        app(MinutePublishing::class)->publish($meeting->currentMinute);

        return $meeting->refresh();
    }
}
