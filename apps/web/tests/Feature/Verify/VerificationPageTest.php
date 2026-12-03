<?php

namespace Tests\Feature\Verify;

use App\Domain\Notulensi\Services\MinutePublishing;
use App\Models\Meeting;
use App\Models\PublishedDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesPublishedMeeting;
use Tests\TestCase;

/**
 * Halaman verifikasi publik (UC-10, KF-16, C8): kode valid, kode salah,
 * PDF cocok, PDF diubah satu byte. Isi notula tidak pernah ditampilkan.
 */
class VerificationPageTest extends TestCase
{
    use CreatesPublishedMeeting;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['sinora.verifikasi_qr' => true, 'sinora.kota_ttd' => 'Makassar']);
    }

    public function test_kode_valid_menampilkan_metadata_tanpa_login(): void
    {
        [$meeting, $document] = $this->published();
        $narasi = (string) $meeting->currentMinute->items()->value('text');

        $this->get('/v/'.$document->verification_code)
            ->assertOk()
            ->assertSee('Dokumen terdaftar')
            ->assertSee($meeting->title)
            ->assertSee($document->document_no)
            ->assertSee($meeting->secretary->name)
            ->assertDontSee($narasi);
    }

    public function test_kode_huruf_kecil_tetap_dikenali(): void
    {
        [, $document] = $this->published();

        $this->get('/v/'.strtolower((string) $document->verification_code))
            ->assertOk()
            ->assertSee($document->document_no);
    }

    public function test_kode_salah_menampilkan_dokumen_tidak_terdaftar(): void
    {
        $this->published();

        $this->get('/v/ZZZZZZZZZZ')->assertNotFound()->assertSee('Dokumen tidak terdaftar');
        $this->get('/v/bukan-kode')->assertNotFound()->assertSee('Dokumen tidak terdaftar');
    }

    public function test_pdf_yang_sama_dinyatakan_asli(): void
    {
        [, $document] = $this->published();
        $bytes = (string) Storage::disk('local')->get($document->pdf_path);

        $this->check($document, UploadedFile::fake()->createWithContent('notula.pdf', $bytes))
            ->assertRedirect('/v/'.$document->verification_code)
            ->assertSessionHas('hasil', 'cocok');

        $this->followingRedirects()
            ->check($document, UploadedFile::fake()->createWithContent('notula.pdf', $bytes))
            ->assertSee('Asli dan belum diubah');
    }

    public function test_pdf_diubah_satu_byte_tidak_cocok(): void
    {
        [, $document] = $this->published();
        $bytes = (string) Storage::disk('local')->get($document->pdf_path);
        $ubah = intdiv(strlen($bytes), 2);
        $bytes[$ubah] = chr(ord($bytes[$ubah]) ^ 1);

        $this->followingRedirects()
            ->check($document, UploadedFile::fake()->createWithContent('notula.pdf', $bytes))
            ->assertSee('Tidak cocok dengan dokumen terdaftar');
    }

    public function test_unggahan_bukan_pdf_ditolak_dan_tidak_disimpan(): void
    {
        [, $document] = $this->published();
        $sebelum = Storage::disk('local')->allFiles();

        $this->check($document, UploadedFile::fake()->createWithContent('catatan.txt', 'bukan pdf'))
            ->assertSessionHasErrors(['pdf' => 'Berkas harus berupa PDF.']);
        $this->check($document, null)->assertSessionHasErrors('pdf');

        $this->assertSame($sebelum, Storage::disk('local')->allFiles());
    }

    public function test_versi_lama_menyebut_dokumen_pengganti(): void
    {
        [$meeting, $lama] = $this->published();
        $revisi = $lama->minute->replicate();
        $revisi->version = $lama->minute->version + 1;
        $revisi->save();
        $baru = PublishedDocument::query()->create([
            'minute_id' => $revisi->id,
            'meeting_id' => $meeting->id,
            'document_no' => 'NTL-UJI-PENGGANTI',
            'pdf_path' => 'x.pdf',
            'sha256' => str_repeat('a', 64),
            'verification_code' => 'ABCDEFGHJK',
            'published_at' => $lama->published_at->addDay(),
        ]);

        $this->get('/v/'.$lama->verification_code)->assertSee('digantikan oleh versi yang lebih baru')->assertSee($baru->document_no);
    }

    /**
     * @return array{Meeting, PublishedDocument}
     */
    private function published(): array
    {
        $meeting = $this->signedMeeting();
        $document = app(MinutePublishing::class)->publish($meeting->currentMinute);

        return [$meeting->refresh(), $document];
    }

    private function check(PublishedDocument $document, ?UploadedFile $file): TestResponse
    {
        return $this->post('/v/'.$document->verification_code.'/check', $file !== null ? ['pdf' => $file] : []);
    }
}
