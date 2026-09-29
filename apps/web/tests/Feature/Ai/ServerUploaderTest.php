<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiServiceError;
use App\Domain\Notulensi\Ai\ServerUploader;
use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class ServerUploaderTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
        config(['sinora.ai_jwt_secret' => 'rahasia-uji']);
        Sleep::fake(syncWithCarbon: true);
        $this->dir = storage_path('framework/testing/unggah-server');
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_file_is_sent_in_parts_and_completed_with_upload_scope_tokens(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.wav', '0123456789');
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving', 'part_size_bytes' => 4]), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving'])),
            'ai.test/v1/uploads/upl_1/complete' => Http::response($this->uploadReady('upl_1', $meeting)),
        ]);

        $uploadId = app(ServerUploader::class)->upload($meeting, $path);

        $this->assertSame('upl_1', $uploadId);

        $puts = Http::recorded(fn (Request $r): bool => $r->method() === 'PUT')->map(fn (array $pair): Request => $pair[0]);
        $this->assertSame(
            ['http://ai.test/v1/uploads/upl_1/parts/1', 'http://ai.test/v1/uploads/upl_1/parts/2', 'http://ai.test/v1/uploads/upl_1/parts/3'],
            $puts->map->url()->values()->all(),
        );
        $this->assertSame(['0123', '4567', '89'], $puts->map->body()->values()->all());

        Http::assertSent(fn (Request $r): bool => $r->url() === 'http://ai.test/v1/uploads'
            && $r->data() === ['meeting_id' => $meeting->id, 'filename' => 'rapat.wav', 'mime' => 'audio/wav', 'size_bytes' => 10]);
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/complete') && $r->data() === ['total_parts' => 3]);

        Http::recorded()->each(function (array $pair) use ($meeting): void {
            $bearer = substr($pair[0]->header('Authorization')[0], strlen('Bearer '));
            $claims = json_decode(base64_decode(strtr(explode('.', $bearer)[1], '-_', '+/')), true);
            $this->assertSame('upload', $claims['scope']);
            $this->assertSame($meeting->id, $claims['sub']);
        });
    }

    public function test_it_polls_the_status_until_the_upload_is_ready(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.mp3', 'abc');
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving']), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving'])),
            'ai.test/v1/uploads/upl_1/complete' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving'])),
            'ai.test/v1/uploads/upl_1' => Http::response($this->uploadReady('upl_1', $meeting)),
        ]);

        $this->assertSame('upl_1', app(ServerUploader::class)->upload($meeting, $path));
    }

    public function test_unsupported_extension_and_missing_file_are_rejected_without_requests(): void
    {
        $meeting = Meeting::factory()->create();
        $this->fakeAi([]);
        $uploader = app(ServerUploader::class);

        foreach ([$this->file('catatan.txt', 'x'), $this->dir.'/tidak-ada.wav', $this->file('kosong.wav', '')] as $path) {
            try {
                $uploader->upload($meeting, $path);
                $this->fail('CannotStartAiJob seharusnya dilempar.');
            } catch (CannotStartAiJob) {
                // diharapkan
            }
        }

        Http::assertNothingSent();
    }

    public function test_a_deleted_upload_stops_immediately_without_polling(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.wav', 'abc');
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving']), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving'])),
            'ai.test/v1/uploads/upl_1/complete' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'deleted'])),
        ]);

        try {
            app(ServerUploader::class)->upload($meeting, $path);
            $this->fail('CannotStartAiJob seharusnya dilempar.');
        } catch (CannotStartAiJob $e) {
            $this->assertStringContainsString('status deleted', $e->getMessage());
        }

        $this->assertCount(0, Http::recorded(fn (Request $r): bool => $r->method() === 'GET'));
    }

    public function test_a_failed_upload_stops_immediately(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.wav', 'abc');
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving']), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving'])),
            'ai.test/v1/uploads/upl_1/complete' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'failed'])),
        ]);

        $this->expectException(CannotStartAiJob::class);

        app(ServerUploader::class)->upload($meeting, $path);
    }

    public function test_an_upload_that_never_becomes_ready_gives_up_after_the_time_limit(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.wav', 'abc');
        $receiving = Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving']));
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving']), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => $receiving,
            'ai.test/v1/uploads/upl_1/complete' => $receiving,
            'ai.test/v1/uploads/upl_1' => $receiving,
        ]);

        try {
            app(ServerUploader::class)->upload($meeting, $path);
            $this->fail('CannotStartAiJob seharusnya dilempar.');
        } catch (CannotStartAiJob $e) {
            $this->assertStringContainsString('status receiving', $e->getMessage());
        }
    }

    public function test_a_transient_part_failure_is_retried_once(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.wav', '0123456789');
        $receiving = $this->uploadReady('upl_1', $meeting, ['status' => 'receiving']);
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving', 'part_size_bytes' => 4]), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::sequence()
                ->push('', 503)
                ->push($receiving)
                ->push($receiving)
                ->push($receiving),
            'ai.test/v1/uploads/upl_1/complete' => Http::response($this->uploadReady('upl_1', $meeting)),
        ]);

        $this->assertSame('upl_1', app(ServerUploader::class)->upload($meeting, $path));

        $this->assertCount(4, Http::recorded(fn (Request $r): bool => $r->method() === 'PUT'));
    }

    public function test_a_permanent_part_failure_is_not_retried(): void
    {
        $meeting = Meeting::factory()->create();
        $path = $this->file('rapat.wav', '0123456789');
        $this->fakeAi([
            'ai.test/v1/uploads' => Http::response($this->uploadReady('upl_1', $meeting, ['status' => 'receiving', 'part_size_bytes' => 4]), 201),
            'ai.test/v1/uploads/upl_1/parts/*' => Http::response(['error' => ['code' => 'upload_completed', 'message' => 'Sudah selesai']], 409),
        ]);

        try {
            app(ServerUploader::class)->upload($meeting, $path);
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('upload_completed', $e->errorCode);
        }

        $this->assertCount(1, Http::recorded(fn (Request $r): bool => $r->method() === 'PUT'));
    }

    private function file(string $name, string $contents): string
    {
        $path = $this->dir.'/'.$name;
        File::put($path, $contents);

        return $path;
    }
}
