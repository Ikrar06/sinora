<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiServiceError;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Jobs\ProcessRecording;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class ProcessRecordingTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_a_permanent_error_fails_the_job_with_the_api_code(): void
    {
        [$meeting, $job] = $this->pending();
        $this->fakeAi(['ai.test/v1/jobs' => Http::response(['error' => ['code' => 'upload_not_found', 'message' => 'Unggahan tidak ada']], 404)]);

        $this->jalankan($job);

        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('upload_not_found', $job->error_code);
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
    }

    public function test_a_transient_error_is_rethrown_and_the_job_stays_pending(): void
    {
        [, $job] = $this->pending();
        $this->fakeAi(['ai.test/v1/jobs' => Http::response(['error' => ['code' => 'busy', 'message' => 'Sibuk']], 503)]);

        try {
            $this->jalankan($job);
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertFalse($e->isPermanent());
        }

        $this->assertSame(AiJobStatus::Pending, $job->refresh()->status);
    }

    public function test_success_stores_the_external_job_id(): void
    {
        [, $job] = $this->pending();
        $this->fakeAi(['ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202)]);

        $this->jalankan($job);

        $job->refresh();
        $this->assertSame('job_9', $job->external_job_id);
        $this->assertSame(AiJobStatus::Queued, $job->status);
    }

    public function test_it_does_nothing_for_a_job_that_is_already_submitted(): void
    {
        $job = AiJob::factory()->create(['status' => AiJobStatus::Queued, 'external_job_id' => 'job_1']);
        $this->fakeAi([]);

        $this->jalankan($job);

        Http::assertNothingSent();
    }

    public function test_failed_marks_a_pending_job_as_failed(): void
    {
        [$meeting, $job] = $this->pending();

        (new ProcessRecording($job->id))->failed(new AiServiceError(503, 'busy', 'Layanan AI sibuk.'));

        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('busy', $job->error_code);
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
    }

    public function test_failed_uses_internal_for_unexpected_errors(): void
    {
        [, $job] = $this->pending();

        (new ProcessRecording($job->id))->failed(new RuntimeException('boom'));

        $this->assertSame('INTERNAL', $job->refresh()->error_code);
    }

    public function test_failed_works_when_the_ai_configuration_is_empty(): void
    {
        [$meeting, $job] = $this->pending();
        config(['sinora.ai_api_key' => null]);

        (new ProcessRecording($job->id))->failed(new AiServiceError(0, 'not_configured', 'AI_SERVICE_URL atau AI_API_KEY belum diisi.'));

        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('not_configured', $job->error_code);
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
    }

    /**
     * @return array{Meeting, AiJob}
     */
    private function pending(): array
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $job = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => null]);

        return [$meeting, $job];
    }

    private function jalankan(AiJob $job): void
    {
        app()->call([new ProcessRecording($job->id), 'handle']);
    }
}
