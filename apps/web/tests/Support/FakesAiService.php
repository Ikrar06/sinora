<?php

namespace Tests\Support;

use App\Models\Meeting;
use Illuminate\Support\Facades\Http;

/**
 * Bahan tes klien AI: konfigurasi layanan palsu dan respons yang dibangun dari
 * fixture kontrak. Tanpa jaringan (`Http::preventStrayRequests()`).
 */
trait FakesAiService
{
    protected function configureAi(): void
    {
        config([
            'sinora.ai_service_url' => 'http://ai.test',
            'sinora.ai_api_key' => 'kunci-uji',
            'sinora.ai_callback_url' => 'http://web.test/api/internal/ai/callback',
        ]);
    }

    /**
     * @param  array<string, mixed>|callable  $responses  pola URL → respons, seperti `Http::fake()`
     */
    protected function fakeAi(array|callable $responses): void
    {
        Http::preventStrayRequests();
        Http::fake($responses);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    protected function uploadReady(string $uploadId, Meeting $meeting, array $override = []): array
    {
        return [
            ...ContractSchema::fixture('upload_status_ready.example.json'),
            'upload_id' => $uploadId,
            'meeting_id' => $meeting->id,
            ...$override,
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    protected function jobStatus(Meeting $meeting, string $jobId, array $override = []): array
    {
        return [
            ...ContractSchema::fixture('ai_job_status.example.json'),
            'job_id' => $jobId,
            'meeting_id' => $meeting->id,
            ...$override,
        ];
    }

    /**
     * AiResult mentah (string) dari fixture, dengan `job_id` dan `meeting_id` disesuaikan.
     */
    protected function resultJson(Meeting $meeting, string $jobId = 'job_demo_001', ?callable $ubah = null): string
    {
        $object = json_decode((string) file_get_contents(ContractSchema::path('fixtures/ai_result.example.json')), flags: JSON_THROW_ON_ERROR);
        $object->meeting_id = $meeting->id;
        $object->job_id = $jobId;
        if ($ubah !== null) {
            $ubah($object);
        }

        return json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }
}
