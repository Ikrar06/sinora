<?php

namespace App\Domain\Notulensi\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien REST server → layanan AI (kontrak 2.1): Bearer `AI_API_KEY`.
 * Token JWT untuk peramban bukan urusan kelas ini. Respons yang bukan objek
 * JSON (mis. halaman HTML dari proksi) menjadi `invalid_response` yang dicoba ulang.
 */
final class AiServiceClient
{
    private const PART_TIMEOUT_SECONDS = 120;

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
        return $this->object($this->send(fn (PendingRequest $r): Response => $r->get('/v1/uploads/'.rawurlencode($uploadId))));
    }

    /**
     * Menghapus audio unggahan di layanan AI (kontrak 2.1): `204`, juga bila sudah
     * terhapus sebelumnya. `409 upload_in_use` selama ada job `queued` atau `running`
     * yang memakainya; pemanggil (mis. retensi) mencoba lagi di jadwal berikutnya.
     *
     * @throws AiServiceError termasuk `upload_in_use` (409) dan 404 untuk ID yang tidak ada
     */
    public function deleteUpload(string $uploadId): void
    {
        $this->send(fn (PendingRequest $r): Response => $r->delete('/v1/uploads/'.rawurlencode($uploadId)));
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

        $created = $this->object($response);
        if (! is_string($created['job_id'] ?? null) || $created['job_id'] === '') {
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
        return $this->object($this->send(fn (PendingRequest $r): Response => $r->get('/v1/jobs/'.rawurlencode($jobId))));
    }

    /**
     * Melanjutkan pekerjaan gagal dari tahap terakhir yang berhasil (KF-21).
     * `job_id` tetap sama dan `seq` terus naik; `409 job_not_failed` bila
     * pekerjaan tidak berstatus failed di layanan AI.
     *
     * @return array<string, mixed> isi `ai_job_status.schema.json`
     *
     * @throws AiServiceError
     */
    public function retryJob(string $jobId): array
    {
        return $this->object($this->send(fn (PendingRequest $r): Response => $r->post('/v1/jobs/'.rawurlencode($jobId).'/retry')));
    }

    /**
     * Hasil AiResult sebagai string mentah; divalidasi oleh `AiResultImporter::importJson`.
     *
     * @throws AiServiceError
     */
    public function jobResultJson(string $jobId): string
    {
        $response = $this->send(fn (PendingRequest $r): Response => $r->get('/v1/jobs/'.rawurlencode($jobId).'/result'));
        $body = $response->body();

        if (! str_starts_with(ltrim($body, "\xEF\xBB\xBF \t\r\n"), '{')) {
            throw $this->invalidResponse($response);
        }

        return $body;
    }

    /**
     * Membuat unggahan bertahap (JWT scope `upload`, `upload_create_request.schema.json`).
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws AiServiceError
     */
    public function createUpload(string $jwt, array $body): array
    {
        return $this->object($this->send(fn (PendingRequest $r): Response => $r->post('/v1/uploads', $body), $jwt));
    }

    /**
     * Mengirim satu bagian biner (idempoten sampai complete).
     *
     * @return array<string, mixed>
     *
     * @throws AiServiceError
     */
    public function putPart(string $jwt, string $uploadId, int $partNo, string $bytes): array
    {
        return $this->object($this->send(
            fn (PendingRequest $r): Response => $r
                ->timeout(self::PART_TIMEOUT_SECONDS)
                ->withBody($bytes, 'application/octet-stream')
                ->put('/v1/uploads/'.rawurlencode($uploadId).'/parts/'.$partNo),
            $jwt,
        ));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AiServiceError
     */
    public function completeUpload(string $jwt, string $uploadId, int $totalParts): array
    {
        return $this->object($this->send(
            fn (PendingRequest $r): Response => $r->post('/v1/uploads/'.rawurlencode($uploadId).'/complete', ['total_parts' => $totalParts]),
            $jwt,
        ));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws AiServiceError bila respons bukan objek JSON
     */
    private function object(Response $response): array
    {
        $json = $response->json();
        if (! is_array($json) || array_is_list($json)) {
            throw $this->invalidResponse($response);
        }

        return $json;
    }

    private function invalidResponse(Response $response): AiServiceError
    {
        return new AiServiceError($response->status(), 'invalid_response', 'Layanan AI mengirim respons yang bukan objek JSON.');
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @param  string|null  $token  JWT peramban; kosong berarti Bearer `AI_API_KEY`
     *
     * @throws AiServiceError
     */
    private function send(callable $call, ?string $token = null): Response
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($token ?? $this->apiKey)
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
