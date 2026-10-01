<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiJobStarter;
use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;
use App\Models\GlossaryTerm;
use App\Models\Meeting;
use App\Models\Recording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\ContractSchema;
use Tests\Support\CreatesImportedMeeting;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class AiJobStarterTest extends TestCase
{
    use CreatesImportedMeeting;
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_prepare_creates_recordings_and_a_pending_job_in_order(): void
    {
        $meeting = Meeting::factory()->create();
        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting, ['received_bytes' => 111])),
            'ai.test/v1/uploads/upl_b' => Http::response($this->uploadReady('upl_b', $meeting, ['received_bytes' => 222])),
        ]);

        $job = app(AiJobStarter::class)->prepare($meeting, ['upl_b', 'upl_a'], 'rapat.wav');

        $this->assertSame(AiJobStatus::Pending, $job->status);
        $this->assertSame(['upl_b', 'upl_a'], $job->recordings->pluck('ai_upload_id')->all());
        $this->assertSame(['rapat.wav (1)', 'rapat.wav (2)'], $job->recordings->pluck('filename')->all());
        $this->assertSame(111, Recording::query()->where('ai_upload_id', 'upl_a')->sole()->size_bytes);
        $this->assertDatabaseHas('activity_log', ['event' => 'ai_job_created']);
    }

    public function test_prepare_rejects_uploads_of_another_meeting_or_not_ready_without_saving(): void
    {
        $meeting = Meeting::factory()->create();
        $other = Meeting::factory()->create();

        $this->fakeAi([
            'ai.test/v1/uploads/upl_a' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/uploads/upl_other' => Http::response($this->uploadReady('upl_other', $other)),
            'ai.test/v1/uploads/upl_wait' => Http::response($this->uploadReady('upl_wait', $meeting, ['status' => 'receiving'])),
        ]);
        $starter = app(AiJobStarter::class);

        foreach ([['upl_a', 'upl_other'], ['upl_a', 'upl_wait']] as $ids) {
            try {
                $starter->prepare($meeting, $ids);
                $this->fail('CannotStartAiJob seharusnya dilempar.');
            } catch (CannotStartAiJob) {
                // diharapkan
            }
        }

        $this->assertSame(0, AiJob::query()->count());
        $this->assertSame(0, Recording::query()->count());
    }

    public function test_prepare_rejects_a_meeting_that_already_has_minutes(): void
    {
        $meeting = $this->importedMeeting();

        $this->expectException(CannotStartAiJob::class);
        $this->expectExceptionMessage('sudah punya notula');

        app(AiJobStarter::class)->prepare($meeting, ['upl_a']);
    }

    public function test_prepare_rejects_a_meeting_with_an_active_job(): void
    {
        $meeting = Meeting::factory()->create();
        AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Running]);

        $this->expectException(CannotStartAiJob::class);
        $this->expectExceptionMessage('masih punya pekerjaan AI');

        app(AiJobStarter::class)->prepare($meeting, ['upl_a']);
    }

    public function test_prepare_rejects_empty_or_duplicate_ids(): void
    {
        $meeting = Meeting::factory()->create();
        $starter = app(AiJobStarter::class);

        foreach ([[], ['upl_a', 'upl_a']] as $ids) {
            try {
                $starter->prepare($meeting, $ids);
                $this->fail('CannotStartAiJob seharusnya dilempar.');
            } catch (CannotStartAiJob) {
                // diharapkan
            }
        }

        $this->assertSame(0, AiJob::query()->count());
    }

    public function test_submit_sends_a_payload_that_passes_the_request_schema(): void
    {
        GlossaryTerm::query()->create(['term' => 'Brida', 'note' => 'Badan Riset dan Inovasi Daerah']);
        $meeting = Meeting::factory()->create();
        $this->fakeAi([
            'ai.test/v1/uploads/*' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
        ]);
        $starter = app(AiJobStarter::class);
        $job = $starter->prepare($meeting, ['upl_a']);

        $starter->submit($job);

        Http::assertSent(function (Request $r) use ($meeting, $job): bool {
            if ($r->method() !== 'POST') {
                return false;
            }
            $this->assertSame([], ContractSchema::errors('ai_job_request.schema.json', json_decode($r->body())));
            $this->assertStringContainsString('"options":{}', $r->body());
            $this->assertSame($meeting->id, $r->data()['meeting_id']);
            $this->assertSame(['upl_a'], $r->data()['upload_ids']);
            $this->assertSame([['term' => 'Brida', 'note' => 'Badan Riset dan Inovasi Daerah']], $r->data()['glossary']);
            $this->assertTrue($r->hasHeader('Idempotency-Key', "sinora-ai-job-{$job->meeting_id}-{$job->id}"));

            return true;
        });
    }

    public function test_an_idempotent_replay_with_a_final_status_is_stored_as_queued_and_left_to_polling(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeAi([
            'ai.test/v1/uploads/*' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'failed'], 200),
        ]);
        $starter = app(AiJobStarter::class);
        $job = $starter->prepare($meeting, ['upl_a']);

        $starter->submit($job);

        $job->refresh();
        $this->assertSame(AiJobStatus::Queued, $job->status);
        $this->assertNull($job->last_seq);

        $applied = app(AiJobSync::class)->apply($job, $this->jobStatus($meeting, 'job_9', [
            'status' => 'failed',
            'error' => ['code' => 'ASR_FAILED', 'message' => 'x', 'stage' => 'transcribe'],
            'seq' => 3,
        ]));

        $this->assertTrue($applied);
        $job->refresh();
        $this->assertSame(AiJobStatus::Failed, $job->status);
        $this->assertSame('ASR_FAILED', $job->error_code);
    }

    public function test_a_running_response_is_stored_as_running(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeAi([
            'ai.test/v1/uploads/*' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'running'], 200),
        ]);
        $starter = app(AiJobStarter::class);
        $job = $starter->prepare($meeting, ['upl_a']);

        $starter->submit($job);

        $this->assertSame(AiJobStatus::Running, $job->refresh()->status);
    }

    public function test_cancel_stale_pending_only_fails_old_unsent_jobs(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $old = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => null, 'created_at' => now()->subMinutes(11)]);
        $fresh = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => null, 'created_at' => now()->subMinutes(2)]);
        $sent = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => 'job_1', 'created_at' => now()->subMinutes(30)]);

        $count = app(AiJobStarter::class)->cancelStalePending($meeting);

        $this->assertSame(1, $count);
        $this->assertSame(AiJobStatus::Failed, $old->refresh()->status);
        $this->assertSame('SUBMIT_ABANDONED', $old->error_code);
        $this->assertSame(AiJobStatus::Pending, $fresh->refresh()->status);
        $this->assertSame(AiJobStatus::Pending, $sent->refresh()->status);
        $this->assertSame(MeetingStatus::Failed, $meeting->refresh()->status);
    }

    public function test_payload_with_participants_and_agenda_passes_the_request_schema(): void
    {
        $meeting = Meeting::factory()->create(['participants' => ['Kepala Bidang', 'Sekretaris'], 'agenda' => 'Pembahasan anggaran']);
        $job = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending, 'external_job_id' => null]);
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_a']);
        $job->recordings()->attach($recording->id, ['position' => 1]);

        $payload = app(AiJobStarter::class)->payload($job);

        $this->assertSame([], ContractSchema::errors('ai_job_request.schema.json', json_decode(json_encode($payload, JSON_THROW_ON_ERROR))));
        $this->assertSame(['Kepala Bidang', 'Sekretaris'], $payload['meeting']['participants']);
    }

    public function test_submit_stores_the_external_id_marks_the_meeting_processing_and_is_idempotent(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeAi([
            'ai.test/v1/uploads/*' => Http::response($this->uploadReady('upl_a', $meeting)),
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
        ]);
        $starter = app(AiJobStarter::class);
        $job = $starter->prepare($meeting, ['upl_a']);

        $starter->submit($job);
        $starter->submit($job);

        $job->refresh();
        $this->assertSame('job_9', $job->external_job_id);
        $this->assertSame(AiJobStatus::Queued, $job->status);
        $this->assertSame(MeetingStatus::Processing, $meeting->refresh()->status);
        Http::assertSentCount(2); // satu cek unggahan + satu POST /v1/jobs
    }
}
