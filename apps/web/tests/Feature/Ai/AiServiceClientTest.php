<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiServiceClient;
use App\Domain\Notulensi\Ai\AiServiceError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakesAiService;
use Tests\TestCase;

class AiServiceClientTest extends TestCase
{
    use FakesAiService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_requests_carry_bearer_accept_and_idempotency_headers(): void
    {
        $this->fakeAi(['ai.test/v1/jobs' => Http::response(['job_id' => 'job_1', 'status' => 'queued'], 202)]);

        $created = AiServiceClient::fromConfig()->createJob(['meeting_id' => 'm'], 'kunci-1');

        $this->assertSame(['job_id' => 'job_1', 'status' => 'queued'], $created);
        Http::assertSent(fn (Request $r): bool => $r->url() === 'http://ai.test/v1/jobs'
            && $r->hasHeader('Authorization', 'Bearer kunci-uji')
            && $r->hasHeader('Accept', 'application/json')
            && $r->hasHeader('Idempotency-Key', 'kunci-1'));
    }

    public function test_delete_upload_sends_delete_with_the_api_key_and_accepts_204(): void
    {
        $this->fakeAi(['ai.test/v1/uploads/upl_1' => Http::response(null, 204)]);

        AiServiceClient::fromConfig()->deleteUpload('upl_1');

        Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE'
            && $r->url() === 'http://ai.test/v1/uploads/upl_1'
            && $r->hasHeader('Authorization', 'Bearer kunci-uji'));
    }

    public function test_delete_upload_in_use_is_a_409_error(): void
    {
        $this->fakeAi(['ai.test/v1/uploads/upl_1' => Http::response(['error' => ['code' => 'upload_in_use', 'message' => 'Masih dipakai']], 409)]);

        try {
            AiServiceClient::fromConfig()->deleteUpload('upl_1');
            $this->fail('Seharusnya AiServiceError.');
        } catch (AiServiceError $e) {
            $this->assertSame(409, $e->httpStatus);
            $this->assertSame('upload_in_use', $e->errorCode);
        }
    }

    public function test_retry_posts_to_the_same_job_with_the_api_key(): void
    {
        $this->fakeAi(['ai.test/v1/jobs/job_1/retry' => Http::response(['job_id' => 'job_1', 'status' => 'queued', 'seq' => 9], 202)]);

        $status = AiServiceClient::fromConfig()->retryJob('job_1');

        $this->assertSame(['job_id' => 'job_1', 'status' => 'queued', 'seq' => 9], $status);
        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
            && $r->url() === 'http://ai.test/v1/jobs/job_1/retry'
            && $r->hasHeader('Authorization', 'Bearer kunci-uji'));
    }

    public function test_retry_of_a_job_that_is_not_failed_is_a_409_error(): void
    {
        $this->fakeAi(['ai.test/v1/jobs/job_1/retry' => Http::response(['error' => ['code' => 'job_not_failed', 'message' => 'Pekerjaan tidak dalam status failed.']], 409)]);

        try {
            AiServiceClient::fromConfig()->retryJob('job_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame(409, $e->httpStatus);
            $this->assertSame('job_not_failed', $e->errorCode);
        }
    }

    public function test_create_job_accepts_both_202_and_200(): void
    {
        $this->fakeAi(['ai.test/v1/jobs' => Http::sequence()
            ->push(['job_id' => 'job_1', 'status' => 'queued'], 202)
            ->push(['job_id' => 'job_1', 'status' => 'running'], 200)]);
        $client = AiServiceClient::fromConfig();

        $this->assertSame('queued', $client->createJob([], 'k')['status']);
        $this->assertSame('running', $client->createJob([], 'k')['status']);
    }

    public function test_create_job_rejects_a_response_without_job_id(): void
    {
        $this->fakeAi(['ai.test/v1/jobs' => Http::response(['status' => 'queued'], 202)]);

        try {
            AiServiceClient::fromConfig()->createJob([], 'k');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('invalid_response', $e->errorCode);
        }
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function errorStatuses(): array
    {
        return [
            '409 permanen' => [409, true],
            '404 permanen' => [404, true],
            '503 sementara' => [503, false],
            '429 sementara' => [429, false],
            '408 sementara' => [408, false],
        ];
    }

    #[DataProvider('errorStatuses')]
    public function test_error_responses_are_mapped_with_the_api_code(int $status, bool $permanent): void
    {
        $this->fakeAi(['ai.test/v1/uploads/*' => Http::response(['error' => ['code' => 'upload_not_ready', 'message' => 'Belum siap']], $status)]);

        try {
            AiServiceClient::fromConfig()->uploadStatus('upl_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame($status, $e->httpStatus);
            $this->assertSame('upload_not_ready', $e->errorCode);
            $this->assertSame('Belum siap', $e->getMessage());
            $this->assertSame($permanent, $e->isPermanent());
        }
    }

    public function test_error_without_a_body_falls_back_to_the_http_status(): void
    {
        $this->fakeAi(['ai.test/v1/jobs/*' => Http::response('', 502)]);

        try {
            AiServiceClient::fromConfig()->jobStatus('job_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('http_502', $e->errorCode);
            $this->assertFalse($e->isPermanent());
        }
    }

    public function test_connection_failure_becomes_a_non_permanent_error_with_status_zero(): void
    {
        $this->fakeAi(fn () => throw new ConnectionException('x'));

        try {
            AiServiceClient::fromConfig()->jobStatus('job_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame(0, $e->httpStatus);
            $this->assertSame('connection_failed', $e->errorCode);
            $this->assertFalse($e->isPermanent());
        }
    }

    public function test_missing_configuration_is_reported(): void
    {
        config(['sinora.ai_api_key' => null]);

        try {
            AiServiceClient::fromConfig();
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('not_configured', $e->errorCode);
        }
    }

    public function test_result_is_returned_as_the_raw_body(): void
    {
        $raw = '{"job_id":"job_1","timings_ms":{}}';
        $this->fakeAi(['ai.test/v1/jobs/job_1/result' => Http::response($raw, 200, ['Content-Type' => 'application/json'])]);

        $this->assertSame($raw, AiServiceClient::fromConfig()->jobResultJson('job_1'));
    }

    public function test_a_non_object_json_body_is_a_retryable_invalid_response(): void
    {
        $this->fakeAi(['ai.test/v1/jobs/job_1' => Http::response('<html>proksi</html>', 200)]);

        try {
            AiServiceClient::fromConfig()->jobStatus('job_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('invalid_response', $e->errorCode);
            $this->assertFalse($e->isPermanent());
        }
    }

    public function test_an_empty_body_is_an_invalid_response(): void
    {
        $this->fakeAi(['ai.test/v1/uploads/upl_1' => Http::response('', 200)]);

        try {
            AiServiceClient::fromConfig()->uploadStatus('upl_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('invalid_response', $e->errorCode);
        }
    }

    public function test_an_html_result_is_an_invalid_response(): void
    {
        $this->fakeAi(['ai.test/v1/jobs/job_1/result' => Http::response('<html>proksi</html>', 200)]);

        try {
            AiServiceClient::fromConfig()->jobResultJson('job_1');
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('invalid_response', $e->errorCode);
        }
    }

    public function test_a_result_with_a_bom_is_returned_untouched(): void
    {
        $raw = "\xEF\xBB\xBF".'{"job_id":"job_1"}';
        $this->fakeAi(['ai.test/v1/jobs/job_1/result' => Http::response($raw, 200)]);

        $this->assertSame($raw, AiServiceClient::fromConfig()->jobResultJson('job_1'));
    }

    public function test_ids_in_paths_are_url_encoded(): void
    {
        $this->fakeAi(['ai.test/*' => Http::response(['ok' => true])]);

        AiServiceClient::fromConfig()->jobStatus('a/b');

        Http::assertSent(fn (Request $r): bool => $r->url() === 'http://ai.test/v1/jobs/a%2Fb');
    }
}
