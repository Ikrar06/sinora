<?php

namespace Tests\Feature\Console;

use App\Enums\MeetingStatus;
use App\Enums\UploadStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\PublishedDocument;
use App\Models\Recording;
use App\Support\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesAiService;
use Tests\TestCase;

/**
 * Retensi audio (C5.6, KNF-07): audio rapat final yang terbit lebih lama dari retensi.audio_hari
 * dihapus di layanan AI; notula dan PDF tetap.
 */
class PurgeRecordingsTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_tanpa_pengaturan_retensi_tidak_ada_yang_dihapus(): void
    {
        $recording = $this->recordingOfFinalMeeting(publishedDaysAgo: 400);
        $this->fakeAi([]);

        $this->artisan('sinora:purge-recordings')->expectsOutputToContain('tidak diatur')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull($recording->refresh()->purged_at);
    }

    public function test_audio_rapat_final_yang_lewat_masa_simpan_dihapus(): void
    {
        Settings::set('retensi.audio_hari', 30);
        $lama = $this->recordingOfFinalMeeting(publishedDaysAgo: 31, uploadId: 'upl_lama');
        $baru = $this->recordingOfFinalMeeting(publishedDaysAgo: 5, uploadId: 'upl_baru');
        $draf = Recording::factory()->for(Meeting::factory()->status(MeetingStatus::DraftReady))->create(['ai_upload_id' => 'upl_draf']);
        $this->fakeAi(['ai.test/v1/uploads/*' => Http::response(null, 204)]);

        $this->artisan('sinora:purge-recordings')->expectsOutputToContain('1 rekaman dihapus, 0 ditunda')->assertSuccessful();

        Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE' && $r->url() === 'http://ai.test/v1/uploads/upl_lama');
        Http::assertSentCount(1);
        $lama->refresh();
        $this->assertNotNull($lama->purged_at);
        $this->assertSame(UploadStatus::Deleted, $lama->upload_status);
        $this->assertFalse($lama->playback_ready);
        $this->assertNull($baru->refresh()->purged_at);
        $this->assertNull($draf->refresh()->purged_at);
        $this->assertDatabaseHas('activity_log', ['event' => 'recording_purged']);
        $this->assertSame(2, PublishedDocument::query()->count(), 'PDF tetap disimpan');
    }

    public function test_unggahan_yang_masih_dipakai_ditunda_dan_404_dianggap_terhapus(): void
    {
        Settings::set('retensi.audio_hari', 30);
        $dipakai = $this->recordingOfFinalMeeting(publishedDaysAgo: 60, uploadId: 'upl_dipakai');
        $hilang = $this->recordingOfFinalMeeting(publishedDaysAgo: 60, uploadId: 'upl_hilang');
        $this->fakeAi([
            'ai.test/v1/uploads/upl_dipakai' => Http::response(['error' => ['code' => 'upload_in_use', 'message' => 'Masih dipakai']], 409),
            'ai.test/v1/uploads/upl_hilang' => Http::response(['error' => ['code' => 'upload_not_found', 'message' => 'Tidak ada']], 404),
        ]);

        $this->artisan('sinora:purge-recordings')->expectsOutputToContain('1 rekaman dihapus, 1 ditunda')->assertSuccessful();

        $this->assertNull($dipakai->refresh()->purged_at);
        $this->assertNotNull($hilang->refresh()->purged_at);
    }

    public function test_dry_run_tidak_mengubah_apa_pun(): void
    {
        Settings::set('retensi.audio_hari', 30);
        $recording = $this->recordingOfFinalMeeting(publishedDaysAgo: 60, uploadId: 'upl_x');
        $this->fakeAi([]);

        $this->artisan('sinora:purge-recordings', ['--dry-run' => true])
            ->expectsOutputToContain('Akan dihapus: upl_x')
            ->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull($recording->refresh()->purged_at);
    }

    public function test_dijadwalkan_harian(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e): bool => str_contains((string) $e->command, 'sinora:purge-recordings'));

        $this->assertCount(1, $events);
        $this->assertSame('0 2 * * *', $events->first()->expression);
    }

    private function recordingOfFinalMeeting(int $publishedDaysAgo, string $uploadId = 'upl_a'): Recording
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Final)->create();
        $minute = Minute::factory()->final()->for($meeting)->create();
        PublishedDocument::factory()->create([
            'minute_id' => $minute->id,
            'meeting_id' => $meeting->id,
            'published_at' => now()->subDays($publishedDaysAgo),
        ]);

        return Recording::factory()->for($meeting)->create(['ai_upload_id' => $uploadId, 'upload_status' => UploadStatus::Ready, 'playback_ready' => true]);
    }
}
