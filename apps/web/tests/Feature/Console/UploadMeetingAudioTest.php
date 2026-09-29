<?php

namespace Tests\Feature\Console;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class UploadMeetingAudioTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
        config(['sinora.ai_jwt_secret' => 'rahasia-uji']);
        Sleep::fake();
        $this->dir = storage_path('framework/testing/unggah-perintah');
        File::ensureDirectoryExists($this->dir);
        File::put($this->dir.'/rapat.wav', 'abcdef');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_it_uploads_and_prints_the_upload_id_with_a_warning(): void
    {
        $meeting = Meeting::factory()->create();
        $this->fakeUpload($meeting);

        $this->artisan('sinora:ai-unggah', ['rapat' => $meeting->id, 'berkas' => $this->dir.'/rapat.wav'])
            ->expectsOutputToContain('bukan data rapat asli Brida')
            ->expectsOutputToContain('upload_id: upl_1')
            ->assertSuccessful();
    }

    public function test_with_process_it_continues_to_the_draft(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Scheduled)->create();
        $this->fakeUpload($meeting, [
            'ai.test/v1/jobs' => Http::response(['job_id' => 'job_9', 'status' => 'queued'], 202),
            'ai.test/v1/jobs/job_9' => Http::response($this->jobStatus($meeting, 'job_9', ['status' => 'succeeded', 'stage' => 'done', 'progress' => 1, 'seq' => 1])),
            'ai.test/v1/jobs/job_9/result' => Http::response($this->resultJson($meeting, 'job_9')),
        ]);

        $this->artisan('sinora:ai-unggah', ['rapat' => $meeting->id, 'berkas' => $this->dir.'/rapat.wav', '--proses' => true])
            ->expectsOutputToContain(route('meetings.editor', $meeting))
            ->assertSuccessful();

        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);
        $this->assertSame('rapat.wav', $meeting->recordings()->sole()->filename);
    }

    public function test_unknown_meeting_and_unsupported_file_fail(): void
    {
        $this->fakeAi([]);
        $this->artisan('sinora:ai-unggah', ['rapat' => '01J8Z6Q4X1ZZZZZZZZZZZZZZZZ', 'berkas' => $this->dir.'/rapat.wav'])->assertFailed();

        $meeting = Meeting::factory()->create();
        File::put($this->dir.'/catatan.txt', 'x');
        $this->artisan('sinora:ai-unggah', ['rapat' => $meeting->id, 'berkas' => $this->dir.'/catatan.txt'])
            ->expectsOutputToContain('tidak didukung')
            ->assertFailed();
    }

    public function test_it_fails_with_a_message_when_the_jwt_secret_is_missing(): void
    {
        $meeting = Meeting::factory()->create();
        config(['sinora.ai_jwt_secret' => null]);
        $this->fakeAi([]);

        $this->artisan('sinora:ai-unggah', ['rapat' => $meeting->id, 'berkas' => $this->dir.'/rapat.wav'])
            ->expectsOutputToContain('AI_JWT_SECRET belum diisi')
            ->assertFailed();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function fakeUpload(Meeting $meeting, array $extra = []): void
    {
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving', 'part_size_bytes' => 4]), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving'])),
            'ai.test/v1/uploads/upl_1/complete' => Http::response($this->uploadReady('upl_1', $meeting)),
            'ai.test/v1/uploads/upl_1' => Http::response($this->uploadReady('upl_1', $meeting)),
            ...$extra,
        ]);
    }
}
