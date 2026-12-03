<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\CallbackSignature;
use App\Enums\AiJobStatus;
use App\Http\Controllers\Controller;
use App\Models\AiJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Callback status pekerjaan dari layanan AI (kontrak 2.1, B6.2). Best effort:
 * polling `sinora:ai-sinkron` tetap menjadi cadangan. Isi = `ai_job_status.schema.json` + `event`.
 */
class AiCallbackController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = config('sinora.ai_callback_secret');
        $body = $request->getContent();

        if (! CallbackSignature::valid(
            is_string($secret) ? $secret : '',
            $request->header(CallbackSignature::TIMESTAMP_HEADER),
            $request->header(CallbackSignature::SIGNATURE_HEADER),
            $body,
            now()->getTimestamp(),
        )) {
            Log::warning('Callback AI ditolak: tanda tangan atau waktu tidak sah.', ['ip' => $request->ip()]);

            return $this->error(401, 'invalid_signature', 'Tanda tangan callback tidak sah atau kedaluwarsa.');
        }

        $status = json_decode($body, true);
        if (! is_array($status) || ! is_string($status['job_id'] ?? null)) {
            return $this->error(422, 'invalid_payload', 'Isi callback bukan status pekerjaan AI.');
        }

        $job = AiJob::query()->where('external_job_id', $status['job_id'])->first();
        if ($job === null) {
            return $this->error(404, 'job_not_found', 'Pekerjaan AI tidak dikenal.');
        }

        $applied = app(AiJobSync::class)->apply($job, $status);

        if ($job->status === AiJobStatus::Succeeded && $job->result_imported_at === null) {
            // Impor setelah respons terkirim agar callback tidak menunggu unduhan hasil.
            // Bila gagal, polling terjadwal mengimpor ulang.
            $jobId = $job->id;
            dispatch(function () use ($jobId): void {
                $job = AiJob::query()->find($jobId);
                if ($job === null || $job->result_imported_at !== null) {
                    return;
                }
                try {
                    app(AiJobSync::class)->importResult($job);
                } catch (Throwable $e) {
                    Log::warning('Impor hasil AI dari callback gagal; menunggu polling.', ['ai_job_id' => $jobId, 'error' => $e->getMessage()]);
                }
            })->afterResponse();
        }

        return response()->json(['ok' => true, 'applied' => $applied]);
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
