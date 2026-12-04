<?php

namespace Tests\Feature\Meetings;

use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use App\Enums\UserRole;
use App\Jobs\ProcessRecording;
use App\Livewire\Meetings\MeetingShow;
use App\Livewire\Meetings\RecordingPanel;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\CreatesImportedMeeting;
use Tests\Support\FakesAiService;
use Tests\TestCase;

/**
 * Bagian Rekaman di halaman rapat: token unggah, pencatatan unggahan dari
 * peramban, pemeriksaan status ready, Proses, dan progres (A6.1, A6.3).
 */
class RecordingPanelTest extends TestCase
{
    use CreatesImportedMeeting;
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
        config(['sinora.ai_jwt_secret' => 'rahasia-uji', 'sinora.ai_public_url' => 'http://ai-publik.test/']);
    }

    public function test_notulis_sees_the_upload_section_and_the_chair_only_the_list(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = Meeting::factory()->create(['chair_user_id' => $chair->id]);
        Recording::factory()->for($meeting)->create(['filename' => 'rapat-pagi.wav']);

        $this->actingAs($meeting->secretary)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('rapat-pagi.wav')
            ->assertSee('Siap diproses')
            ->assertSee('Unggah rekaman')
            ->assertSee('Proses menjadi draf notula');

        $this->actingAs($chair)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('rapat-pagi.wav')
            ->assertDontSee('Unggah rekaman')
            ->assertDontSee('Proses menjadi draf notula');
    }

    public function test_a_meeting_with_minutes_and_no_recordings_has_no_panel(): void
    {
        $meeting = $this->importedMeeting();

        $this->actingAs($meeting->secretary)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertDontSee('data-test="panel-rekaman"', escape: false);
    }

    public function test_upload_token_has_upload_scope_for_this_meeting(): void
    {
        $meeting = Meeting::factory()->create();

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('tokenUnggah')
            ->assertReturned(function (array $result) use ($meeting): bool {
                $claims = json_decode(base64_decode(strtr(explode('.', $result['token'])[1], '-_', '+/')), true);

                return $result['ai_url'] === 'http://ai-publik.test'
                    && $claims['scope'] === 'upload'
                    && $claims['sub'] === $meeting->id
                    && $claims['exp'] - $claims['iat'] <= 900
                    && $result['expires_at'] === $claims['exp'];
            });
    }

    public function test_live_token_has_live_scope_for_this_meeting(): void
    {
        $meeting = Meeting::factory()->create();

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('tokenLive')
            ->assertReturned(function (array $result) use ($meeting): bool {
                $claims = json_decode(base64_decode(strtr(explode('.', $result['token'])[1], '-_', '+/')), true);

                return $result['ai_url'] === 'http://ai-publik.test'
                    && $claims['scope'] === 'live'
                    && $claims['sub'] === $meeting->id
                    && $claims['exp'] - $claims['iat'] <= 900;
            });
    }

    public function test_recording_consent_is_written_to_the_audit_log(): void
    {
        $meeting = Meeting::factory()->create();

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('setujuiPerekaman');

        $this->assertDatabaseHas('activity_log', [
            'event' => 'recording_consent',
            'subject_id' => $meeting->id,
            'causer_id' => $meeting->secretary->id,
        ]);
    }

    public function test_live_recording_is_registered_without_size(): void
    {
        $meeting = Meeting::factory()->create();
        $component = Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting]);

        $component->call('daftarkan', 'upl_live1', 'rekaman-2026-12-04-1305.webm', 'audio/webm;codecs=opus', null, 'live')
            ->assertReturned([]);
        $recording = $meeting->recordings()->firstOrFail();
        $this->assertSame(RecordingSource::Live, $recording->source);
        $this->assertNull($recording->size_bytes);
        $this->assertDatabaseHas('activity_log', ['event' => 'recording_started']);

        // Unggah berkas tetap wajib ukuran; sumber asing ditolak.
        $component->call('daftarkan', 'upl_b', 'a.wav', 'audio/wav', null)->assertReturned(['error' => 'Data unggahan tidak valid.']);
        $component->call('daftarkan', 'upl_c', 'a.wav', 'audio/wav', 10, 'lain')->assertReturned(['error' => 'Data unggahan tidak valid.']);
    }

    public function test_upload_token_reports_missing_configuration(): void
    {
        $meeting = Meeting::factory()->create();

        foreach (['sinora.ai_jwt_secret', 'sinora.ai_public_url'] as $key) {
            $original = config($key);
            config([$key => null]);

            Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
                ->call('tokenUnggah')
                ->assertReturned(['error' => 'Layanan AI belum dikonfigurasi. Hubungi admin.']);

            config([$key => $original]);
        }
    }

    public function test_upload_url_follows_the_host_map_only_for_mapped_hosts(): void
    {
        $meeting = Meeting::factory()->create();
        $aiUrl = fn () => Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('tokenUnggah')
            ->effects['returns'][0]['ai_url'] ?? null;

        // Regresi a8ba13c: AI lewat Funnel diakses dari localhost tidak boleh dibelokkan ke localhost:8100.
        config(['sinora.ai_public_url' => 'https://ai.contoh.ts.net:8443', 'sinora.ai_public_url_by_host' => null]);
        $this->assertSame('https://ai.contoh.ts.net:8443', $aiUrl());

        config(['sinora.ai_public_url_by_host' => 'localhost=http://ai-lokal.test:8100/']);
        $this->assertSame('http://ai-lokal.test:8100', $aiUrl());

        config(['sinora.ai_public_url_by_host' => '100.64.0.10=http://100.64.0.10:8100']);
        $this->assertSame('https://ai.contoh.ts.net:8443', $aiUrl());
    }

    public function test_upload_token_is_rate_limited(): void
    {
        $meeting = Meeting::factory()->create();
        $component = Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting]);

        for ($i = 0; $i < 30; $i++) {
            $component->call('tokenUnggah')->assertReturned(fn (array $r): bool => isset($r['token']));
        }

        $component->call('tokenUnggah')->assertReturned(fn (array $r): bool => str_contains($r['error'] ?? '', 'Terlalu banyak'));
    }

    public function test_actions_are_forbidden_without_the_right_to_manage_recordings(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = Meeting::factory()->create(['chair_user_id' => $chair->id]);

        foreach ([['tokenUnggah'], ['tokenLive'], ['setujuiPerekaman'], ['daftarkan', 'upl_a', 'a.wav', 'audio/wav', 10], ['selesai', 'upl_a'], ['proses']] as $call) {
            Livewire::actingAs($chair)->test(RecordingPanel::class, ['meeting' => $meeting])
                ->call(...$call)
                ->assertForbidden();
        }

        $imported = $this->importedMeeting();
        Livewire::actingAs($imported->secretary)->test(RecordingPanel::class, ['meeting' => $imported])
            ->call('tokenUnggah')
            ->assertForbidden();
    }

    public function test_register_records_a_receiving_upload_once(): void
    {
        $meeting = Meeting::factory()->create();
        $component = Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting]);

        $component->call('daftarkan', 'upl_abc123', 'rapat.wav', 'audio/wav', 2048)->assertReturned([]);
        $component->call('daftarkan', 'upl_abc123', 'rapat.wav', 'audio/wav', 2048)->assertReturned([]);

        $recording = $meeting->recordings()->sole();
        $this->assertSame('upl_abc123', $recording->ai_upload_id);
        $this->assertSame(UploadStatus::Receiving, $recording->upload_status);
        $this->assertSame(2048, $recording->size_bytes);
        $this->assertDatabaseHas('activity_log', ['event' => 'recording_upload_started']);
    }

    public function test_register_rejects_invalid_data_and_uploads_of_another_meeting(): void
    {
        $meeting = Meeting::factory()->create();
        Recording::factory()->create(['ai_upload_id' => 'upl_lain']);
        $component = Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting]);

        $component->call('daftarkan', 'bukan-id', 'rapat.wav', 'audio/wav', 10)->assertReturned(['error' => 'Data unggahan tidak valid.']);
        $component->call('daftarkan', 'upl_a', 'rapat.txt', 'text/plain', 10)->assertReturned(['error' => 'Data unggahan tidak valid.']);
        $component->call('daftarkan', 'upl_lain', 'rapat.wav', 'audio/wav', 10)->assertReturned(['error' => 'Unggahan ini tercatat di rapat lain.']);

        $this->assertSame(0, $meeting->recordings()->count());
    }

    public function test_finish_marks_the_recording_ready_after_checking_the_ai_service(): void
    {
        $meeting = Meeting::factory()->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_a', 'upload_status' => UploadStatus::Receiving, 'duration_ms' => null, 'sha256' => null]);
        $ready = $this->uploadReady('upl_a', $meeting);
        $this->fakeAi(['ai.test/v1/uploads/upl_a' => Http::response($ready)]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('selesai', 'upl_a')
            ->assertReturned([])
            ->assertSee('Siap diproses');

        $recording->refresh();
        $this->assertSame(UploadStatus::Ready, $recording->upload_status);
        $this->assertSame($ready['duration_ms'], $recording->duration_ms);
        $this->assertSame($ready['sha256'], $recording->sha256);
        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer kunci-uji'));
    }

    public function test_finish_keeps_the_recording_receiving_when_the_ai_service_disagrees(): void
    {
        $meeting = Meeting::factory()->create();
        $other = Meeting::factory()->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_a', 'upload_status' => UploadStatus::Receiving]);

        foreach ([
            Http::response($this->uploadReady('upl_a', $other)),
            Http::response($this->uploadReady('upl_a', $meeting, ['status' => 'receiving'])),
            Http::response('', 503),
        ] as $response) {
            $this->fakeAi(['ai.test/v1/uploads/upl_a' => $response]);

            Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
                ->call('selesai', 'upl_a')
                ->assertReturned(fn (array $r): bool => isset($r['error']));

            $this->assertSame(UploadStatus::Receiving, $recording->refresh()->upload_status);
        }
    }

    public function test_process_creates_a_job_from_ready_recordings_and_queues_it(): void
    {
        Queue::fake();
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_a']);
        Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_b']);
        Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_c', 'upload_status' => UploadStatus::Receiving]);
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/uploads/upl_b' => Http::response($this->uploadReady('upl_b', $meeting)),
        ]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('proses')
            ->assertSee('Menunggu dikirim ke layanan AI');

        $job = $meeting->aiJobs()->sole();
        $this->assertSame(AiJobStatus::Pending, $job->status);
        $this->assertSame(['upl_a', 'upl_b'], $job->recordings->pluck('ai_upload_id')->all());
        Queue::assertPushed(ProcessRecording::class, fn (ProcessRecording $queued): bool => $queued->aiJobId === $job->id);
    }

    public function test_process_without_ready_recordings_creates_nothing(): void
    {
        Queue::fake();
        $meeting = Meeting::factory()->create();
        Recording::factory()->for($meeting)->create(['upload_status' => UploadStatus::Receiving]);
        $this->fakeAi([]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('proses');

        $this->assertSame(0, AiJob::query()->count());
        Queue::assertNothingPushed();
    }

    public function test_status_refresh_from_the_page_is_throttled(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_x', 'status' => AiJobStatus::Running]);
        $this->fakeAi(['ai.test/v1/jobs/job_x' => Http::sequence()
            ->push($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'transcribe', 'progress' => 0.4, 'seq' => 2]))
            ->push($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'compose', 'progress' => 0.8, 'seq' => 3]))]);
        $component = Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting]);

        $component->call('perbaruiStatus')->assertSee('Mentranskripsi · 40%');
        $component->call('perbaruiStatus');
        Http::assertSentCount(1);

        $this->travel(6)->seconds();
        $component->call('perbaruiStatus')->assertSee('Menyusun jalannya rapat · 80%');
        Http::assertSentCount(2);
    }

    public function test_running_job_shows_elapsed_and_remaining_time(): void
    {
        $this->travelTo(now()->startOfSecond());
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_a', 'duration_ms' => 3_600_000]);
        $job = AiJob::factory()->for($meeting)->create([
            'external_job_id' => 'job_x',
            'status' => AiJobStatus::Running,
            'stage' => 'extract',
            'progress' => 0.5,
            'started_at' => now()->subMinutes(10),
        ]);
        $job->recordings()->attach($recording->id, ['position' => 1]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertSee('Berjalan 10 menit · sekitar 10 menit lagi')
            ->assertSeeHtml('data-test="langkah-ai"')
            ->assertSeeHtml('data-state="berjalan"');
    }

    public function test_queued_job_shows_expected_duration_from_audio(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_a', 'duration_ms' => 3_600_000]);
        $job = AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_x', 'status' => AiJobStatus::Queued]);
        $job->recordings()->attach($recording->id, ['position' => 1]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertSee('pemrosesan memakan waktu sekitar 20 menit');
    }

    public function test_a_status_change_tells_the_meeting_page_to_refresh(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_x', 'status' => AiJobStatus::Queued]);
        $this->fakeAi(['ai.test/v1/jobs/job_x' => Http::response($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'seq' => 2]))]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('perbaruiStatus')
            ->assertDispatched('rapat-diperbarui');

        Livewire::actingAs($meeting->secretary)->test(MeetingShow::class, ['meeting' => $meeting])
            ->assertSee('Dijadwalkan')
            ->dispatch('rapat-diperbarui')
            ->assertSee(MeetingStatus::Processing->label());
    }

    public function test_finished_and_failed_jobs_are_shown(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Failed)->create();
        Recording::factory()->for($meeting)->create();
        AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Failed, 'stage' => 'transcribe', 'error_code' => 'STT_FAILED', 'error_message' => 'CUDA error.']);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertSee('Pemrosesan AI gagal saat mentranskripsi. Transkripsi suara gagal.')
            ->assertSee('CUDA error.')
            ->assertSee('Kode galat: STT_FAILED')
            ->assertSee('Lanjutkan pemrosesan')
            ->assertSee('Proses dari awal')
            ->assertDontSee('Proses menjadi draf notula')
            ->assertDontSee('wire:poll', escape: false);

        $imported = $this->importedMeeting();
        AiJob::factory()->for($imported)->succeeded()->create(['result_imported_at' => now()]);

        Livewire::actingAs($imported->secretary)->test(RecordingPanel::class, ['meeting' => $imported])
            ->assertSee('Draf notula siap.')
            ->assertSee(route('meetings.editor', $imported));

        Recording::factory()->for($imported)->create();
        Livewire::actingAs($imported->secretary)->test(RecordingPanel::class, ['meeting' => $imported])
            ->assertSee('Sudah diproses')
            ->assertDontSee('Siap diproses');
    }

    public function test_failures_that_cannot_be_resumed_offer_only_processing_from_the_start(): void
    {
        $rejected = Meeting::factory()->status(MeetingStatus::Failed)->create();
        Recording::factory()->for($rejected)->create();
        AiJob::factory()->for($rejected)->create(['status' => AiJobStatus::Failed, 'stage' => 'done', 'error_code' => 'LLM_INVALID_OUTPUT', 'error_message' => 'Hasil AI ditolak: x']);

        Livewire::actingAs($rejected->secretary)->test(RecordingPanel::class, ['meeting' => $rejected])
            ->assertSee('Pemrosesan AI gagal. Hasil model bahasa tidak valid.')
            ->assertSee('proses dari awal untuk mencoba lagi')
            ->assertSee('Proses dari awal')
            ->assertDontSee('Lanjutkan pemrosesan');

        $audio = Meeting::factory()->status(MeetingStatus::Failed)->create();
        Recording::factory()->for($audio)->create();
        AiJob::factory()->for($audio)->create(['status' => AiJobStatus::Failed, 'stage' => 'normalize', 'error_code' => 'AUDIO_DECODE_FAILED']);

        Livewire::actingAs($audio->secretary)->test(RecordingPanel::class, ['meeting' => $audio])
            ->assertSee('Berkas rekaman tidak dapat dibaca.')
            ->assertSee('Unggah rekaman lain, lalu proses dari awal.')
            ->assertDontSee('Lanjutkan pemrosesan');
    }

    public function test_resume_continues_the_failed_job_and_refreshes_the_page(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Failed)->create();
        Recording::factory()->for($meeting)->create();
        $job = AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_x', 'status' => AiJobStatus::Failed, 'stage' => 'extract', 'last_seq' => 5, 'error_code' => 'LLM_UNAVAILABLE']);
        $this->fakeAi(['ai.test/v1/jobs/job_x/retry' => Http::response($this->jobStatus($meeting, 'job_x', ['status' => 'queued', 'stage' => 'extract', 'seq' => 6]), 202)]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('lanjutkan')
            ->assertDispatched('rapat-diperbarui')
            ->assertSee('Dalam antrean layanan AI')
            ->assertSee('wire:poll', escape: false)
            ->assertDontSee('Lanjutkan pemrosesan');

        $this->assertSame(AiJobStatus::Queued, $job->refresh()->status);
        $this->assertSame(MeetingStatus::Processing, $meeting->refresh()->status);
        $this->assertSame(1, $meeting->aiJobs()->count());
    }

    public function test_resume_reports_a_job_the_ai_service_cannot_continue(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Failed)->create();
        Recording::factory()->for($meeting)->create();
        $job = AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_x', 'status' => AiJobStatus::Failed, 'stage' => 'extract', 'error_code' => 'LLM_UNAVAILABLE']);
        $this->fakeAi(['ai.test/v1/jobs/job_x/retry' => Http::response(['error' => ['code' => 'job_not_failed', 'message' => 'x']], 409)]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('lanjutkan')
            ->assertNotDispatched('rapat-diperbarui');

        $this->assertSame(AiJobStatus::Failed, $job->refresh()->status);
    }

    public function test_resume_is_forbidden_without_the_right_to_manage_recordings(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = Meeting::factory()->status(MeetingStatus::Failed)->create(['chair_user_id' => $chair->id]);
        AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Failed, 'stage' => 'extract']);
        $this->fakeAi([]);

        Livewire::actingAs($chair)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertDontSee('Lanjutkan pemrosesan')
            ->call('lanjutkan')
            ->assertForbidden();
    }
}
