<?php

namespace App\Domain\Notulensi\Ai;

use App\Domain\Notulensi\Exceptions\CannotRetryAiJob;
use App\Enums\AiJobStatus;
use App\Models\AiJob;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Melanjutkan pekerjaan AI yang gagal dari tahap terakhir yang berhasil
 * (KF-21, UC-05) lewat `POST /v1/jobs/{job_id}/retry`. `job_id` tetap sama;
 * status 202 diterapkan lewat `AiJobSync::apply()` sehingga `seq`, status
 * rapat, dan polling halaman mengikuti alur biasa.
 */
final class AiJobRetry
{
    public const NOT_RESUMABLE = 'Pemrosesan ini tidak dapat dilanjutkan. Gunakan Proses dari awal.';

    /** Galat audio: melanjutkan pasti gagal lagi, jadi rekaman perlu diganti. */
    private const AUDIO_ERRORS = ['AUDIO_NOT_FOUND', 'AUDIO_DECODE_FAILED', 'AUDIO_TOO_LONG'];

    public function __construct(
        private readonly AiServiceClient $client,
        private readonly AiJobSync $sync,
    ) {}

    /**
     * Pekerjaan gagal di layanan AI yang masih bisa dilanjutkan. Kegagalan di
     * sisi web (hasil ditolak validasi atau tidak ditemukan) terjadi setelah
     * layanan AI selesai (`stage` = `done`) atau sebelum pekerjaan terkirim
     * (`external_job_id` null); keduanya hanya bisa diproses dari awal.
     */
    public static function resumable(AiJob $job): bool
    {
        return $job->status === AiJobStatus::Failed
            && $job->external_job_id !== null
            && $job->stage !== 'done'
            && ! self::isAudioError($job);
    }

    public static function isAudioError(AiJob $job): bool
    {
        return in_array($job->error_code, self::AUDIO_ERRORS, true);
    }

    /**
     * @throws CannotRetryAiJob
     * @throws AiServiceError gangguan jaringan atau layanan AI
     */
    public function retry(AiJob $job, User $by): AiJob
    {
        $lock = Cache::lock("ai-job-sync:{$job->id}", 60);
        if (! $lock->get()) {
            throw new CannotRetryAiJob('Status pemrosesan sedang diperbarui. Coba lagi sebentar lagi.');
        }

        try {
            $job->refresh();
            $this->guard($job);

            $previous = ['stage' => $job->stage, 'code' => $job->error_code];

            try {
                $status = $this->client->retryJob((string) $job->external_job_id);
            } catch (AiServiceError $e) {
                if (in_array($e->httpStatus, [404, 409], true)) {
                    throw new CannotRetryAiJob(self::NOT_RESUMABLE, previous: $e);
                }

                throw $e;
            }

            // Callback `queued` bisa tiba lebih dulu dengan seq yang sama; status
            // diambil ulang bila respons 202 tidak lagi lebih baru.
            if (! $this->sync->apply($job, $status) && $job->refresh()->status === AiJobStatus::Failed) {
                $this->sync->apply($job, $this->client->jobStatus((string) $job->external_job_id));
            }

            activity()
                ->performedOn($job->meeting)
                ->causedBy($by)
                ->event('ai_job_retried')
                ->withProperties(['ai_job_id' => $job->id, 'stage' => $previous['stage'], 'code' => $previous['code']])
                ->log('Pemrosesan AI dilanjutkan');

            return $job->refresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * @throws CannotRetryAiJob
     */
    private function guard(AiJob $job): void
    {
        $meeting = $job->meeting;

        if ($meeting->minutes()->exists()) {
            throw new CannotRetryAiJob('Rapat ini sudah punya notula.');
        }

        $latest = $meeting->aiJobs()->latest('id')->value('id');
        if ($latest !== $job->id || $job->status !== AiJobStatus::Failed) {
            throw new CannotRetryAiJob('Hanya pemrosesan terakhir yang gagal yang dapat dilanjutkan.');
        }

        if (! self::resumable($job)) {
            throw new CannotRetryAiJob(self::isAudioError($job)
                ? 'Rekaman tidak dapat dibaca layanan AI. Unggah rekaman lain lalu proses dari awal.'
                : self::NOT_RESUMABLE);
        }
    }
}
