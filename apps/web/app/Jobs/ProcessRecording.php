<?php

namespace App\Jobs;

use App\Domain\Notulensi\Ai\AiJobFailures;
use App\Domain\Notulensi\Ai\AiJobStarter;
use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Enums\AiJobStatus;
use App\Models\AiJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Mengirim pekerjaan AI berstatus `pending` ke layanan AI. Galat sementara
 * (5xx, 408, 429, koneksi) dicoba ulang; galat permanen langsung menggagalkan job.
 */
class ProcessRecording implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $aiJobId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    /**
     * @throws AiServiceError galat sementara, agar dicoba ulang
     */
    public function handle(AiJobStarter $starter, AiJobSync $sync): void
    {
        $job = AiJob::query()->find($this->aiJobId);
        if (! $job instanceof AiJob || $job->external_job_id !== null || $job->status !== AiJobStatus::Pending) {
            return;
        }

        try {
            $starter->submit($job);
        } catch (AiServiceError $e) {
            if (! $e->isPermanent()) {
                throw $e;
            }

            $sync->markFailed($job, $e->errorCode, $e->getMessage());
        }
    }

    public function failed(?Throwable $e): void
    {
        $job = AiJob::query()->find($this->aiJobId);
        if (! $job instanceof AiJob || $job->status !== AiJobStatus::Pending) {
            return;
        }

        $code = $e instanceof AiServiceError ? $e->errorCode : 'INTERNAL';
        $message = $e instanceof AiServiceError
            ? $e->getMessage()
            : 'Pekerjaan AI gagal dikirim karena galat internal.';

        (new AiJobFailures)->markFailed($job, $code, $message);
    }
}
