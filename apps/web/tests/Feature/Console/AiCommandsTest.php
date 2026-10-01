<?php

namespace Tests\Feature\Console;

use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class AiCommandsTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_process_and_wait_imports_the_result_and_prints_the_editor_url(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
            'ai.test/v1/jobs/job_9' => Http::sequence()
                ->push($this->jobStatus($meeting, 'job_9', ['status' => 'running', 'seq' => 1]))
                ->push($this->jobStatus($meeting, 'job_9', ['status' => 'succeeded', 'stage' => 'done', 'progress' => 1, 'seq' => 2])),
            'ai.test/v1/jobs/job_9/result' => Http::response($this->resultJson($meeting, 'job_9'), 200),
        ]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a'], '--tunggu' => true, '--interval' => 1])
            ->expectsOutputToContain('Pekerjaan AI job_9 dibuat.')
            ->expectsOutputToContain(route('meetings.editor', $meeting))
            ->assertSuccessful();

        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);
    }

    public function test_process_without_wait_leaves_the_job_queued(): void
    {
        $meeting = Meeting::factory()->create();
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
        ]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a']])
            ->assertSuccessful();

        $this->assertSame(AiJobStatus::Queued, $meeting->aiJobs()->sole()->status);
    }

    public function test_process_fails_when_the_upload_is_not_ready(): void
    {
        $meeting = Meeting::factory()->create();
        $this->fakeAi(['ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting, ['status' => 'receiving']))]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a']])
            ->expectsOutputToContain('belum siap')
            ->assertFailed();

        $this->assertSame(0, AiJob::query()->count());
    }

    public function test_sync_only_checks_unfinished_jobs(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_run', 'status' => AiJobStatus::Running]);
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_pending', 'status' => AiJobStatus::Pending]);
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_failed', 'status' => AiJobStatus::Failed]);
        AiJob::factory()->for($meeting)->succeeded()->create(['external_job_id' => 'job_done', 'result_imported_at' => now()]);
        $this->fakeAi(['ai.test/v1/jobs/job_run' => Http::response($this->jobStatus($meeting, 'job_run', ['status' => 'running', 'seq' => 4]))]);

        $this->artisan('sinora:ai-sinkron')
            ->expectsOutputToContain('1 pekerjaan diperiksa, 1 berubah.')
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_sync_continues_after_a_service_error(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_a', 'status' => AiJobStatus::Running]);
        $this->fakeAi(['ai.test/v1/jobs/job_a' => Http::response('', 503)]);

        $this->artisan('sinora:ai-sinkron')
            ->expectsOutputToContain('1 pekerjaan diperiksa, 0 berubah.')
            ->assertSuccessful();
    }

    public function test_the_schedule_runs_sync_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $e): bool => str_contains($e->command ?? '', 'sinora:ai-sinkron'));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
        $this->assertSame(10, $events->first()->expiresAt);
    }

    public function test_the_schedule_drains_the_queue_every_minute_for_shared_hosting(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $e): bool => str_contains($e->command ?? '', 'queue:work'));

        $this->assertCount(1, $events);
        $this->assertStringContainsString('--stop-when-empty', $events->first()->command);
        $this->assertSame('* * * * *', $events->first()->expression);
        $this->assertTrue($events->first()->withoutOverlapping);
    }

    public function test_wait_stops_at_the_time_limit_and_leaves_the_rest_to_polling(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
            'ai.test/v1/jobs/job_9' => Http::response($this->jobStatus($meeting, 'job_9', ['status' => 'running', 'seq' => 1])),
        ]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a'], '--tunggu' => true, '--interval' => 5, '--batas' => 12])
            ->expectsOutputToContain('Belum selesai; polling terjadwal')
            ->assertSuccessful();
    }

    public function test_wait_fails_with_the_error_code_of_a_failed_job(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
            'ai.test/v1/jobs/job_9' => Http::response($this->jobStatus($meeting, 'job_9', [
                'status' => 'failed',
                'error' => ['code' => 'ASR_FAILED', 'message' => 'Transkripsi gagal', 'stage' => 'transcribe'],
                'seq' => 2,
            ])),
        ]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a'], '--tunggu' => true, '--interval' => 1])
            ->expectsOutputToContain('ASR_FAILED')
            ->assertFailed();
    }

    public function test_sync_without_jobs_succeeds_even_when_the_configuration_is_empty(): void
    {
        config(['sinora.ai_service_url' => null, 'sinora.ai_api_key' => null]);

        $this->artisan('sinora:ai-sinkron')
            ->expectsOutputToContain('0 pekerjaan diperiksa')
            ->assertSuccessful();
    }

    public function test_sync_with_jobs_and_an_empty_configuration_reports_it(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_a', 'status' => AiJobStatus::Running]);
        config(['sinora.ai_service_url' => null, 'sinora.ai_api_key' => null]);

        $this->artisan('sinora:ai-sinkron')
            ->expectsOutputToContain('belum diisi')
            ->assertFailed();
    }

    public function test_sync_continues_after_an_unexpected_error_in_one_job(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_a', 'status' => AiJobStatus::Running]);
        AiJob::factory()->for($meeting)->create(['external_job_id' => 'job_b', 'status' => AiJobStatus::Running]);
        $this->fakeAi([
            'ai.test/v1/jobs/job_a' => Http::response($this->jobStatus($meeting, 'job_a', ['status' => 'running', 'started_at' => 'bukan-tanggal', 'seq' => 1])),
            'ai.test/v1/jobs/job_b' => Http::response($this->jobStatus($meeting, 'job_b', ['status' => 'running', 'seq' => 4])),
        ]);

        $this->artisan('sinora:ai-sinkron')
            ->expectsOutputToContain('1 berubah')
            ->assertSuccessful();

        $this->assertSame(4, AiJob::query()->where('external_job_id', 'job_b')->sole()->last_seq);
    }

    public function test_process_hints_at_the_cancel_option_when_a_pending_job_blocks_it(): void
    {
        $meeting = Meeting::factory()->create();
        AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => null]);
        $this->fakeAi([]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a']])
            ->expectsOutputToContain('--batalkan-pending')
            ->assertFailed();
    }

    public function test_process_can_cancel_a_stale_pending_job_and_start_again(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $old = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => null, 'created_at' => now()->subMinutes(11)]);
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
        ]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a'], '--batalkan-pending' => true])
            ->expectsOutputToContain('1 pekerjaan AI macet dibatalkan.')
            ->assertSuccessful();

        $this->assertSame('SUBMIT_ABANDONED', $old->refresh()->error_code);
        $this->assertSame(AiJobStatus::Failed, $old->status);
        $this->assertSame(AiJobStatus::Queued, $meeting->aiJobs()->where('external_job_id', 'job_9')->sole()->status);
    }

    public function test_process_with_an_empty_configuration_reports_it(): void
    {
        $meeting = Meeting::factory()->create();
        config(['sinora.ai_service_url' => null, 'sinora.ai_api_key' => null]);

        $this->artisan('sinora:ai-proses', ['rapat' => $meeting->id, 'upload_ids' => ['upl_a']])
            ->expectsOutputToContain('belum diisi')
            ->assertFailed();
    }
}
