<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use stdClass;
use Tests\Support\CreatesImportedMeeting;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class AiJobSyncTest extends TestCase
{
    use CreatesImportedMeeting;
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_polling_follows_queued_running_succeeded_and_imports_the_result(): void
    {
        [$meeting, $job] = $this->submitted();
        $this->fakeAi([
            'ai.test/v1/jobs/job_x' => Http::sequence()
                ->push($this->jobStatus($meeting, 'job_x', ['status' => 'queued', 'stage' => null, 'progress' => 0, 'seq' => 1]))
                ->push($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'transcribe', 'progress' => 0.4, 'seq' => 2]))
                ->push($this->jobStatus($meeting, 'job_x', ['status' => 'succeeded', 'stage' => 'done', 'progress' => 1, 'finished_at' => '2026-09-21T08:04:32Z', 'seq' => 3])),
            'ai.test/v1/jobs/job_x/result' => Http::response($this->resultJson($meeting, 'job_x'), 200),
        ]);
        $sync = app(AiJobSync::class);

        $this->assertTrue($sync->refresh($job));
        $this->assertSame(AiJobStatus::Queued, $job->status);

        $this->assertTrue($sync->refresh($job));
        $this->assertSame('transcribe', $job->stage);
        $this->assertSame(0.4, $job->progress);
        $this->assertNull($job->result_imported_at);

        $this->assertTrue($sync->refresh($job));
        $job->refresh();
        $this->assertSame(AiJobStatus::Succeeded, $job->status);
        $this->assertNotNull($job->result_imported_at);
        $this->assertSame(3, $job->last_seq);
        $this->assertSame([1, 2], $meeting->minutes()->orderBy('version')->pluck('version')->all());
        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);
    }

    public function test_an_old_seq_is_ignored(): void
    {
        [$meeting, $job] = $this->submitted(['last_seq' => 5, 'status' => AiJobStatus::Running]);

        $applied = app(AiJobSync::class)->apply($job, $this->jobStatus($meeting, 'job_x', ['status' => 'failed', 'seq' => 5]));

        $this->assertFalse($applied);
        $this->assertSame(AiJobStatus::Running, $job->refresh()->status);
    }

    public function test_a_status_for_another_job_is_ignored(): void
    {
        [$meeting, $job] = $this->submitted();

        $applied = app(AiJobSync::class)->apply($job, $this->jobStatus($meeting, 'job_lain', ['seq' => 1]));

        $this->assertFalse($applied);
        $this->assertNull($job->refresh()->last_seq);
    }

    public function test_a_failed_status_fails_the_meeting_and_records_the_error(): void
    {
        [$meeting, $job] = $this->submitted();

        app(AiJobSync::class)->apply($job, $this->jobStatus($meeting, 'job_x', [
            'status' => 'failed',
            'stage' => 'transcribe',
            'error' => ['code' => 'ASR_FAILED', 'message' => 'Model gagal', 'stage' => 'transcribe'],
            'seq' => 2,
        ]));

        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('ASR_FAILED', $job->error_code);
        $this->assertSame('Model gagal', $job->error_message);
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
        $this->assertDatabaseHas('activity_log', ['event' => 'ai_job_failed']);
    }

    public function test_an_invalid_result_fails_the_job_without_creating_minutes(): void
    {
        [$meeting, $job] = $this->submitted(['status' => AiJobStatus::Succeeded]);
        $this->fakeAi([
            'ai.test/v1/jobs/job_x/result' => Http::response($this->resultJson($meeting, 'job_x', function (stdClass $o): void {
                unset($o->narrative);
            }), 200),
        ]);

        app(AiJobSync::class)->refresh($job);

        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('LLM_INVALID_OUTPUT', $job->error_code);
        $this->assertNull($job->result_imported_at);
        $this->assertSame(0, $meeting->minutes()->count());
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
        $this->assertDatabaseHas('activity_log', ['event' => 'ai_result_rejected']);
    }

    public function test_existing_minutes_mark_the_result_as_imported_without_error(): void
    {
        $meeting = $this->importedMeeting();
        $job = AiJob::factory()->for($meeting)->succeeded()->create(['external_job_id' => 'job_x']);
        $this->fakeAi(['ai.test/v1/jobs/job_x/result' => Http::response($this->resultJson($meeting, 'job_x'), 200)]);

        app(AiJobSync::class)->refresh($job);

        $this->assertNotNull($job->refresh()->result_imported_at);
        $this->assertSame(AiJobStatus::Succeeded, $job->status);
        $this->assertDatabaseHas('activity_log', ['event' => 'ai_result_skipped']);
    }

    public function test_a_missing_result_fails_the_job(): void
    {
        [$meeting, $job] = $this->submitted(['status' => AiJobStatus::Succeeded]);
        $this->fakeAi(['ai.test/v1/jobs/job_x/result' => Http::response(['error' => ['code' => 'job_not_found', 'message' => 'Tidak ada']], 404)]);

        app(AiJobSync::class)->refresh($job);

        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('job_not_found', $job->error_code);
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
    }

    public function test_an_unfinished_result_is_retried_later(): void
    {
        [, $job] = $this->submitted(['status' => AiJobStatus::Succeeded]);
        $this->fakeAi(['ai.test/v1/jobs/job_x/result' => Http::response(['error' => ['code' => 'job_not_finished', 'message' => 'Belum']], 409)]);

        try {
            app(AiJobSync::class)->refresh($job);
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('job_not_finished', $e->errorCode);
        }

        $job->refresh();
        $this->assertSame(AiJobStatus::Succeeded, $job->status);
        $this->assertNull($job->result_imported_at);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{Meeting, AiJob}
     */
    private function submitted(array $attributes = []): array
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $job = AiJob::factory()->for($meeting)->create([
            'external_job_id' => 'job_x',
            'status' => AiJobStatus::Queued,
            ...$attributes,
        ]);

        return [$meeting, $job];
    }
}
