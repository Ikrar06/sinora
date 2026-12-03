<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\CallbackSignature;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\ContractSchema;
use Tests\Support\FakesAiService;
use Tests\TestCase;

/**
 * Callback AI → web (kontrak 2.1): HMAC atas `timestamp.body_mentah`, selisih jam ≤ 5 menit,
 * dan status dengan `seq` tidak lebih besar diabaikan.
 */
class AiCallbackTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    private const SECRET = 'rahasia-callback-uji';

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
        config(['sinora.ai_callback_secret' => self::SECRET]);
    }

    public function test_vektor_uji_kontrak_lolos_verifikasi(): void
    {
        $vector = ContractSchema::fixture('ai_callback_signed.example.json');
        $timestamp = (string) $vector['headers']['X-Sinora-Timestamp'];

        $this->assertTrue(CallbackSignature::valid(
            (string) $vector['callback_secret'],
            $timestamp,
            (string) $vector['headers']['X-Sinora-Signature'],
            (string) $vector['body'],
            (int) $timestamp + 60,
        ));
        $this->assertFalse(CallbackSignature::valid(
            (string) $vector['callback_secret'],
            $timestamp,
            (string) $vector['headers']['X-Sinora-Signature'],
            $vector['body'].' ',
            (int) $timestamp,
        ));
    }

    public function test_status_berjalan_diterapkan(): void
    {
        [$meeting, $job] = $this->submitted();

        $this->kirimCallback($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'transcribe', 'progress' => 0.4, 'seq' => 2]))
            ->assertOk()
            ->assertJson(['ok' => true, 'applied' => true]);

        $job->refresh();
        $this->assertSame(AiJobStatus::Running, $job->status);
        $this->assertSame('transcribe', $job->stage);
        $this->assertSame(2, $job->last_seq);
    }

    public function test_status_berhasil_langsung_mengimpor_hasil_setelah_respons(): void
    {
        [$meeting, $job] = $this->submitted(['status' => AiJobStatus::Running, 'last_seq' => 2]);
        $this->fakeAi([
            'ai.test/v1/jobs/job_x/result' => Http::response($this->resultJson($meeting, 'job_x'), 200),
        ]);

        $this->kirimCallback($this->jobStatus($meeting, 'job_x', ['status' => 'succeeded', 'stage' => 'done', 'progress' => 1, 'seq' => 3]))
            ->assertOk();

        $job->refresh();
        $this->assertSame(AiJobStatus::Succeeded, $job->status);
        $this->assertNotNull($job->result_imported_at);
        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);
    }

    public function test_impor_gagal_tidak_menggagalkan_callback(): void
    {
        [$meeting, $job] = $this->submitted(['status' => AiJobStatus::Running, 'last_seq' => 2]);
        $this->fakeAi(['ai.test/v1/jobs/job_x/result' => Http::response('', 503)]);

        $this->kirimCallback($this->jobStatus($meeting, 'job_x', ['status' => 'succeeded', 'stage' => 'done', 'progress' => 1, 'seq' => 3]))
            ->assertOk();

        $job->refresh();
        $this->assertSame(AiJobStatus::Succeeded, $job->status);
        $this->assertNull($job->result_imported_at, 'polling terjadwal yang mengimpor ulang');
    }

    public function test_seq_lama_diabaikan(): void
    {
        [$meeting, $job] = $this->submitted(['status' => AiJobStatus::Running, 'last_seq' => 5]);

        $this->kirimCallback($this->jobStatus($meeting, 'job_x', ['status' => 'failed', 'seq' => 4]))
            ->assertOk()
            ->assertJson(['applied' => false]);

        $this->assertSame(AiJobStatus::Running, $job->refresh()->status);
    }

    public function test_tanda_tangan_salah_ditolak(): void
    {
        [$meeting, $job] = $this->submitted();
        $body = $this->encode($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'seq' => 2]));

        $this->post401($body, (string) now()->getTimestamp(), CallbackSignature::sign('rahasia-lain', (string) now()->getTimestamp(), $body));
        $this->post401($body, (string) now()->getTimestamp(), null);
        $this->assertNull($job->refresh()->last_seq);
    }

    public function test_timestamp_lebih_dari_lima_menit_ditolak(): void
    {
        [$meeting, $job] = $this->submitted();
        $body = $this->encode($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'seq' => 2]));
        $lama = (string) now()->subSeconds(301)->getTimestamp();

        $this->post401($body, $lama, CallbackSignature::sign(self::SECRET, $lama, $body));
        $this->assertNull($job->refresh()->last_seq);
    }

    public function test_rahasia_kosong_menolak_semua_callback(): void
    {
        config(['sinora.ai_callback_secret' => '']);
        [$meeting] = $this->submitted();
        $body = $this->encode($this->jobStatus($meeting, 'job_x', ['status' => 'running', 'seq' => 2]));
        $now = (string) now()->getTimestamp();

        $this->post401($body, $now, CallbackSignature::sign('', $now, $body));
    }

    public function test_pekerjaan_tidak_dikenal_404(): void
    {
        $meeting = Meeting::factory()->create();

        $this->kirimCallback($this->jobStatus($meeting, 'job_tidak_ada', ['seq' => 1]))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'job_not_found');
    }

    public function test_objek_basi_tidak_menimpa_seq_yang_lebih_baru(): void
    {
        // Dua proses (callback dan polling) memegang salinan lama job yang sama.
        [$meeting, $job] = $this->submitted(['status' => AiJobStatus::Running, 'last_seq' => 2]);
        $basi = AiJob::query()->findOrFail($job->id);
        $sync = app(AiJobSync::class);

        $this->assertTrue($sync->apply($job, $this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'compose', 'seq' => 4])));
        $this->assertFalse($sync->apply($basi, $this->jobStatus($meeting, 'job_x', ['status' => 'running', 'stage' => 'transcribe', 'seq' => 3])));

        $job->refresh();
        $this->assertSame(4, $job->last_seq);
        $this->assertSame('compose', $job->stage);
        $this->assertSame(4, $basi->last_seq, 'objek basi disegarkan dari basis data');
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function kirimCallback(array $status): TestResponse
    {
        $body = $this->encode($status + ['event' => 'job.'.($status['status'] ?? 'updated')]);
        $timestamp = (string) now()->getTimestamp();

        return $this->call('POST', '/api/internal/ai/callback', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SINORA_TIMESTAMP' => $timestamp,
            'HTTP_X_SINORA_SIGNATURE' => CallbackSignature::sign(self::SECRET, $timestamp, $body),
        ], content: $body);
    }

    private function post401(string $body, string $timestamp, ?string $signature): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SINORA_TIMESTAMP' => $timestamp];
        if ($signature !== null) {
            $server['HTTP_X_SINORA_SIGNATURE'] = $signature;
        }

        $this->call('POST', '/api/internal/ai/callback', server: $server, content: $body)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_signature');
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function encode(array $status): string
    {
        return json_encode($status, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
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
