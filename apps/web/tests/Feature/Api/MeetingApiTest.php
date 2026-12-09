<?php

namespace Tests\Feature\Api;

use App\Domain\Notulensi\Services\MinutePublishing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Domain\Notulensi\Services\MinuteRevision;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesPublishedMeeting;
use Tests\TestCase;

/**
 * API integrasi KF-17 selain endpoint notula: daftar rapat, detail, PDF, rincian, dan versi.
 */
class MeetingApiTest extends TestCase
{
    use CreatesPublishedMeeting;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MinutePublishing::DISK);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  list<string>  $abilities
     */
    private function token(?User $user = null, array $abilities = ['minutes:read']): string
    {
        $user ??= User::factory()->role(UserRole::Admin)->create();

        return $user->createToken('SIGAP', $abilities)->plainTextToken;
    }

    public function test_list_returns_visible_meetings_with_minutes_status_and_links(): void
    {
        $published = $this->publishedMeeting(['title' => 'Rapat Terbit', 'date' => '2026-12-08']);
        $draft = $this->importedMeeting(['title' => 'Rapat Draf', 'date' => '2026-12-09']);
        $scheduled = Meeting::factory()->create(['title' => 'Rapat Dijadwalkan', 'date' => '2026-12-10']);

        $response = $this->as($this->token())->getJson('/api/v1/meetings')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.halaman', 1)
            ->assertJsonPath('tautan.berikutnya', null);

        $rows = collect($response->json('data'))->keyBy('meeting_id');
        $this->assertSame([$scheduled->id, $draft->id, $published->id], $rows->keys()->all(), 'Urut tanggal rapat, terbaru dulu.');

        $this->assertTrue($rows[$published->id]['notula']['tersedia']);
        $this->assertSame($published->publishedDocuments()->sole()->document_no, $rows[$published->id]['notula']['terbit_terakhir']['nomor_dokumen']);
        $this->assertSame(url("/api/v1/meetings/{$published->id}/document"), $rows[$published->id]['tautan']['dokumen']);
        $this->assertSame('2026-12-08', $rows[$published->id]['rapat']['tanggal']);

        // Draf dengan bagian bertanda belum dikonfirmasi belum bisa diambil (aturan Salin Teks).
        $this->assertFalse($rows[$draft->id]['notula']['tersedia']);
        $this->assertNull($rows[$draft->id]['tautan']['notula']);
        $this->assertNull($rows[$scheduled->id]['notula']['versi']);
        $this->assertSame('Dijadwalkan', $rows[$scheduled->id]['status_label']);

        $this->assertSame(1, Activity::query()->where('event', 'api_meetings_listed')->count());
    }

    public function test_list_follows_token_owner_visibility(): void
    {
        $notulis = User::factory()->role(UserRole::Notulis)->create();
        $own = Meeting::factory()->create(['secretary_user_id' => $notulis->id]);
        Meeting::factory()->create();

        $this->as($this->token($notulis))->getJson('/api/v1/meetings')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.meeting_id', $own->id);
    }

    public function test_list_filters_and_paginates(): void
    {
        $final = $this->publishedMeeting(['title' => 'Koordinasi Inovasi', 'date' => '2026-12-08', 'external_ref' => 'SIGAP-1']);
        Meeting::factory()->create(['title' => 'Evaluasi Anggaran', 'date' => '2026-11-02']);
        Meeting::factory()->count(3)->create(['date' => '2026-10-01']);
        $token = $this->token();

        $this->as($token)->getJson('/api/v1/meetings?status=final,awaiting_signature')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.meeting_id', $final->id);
        $this->as($token)->getJson('/api/v1/meetings?dari=2026-11-01&sampai=2026-11-30')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.rapat.nama_acara', 'Evaluasi Anggaran');
        $this->as($token)->getJson('/api/v1/meetings?q=inovasi')->assertJsonPath('meta.total', 1);
        $this->as($token)->getJson('/api/v1/meetings?referensi=SIGAP-1')->assertJsonPath('data.0.referensi_eksternal', 'SIGAP-1');

        $page = $this->as($token)->getJson('/api/v1/meetings?per_halaman=2&halaman=2')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_halaman', 2)
            ->assertJsonPath('meta.halaman_terakhir', 3);
        $this->assertCount(2, $page->json('data'));
        $this->assertStringContainsString('halaman=3', (string) $page->json('tautan.berikutnya'));
        $this->assertStringContainsString('per_halaman=2', (string) $page->json('tautan.berikutnya'));
    }

    public function test_list_rejects_invalid_filters_in_indonesian(): void
    {
        $token = $this->token();

        $this->as($token)->getJson('/api/v1/meetings?status=selesai')->assertUnprocessable()->assertJsonValidationErrors('status.0');
        $this->as($token)->getJson('/api/v1/meetings?per_halaman=500')->assertUnprocessable()->assertJsonValidationErrors('per_halaman');
        $this->as($token)->getJson('/api/v1/meetings?dari=2026-12-31&sampai=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('sampai');
    }

    public function test_updated_since_includes_minute_edits_and_publications(): void
    {
        $this->travelTo('2026-12-01 08:00:00');
        $edited = $this->importedMeeting();
        $untouched = Meeting::factory()->create();

        $this->travelTo('2026-12-05 08:00:00');
        // Konfirmasi bagian bertanda mengubah notula, bukan baris rapat.
        app(MinuteReview::class)->confirmAll($edited->currentMinute, $edited->secretary);
        $since = '2026-12-03T00:00:00+08:00';

        $response = $this->as($this->token())->getJson('/api/v1/meetings?diperbarui_sejak='.urlencode($since))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.meeting_id', $edited->id);
        $this->assertSame('2026-12-05T16:00:00+08:00', $response->json('data.0.diperbarui_pada'));
        $this->assertNotSame($untouched->id, $response->json('data.0.meeting_id'));
    }

    public function test_show_returns_participants_agenda_and_publication_history(): void
    {
        $meeting = $this->publishedMeeting(['participants' => ['Kepala Bidang', 'Sekretaris'], 'agenda' => 'Laporan inovasi']);
        $document = $meeting->publishedDocuments()->sole();

        $this->as($this->token())->getJson("/api/v1/meetings/{$meeting->id}")
            ->assertOk()
            ->assertJsonPath('rapat.peserta', ['Kepala Bidang', 'Sekretaris'])
            ->assertJsonPath('rapat.agenda', 'Laporan inovasi')
            ->assertJsonPath('notula.tersedia', true)
            ->assertJsonPath('notula.riwayat_terbit.0.nomor_dokumen', $document->document_no)
            ->assertJsonPath('notula.riwayat_terbit.0.sha256', $document->sha256)
            ->assertJsonPath('notula.riwayat_terbit.0.url_verifikasi', route('verify.show', ['code' => $document->verification_code]));

        $this->assertSame(1, Activity::query()->where('event', 'api_meeting_read')->count());
    }

    public function test_show_checks_access_and_missing_meetings_in_indonesian(): void
    {
        $meeting = Meeting::factory()->create();
        $other = User::factory()->role(UserRole::Notulis)->create();

        $this->as($this->token($other))->getJson("/api/v1/meetings/{$meeting->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'Token ini tidak berhak membaca rapat tersebut.');
        $this->as($this->token())->getJson('/api/v1/meetings/01J8Z6Q4X1ABCDEF1234567899')
            ->assertNotFound()
            ->assertJsonPath('message', 'Rapat tidak ditemukan.');
        $this->as($this->token())->getJson('/api/v1/tidak-ada')
            ->assertNotFound()
            ->assertJsonPath('message', 'Alamat API tidak ditemukan.');
    }

    public function test_minutes_include_details_and_verification(): void
    {
        $meeting = $this->publishedMeeting();
        $document = $meeting->publishedDocuments()->sole();

        $response = $this->as($this->token())->getJson("/api/v1/meetings/{$meeting->id}/minutes")
            ->assertOk()
            ->assertJsonPath('verifikasi.kode', $document->verification_code)
            ->assertJsonPath('verifikasi.sha256', $document->sha256);

        $sections = collect($response->json('rincian'));
        $this->assertNotEmpty($sections);
        $this->assertNotContains('jalannya_rapat', $sections->pluck('bagian')->all());
        foreach ($sections as $section) {
            $this->assertNotEmpty($section['butir']);
            $this->assertArrayHasKey('penanggung_jawab', $section['butir'][0]);
        }
        $this->assertStringNotContainsString('SPK_', (string) $response->getContent());
    }

    public function test_minutes_can_return_an_older_published_version(): void
    {
        $meeting = $this->publishedMeeting();
        $first = $meeting->publishedDocuments()->sole();
        app(MinuteRevision::class)->start($meeting, $meeting->secretary, 'Perbaikan nama peserta');
        $token = $this->token();

        $this->as($token)->getJson("/api/v1/meetings/{$meeting->id}/minutes?versi={$first->minute->version}")
            ->assertOk()
            ->assertJsonPath('nomor_dokumen', $first->document_no);
        $this->as($token)->getJson("/api/v1/meetings/{$meeting->id}/minutes?versi=99")
            ->assertNotFound()
            ->assertJsonPath('message', 'Versi 99 notula rapat ini belum pernah terbit.');
        $this->as($token)->getJson("/api/v1/meetings/{$meeting->id}/minutes?versi=nol")->assertUnprocessable();
    }

    public function test_document_downloads_signed_pdf_with_integrity_headers(): void
    {
        $meeting = $this->publishedMeeting();
        $document = $meeting->publishedDocuments()->sole();

        $response = $this->as($this->token())->get("/api/v1/meetings/{$meeting->id}/document")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Sinora-Sha256', $document->sha256)
            ->assertHeader('X-Sinora-Kode-Verifikasi', (string) $document->verification_code)
            ->assertHeader('X-Sinora-Nomor-Dokumen', $document->document_no);

        $this->assertSame($document->sha256, hash('sha256', (string) $response->streamedContent()));
        $this->assertSame(1, Activity::query()->where('event', 'api_document_downloaded')->count());
    }

    public function test_document_is_404_before_publication(): void
    {
        $meeting = $this->importedMeeting();

        $this->as($this->token())->getJson("/api/v1/meetings/{$meeting->id}/document")
            ->assertNotFound()
            ->assertJsonPath('message', 'Notula rapat ini belum terbit.');
    }

    public function test_read_endpoints_need_the_read_ability(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $writeOnly = $this->token(abilities: ['meetings:write']);

        foreach (['/api/v1/meetings', "/api/v1/meetings/{$meeting->id}", "/api/v1/meetings/{$meeting->id}/document"] as $url) {
            $this->app['auth']->forgetGuards();
            $this->withoutToken()->getJson($url)->assertUnauthorized();
            $this->as($writeOnly)->getJson($url)
                ->assertForbidden()
                ->assertJsonPath('message', 'Token ini tidak punya kemampuan minutes:read. Minta admin SINORA membuat token dengan kemampuan itu.');
        }
    }
}
