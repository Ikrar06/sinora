<?php

namespace App\Domain\Notulensi\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien REST server → layanan AI (kontrak 2.1): Bearer `AI_API_KEY`.
 * Token JWT untuk peramban bukan urusan kelas ini.
 */
final class AiServiceClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeoutSeconds = 20,
    ) {}

    /**
     * @throws AiServiceError bila `AI_SERVICE_URL` atau `AI_API_KEY` kosong
     */
    public static function fromConfig(): self
    {
        $url = config('sinora.ai_service_url');
        $key = config('sinora.ai_api_key');

        if (! is_string($url) || $url === '' || ! is_string($key) || $key === '') {
            throw new AiServiceError(0, 'not_configured', 'AI_SERVICE_URL atau AI_API_KEY belum diisi.');
        }

        return new self($url, $key);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AiServiceError
     */
    public function uploadStatus(string $uploadId): array
    {
        return $this->send(fn (PendingRequest $r): Response => $r->get('/v1/uploads/'.rawurlencode($uploadId)))->json();
    }

    /**
     * @param  array<string, mixed>  $payload  isi `ai_job_request.schema.json`
     * @return array{job_id: string, status: string}
     *
     * @throws AiServiceError
     */
    public function createJob(array $payload, string $idempotencyKey): array
    {
        $response = $this->send(fn (PendingRequest $r): Response => $r
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/v1/jobs', $payload));

        $created = $response->json();
        if (! is_array($created) || ! is_string($created['job_id'] ?? null) || $created['job_id'] === '') {
            throw new AiServiceError($response->status(), 'invalid_response', 'Layanan AI tidak mengembalikan job_id.');
        }

        return ['job_id' => $created['job_id'], 'status' => (string) ($created['status'] ?? 'queued')];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AiServiceError
     */
    public function jobStatus(string $jobId): array
    {
        return $this->send(fn (PendingRequest $r): Response => $r->get('/v1/jobs/'.rawurlencode($jobId)))->json();
    }

    /**
     * Hasil AiResult sebagai string mentah; divalidasi oleh `AiResultImporter::importJson`.
     *
     * @throws AiServiceError
     */
    public function jobResultJson(string $jobId): string
    {
        return $this->send(fn (PendingRequest $r): Response => $r->get('/v1/jobs/'.rawurlencode($jobId).'/result'))->body();
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws AiServiceError
     */
    private function send(callable $call): Response
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeoutSeconds)
            ->connectTimeout(5);

        try {
            $response = $call($request);
        } catch (ConnectionException) {
            throw new AiServiceError(0, 'connection_failed', 'Layanan AI tidak dapat dihubungi.');
        }

        if ($response->failed()) {
            $status = $response->status();
            $json = $response->json();
            $error = is_array($json) && is_array($json['error'] ?? null) ? $json['error'] : [];

            throw new AiServiceError(
                $status,
                is_string($error['code'] ?? null) ? $error['code'] : "http_{$status}",
                is_string($error['message'] ?? null) ? $error['message'] : "Layanan AI menjawab {$status}.",
            );
        }

        return $response;
    }
}
