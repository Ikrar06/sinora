<?php

namespace App\Domain\Notulensi\Ai;

use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;

/**
 * Menandai pekerjaan AI gagal tanpa bergantung pada layanan AI, agar bisa
 * dipanggil saat konfigurasi AI kosong (misalnya dari `ProcessRecording::failed()`).
 */
final class AiJobFailures
{
    public function markFailed(AiJob $job, string $code, string $message): void
    {
        $job->update([
            'status' => AiJobStatus::Failed,
            'error_code' => $code,
            'error_message' => $message,
            'finished_at' => now(),
        ]);
        $job->meeting->update(['status' => MeetingStatus::Failed]);

        $this->logFailure($job, $code, $message, $job->stage);
    }

    public function logFailure(AiJob $job, mixed $code, mixed $message, mixed $stage): void
    {
        activity()
            ->performedOn($job->meeting)
            ->event('ai_job_failed')
            ->withProperties(['ai_job_id' => $job->id, 'code' => $code, 'message' => $message, 'stage' => $stage])
            ->log('Pekerjaan AI gagal');

        // Pemberitahuan tidak boleh menggagalkan pencatatan status.
        rescue(fn () => (new AiJobNotifier)->failed($job, is_string($code) ? $code : null));
    }
}
