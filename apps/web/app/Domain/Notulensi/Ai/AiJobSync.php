<?php

namespace App\Domain\Notulensi\Ai;

use App\Domain\Notulensi\Exceptions\InvalidAiResult;
use App\Domain\Notulensi\Exceptions\MinutesAlreadyExist;
use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\AiJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Menyelaraskan `ai_jobs` dengan status dari layanan AI, lewat polling
 * (`refresh`) atau callback (`apply`), dan mengimpor hasil yang selesai.
 * Status dengan `seq` yang tidak lebih besar dari `last_seq` diabaikan.
 */
final class AiJobSync
{
    public function __construct(
        private readonly AiServiceClient $client,
        private readonly AiResultImporter $importer,
    ) {}

    /**
     * @return bool ada perubahan
     *
     * @throws AiServiceError
     */
    public function refresh(AiJob $job): bool
    {
        if ($job->external_job_id === null) {
            return false;
        }

        $changed = false;
        if (! $job->status->isFinished()) {
            $changed = $this->apply($job, $this->client->jobStatus($job->external_job_id));
        }

        if ($job->status === AiJobStatus::Succeeded && $job->result_imported_at === null) {
            $this->importResult($job);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $status  isi `ai_job_status.schema.json`
     * @return bool status diterapkan
     */
    public function apply(AiJob $job, array $status): bool
    {
        if (($status['job_id'] ?? null) !== $job->external_job_id || ($status['meeting_id'] ?? null) !== $job->meeting_id) {
            Log::warning('Status AI diabaikan: job_id atau meeting_id tidak cocok.', ['ai_job_id' => $job->id]);

            return false;
        }

        $seq = $status['seq'] ?? null;
        $new = is_string($status['status'] ?? null) ? AiJobStatus::tryFrom($status['status']) : null;
        if (! is_int($seq) || $seq < 1 || $seq <= ($job->last_seq ?? 0) || $new === null || $new === AiJobStatus::Pending) {
            return false;
        }

        $error = is_array($status['error'] ?? null) ? $status['error'] : null;

        $job->update([
            'status' => $new,
            'stage' => is_string($status['stage'] ?? null) ? $status['stage'] : null,
            'progress' => max(0.0, min(1.0, (float) ($status['progress'] ?? 0))),
            'started_at' => $this->time($status['started_at'] ?? null),
            'finished_at' => $this->time($status['finished_at'] ?? null),
            'last_seq' => $seq,
            'error_code' => is_string($error['code'] ?? null) ? $error['code'] : null,
            'error_message' => is_string($error['message'] ?? null) ? $error['message'] : null,
        ]);

        $meeting = $job->meeting;
        if ($new === AiJobStatus::Queued || $new === AiJobStatus::Running) {
            if (in_array($meeting->status, [MeetingStatus::Scheduled, MeetingStatus::Recording, MeetingStatus::Processing, MeetingStatus::Failed], true)) {
                $meeting->update(['status' => MeetingStatus::Processing]);
            }
        } elseif ($new === AiJobStatus::Failed) {
            $meeting->update(['status' => MeetingStatus::Failed]);
            $this->logFailure($job, $error['code'] ?? null, $error['message'] ?? null, $error['stage'] ?? null);
        }

        return true;
    }

    /**
     * @throws AiServiceError
     */
    public function importResult(AiJob $job): void
    {
        $json = $this->client->jobResultJson((string) $job->external_job_id);
        $meeting = $job->meeting;

        try {
            $this->importer->importJson($meeting, $json, $job);
        } catch (InvalidAiResult $e) {
            $this->markFailed($job, 'LLM_INVALID_OUTPUT', 'Hasil AI ditolak: '.implode('; ', array_slice($e->problems, 0, 5)));
            activity()
                ->performedOn($meeting)
                ->event('ai_result_rejected')
                ->withProperties(['ai_job_id' => $job->id, 'problems' => array_slice($e->problems, 0, 50)])
                ->log('Hasil AI ditolak');
        } catch (MinutesAlreadyExist) {
            $job->update(['result_imported_at' => now()]);
            activity()
                ->performedOn($meeting)
                ->event('ai_result_skipped')
                ->withProperties(['ai_job_id' => $job->id])
                ->log('Hasil AI dilewati: rapat sudah punya notula');
        }
    }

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

    private function logFailure(AiJob $job, mixed $code, mixed $message, mixed $stage): void
    {
        activity()
            ->performedOn($job->meeting)
            ->event('ai_job_failed')
            ->withProperties(['ai_job_id' => $job->id, 'code' => $code, 'message' => $message, 'stage' => $stage])
            ->log('Pekerjaan AI gagal');
    }

    private function time(mixed $value): ?Carbon
    {
        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }
}
