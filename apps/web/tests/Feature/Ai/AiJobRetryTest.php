<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiJobRetry;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Domain\Notulensi\Exceptions\CannotRetryAiJob;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\CreatesImportedMeeting;
use Tests\Support\FakesAiService;
use Tests\TestCase;

/**
 * Melanjutkan pekerjaan AI yang gagal dari tahap terakhir (KF-21, UC-05).
 */
class AiJobRetryTest extends TestCase
{
    use CreatesImportedMeeting;
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_a_failed_job_is_resumed_with_the_same_job_id(): void
    {
        [$meeting, $job] = $this->failed();
        $this->fakeAi(['ai.test/v1/jobs/job_x/retry' => Http::response($this->jobStatus($meeting, 'job_x', [
            'status' => 'queued', 'stage' => 'extract', 'progress' => 0.6, 'seq' => 6, 'error' => null,
        ]), 202)]);

        $resumed = app(AiJobRetry::class)->retry($job, $meeting->secretary);

        $this->assertSame($job->id, $resumed->id);
        $this->assertSame('job_x', $resumed->external_job_id);
        $this->assertSame(AiJobStatus::Queued, $resumed->status);
        $this->assertSame(6, $resumed->last_seq);
        $this->assertNull($resumed->error_code);
        $this->assertNull($resumed->error_message);
        $this->assertNull($resumed->finished_at);
        $this->assertSame(MeetingStatus::Processing, $meeting->refresh()->status);
        $this->assertSame(1, AiJob::query()->count());
        $this->assertDatabaseHas('activity_log', [
            'event' => 'ai_job_retried',
            'subject_id' => $meeting->id,
            'causer_id' => $meeting->secretary->id,
        ]);
        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && $r->url() === 'http://ai.test/v1/jobs/job_x/retry');
        Http::assertSentCount(1);
    }

    public function test_a_stale_202_falls_back_to_the_current_status(): void
    {
        [$meeting, $job] = $this->failed();
        $this->fakeAi([
            'ai.test/v1/jobs/job_x/retry' => Http::response($this->jobStatus($meeting, 'job_x', ['status' => 'queued', 'seq' => 5]), 202),
            'ai.test/v1/jobs/job_x' => Http::response($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'extract', 'seq' => 7])),
        ]);

        $resumed = app(AiJobRetry::class)->retry($job, $meeting->secretary);

        $this->assertSame(AiJobStatus::Running, $resumed->status);
        $this->assertSame(7, $resumed->last_seq);
    }

    public function test_a_409_from_the_ai_service_asks_to_process_from_the_start(): void
    {
        [$meeting, $job] = $this->failed();
        $this->fakeAi(['ai.test/v1/jobs/job_x/retry' => Http::response(['error' => ['code' => 'job_not_failed', 'message' => 'x']], 409)]);

        $this->assertCannotRetry($job, $meeting, AiJobRetry::NOT_RESUMABLE);
    }

    public function test_an_unknown_job_at_the_ai_service_asks_to_process_from_the_start(): void
    {
        [$meeting, $job] = $this->failed();
        $this->fakeAi(['ai.test/v1/jobs/job_x/retry' => Http::response(['error' => ['code' => 'job_not_found', 'message' => 'x']], 404)]);

        $this->assertCannotRetry($job, $meeting, AiJobRetry::NOT_RESUMABLE);
    }

    public function test_a_connection_failure_is_reported_and_the_job_stays_failed(): void
    {
        [, $job] = $this->failed();
        $this->fakeAi(['ai.test/*' => Http::response(null, 503)]);

        $this->expectException(AiServiceError::class);

        try {
            app(AiJobRetry::class)->retry($job, $job->meeting->secretary);
        } finally {
            $this->assertSame(AiJobStatus::Failed, $job->refresh()->status);
        }
    }

    public function test_only_the_latest_failed_job_can_be_resumed(): void
    {
        [$meeting, $old] = $this->failed();
        AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Failed, 'stage' => 'diarize', 'external_job_id' => 'job_y']);
        $this->fakeAi([]);

        $this->assertCannotRetry($old, $meeting, 'Hanya pemrosesan terakhir yang gagal yang dapat dilanjutkan.');

        $running = AiJob::factory()->for(Meeting::factory())->create(['status' => AiJobStatus::Running, 'external_job_id' => 'job_z']);
        $this->assertCannotRetry($running, $running->meeting, 'Hanya pemrosesan terakhir yang gagal yang dapat dilanjutkan.');
    }

    public function test_failures_on_the_web_side_or_with_audio_cannot_be_resumed(): void
    {
        $this->fakeAi([]);

        [$meeting, $neverSent] = $this->failed(['external_job_id' => null, 'stage' => null, 'error_code' => 'SUBMIT_ABANDONED']);
        $this->assertFalse(AiJobRetry::resumable($neverSent));
        $this->assertCannotRetry($neverSent, $meeting, AiJobRetry::NOT_RESUMABLE);

        [$meeting, $rejected] = $this->failed(['external_job_id' => 'job_done', 'stage' => 'done', 'error_code' => 'LLM_INVALID_OUTPUT']);
        $this->assertFalse(AiJobRetry::resumable($rejected));
        $this->assertCannotRetry($rejected, $meeting, AiJobRetry::NOT_RESUMABLE);

        [$meeting, $audio] = $this->failed(['external_job_id' => 'job_audio', 'stage' => 'normalize', 'error_code' => 'AUDIO_DECODE_FAILED']);
        $this->assertFalse(AiJobRetry::resumable($audio));
        $this->assertCannotRetry($audio, $meeting, 'Rekaman tidak dapat dibaca layanan AI. Unggah rekaman lain lalu proses dari awal.');

        [, $llm] = $this->failed(['external_job_id' => 'job_llm', 'stage' => 'extract', 'error_code' => 'LLM_INVALID_OUTPUT']);
        $this->assertTrue(AiJobRetry::resumable($llm));
    }

    public function test_a_meeting_with_minutes_cannot_be_resumed(): void
    {
        $meeting = $this->importedMeeting();
        $job = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Failed, 'stage' => 'extract', 'external_job_id' => 'job_x']);
        $this->fakeAi([]);

        $this->assertCannotRetry($job, $meeting, 'Rapat ini sudah punya notula.');
    }

    public function test_a_job_being_synchronised_is_not_resumed_twice(): void
    {
        [$meeting, $job] = $this->failed();
        $this->fakeAi([]);
        $lock = Cache::lock("ai-job-sync:{$job->id}", 60);
        $lock->get();

        try {
            $this->assertCannotRetry($job, $meeting, 'Status pemrosesan sedang diperbarui. Coba lagi sebentar lagi.');
        } finally {
            $lock->release();
        }
    }

    private function assertCannotRetry(AiJob $job, Meeting $meeting, string $message): void
    {
        $before = $job->refresh()->status;

        try {
            app(AiJobRetry::class)->retry($job, $meeting->secretary);
            $this->fail('CannotRetryAiJob seharusnya dilempar.');
        } catch (CannotRetryAiJob $e) {
            $this->assertSame($message, $e->getMessage());
        }

        $this->assertSame($before, $job->refresh()->status);
        $this->assertDatabaseMissing('activity_log', ['event' => 'ai_job_retried', 'subject_id' => $meeting->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{Meeting, AiJob}
     */
    private function failed(array $attributes = []): array
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Failed)->create();
        $job = AiJob::factory()->for($meeting)->create([
            'external_job_id' => 'job_x',
            'status' => AiJobStatus::Failed,
            'stage' => 'extract',
            'progress' => 0.6,
            'last_seq' => 5,
            'error_code' => 'LLM_UNAVAILABLE',
            'error_message' => 'Ollama tidak terjangkau',
            'finished_at' => now(),
            ...$attributes,
        ]);

        return [$meeting, $job];
    }
}
