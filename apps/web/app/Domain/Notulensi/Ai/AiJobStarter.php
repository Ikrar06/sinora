<?php

namespace App\Domain\Notulensi\Ai;

use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use App\Models\AiJob;
use App\Models\GlossaryTerm;
use App\Models\Meeting;
use App\Models\Recording;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Membuat pekerjaan AI dalam dua langkah: `prepare()` (database dan
 * pemeriksaan unggahan) lalu `submit()` (POST /v1/jobs, dipanggil job antrean
 * `ProcessRecording`). `Idempotency-Key` = `sinora-ai-job-{meeting_id}-{ai_jobs.id}`.
 */
final class AiJobStarter
{
    public function __construct(
        private readonly AiServiceClient $client,
        private readonly AiJobFailures $failures = new AiJobFailures,
    ) {}

    /**
     * Menggagalkan pekerjaan `pending` rapat ini yang tidak pernah terkirim ke
     * layanan AI (mis. antrean mati), agar rapat bisa diproses lagi.
     *
     * @return int jumlah pekerjaan yang dibatalkan
     */
    public function cancelStalePending(Meeting $meeting, int $olderThanMinutes = 10): int
    {
        $stale = $meeting->aiJobs()
            ->where('status', AiJobStatus::Pending)
            ->whereNull('external_job_id')
            ->where('created_at', '<=', now()->subMinutes($olderThanMinutes))
            ->get();

        foreach ($stale as $job) {
            $this->failures->markFailed($job, 'SUBMIT_ABANDONED', 'Pekerjaan AI tidak pernah terkirim ke layanan AI; dibatalkan operator.');
        }

        return $stale->count();
    }

    /**
     * @param  list<string>  $uploadIds  urut sesuai urutan rekaman
     *
     * @throws CannotStartAiJob
     * @throws AiServiceError
     */
    public function prepare(Meeting $meeting, array $uploadIds, ?string $filename = null): AiJob
    {
        if ($uploadIds === [] || count($uploadIds) !== count(array_unique($uploadIds))) {
            throw new CannotStartAiJob('Isi minimal satu upload_id tanpa duplikat.');
        }

        if ($meeting->minutes()->exists()) {
            throw new CannotStartAiJob('Rapat ini sudah punya notula; pemrosesan ulang belum didukung.');
        }

        $active = $meeting->aiJobs()
            ->whereIn('status', [AiJobStatus::Pending, AiJobStatus::Queued, AiJobStatus::Running])
            ->first();
        if ($active instanceof AiJob) {
            throw new CannotStartAiJob("Rapat ini masih punya pekerjaan AI yang berjalan (#{$active->id}).");
        }

        /** @var array<string, array<string, mixed>> $uploads */
        $uploads = [];
        foreach ($uploadIds as $uploadId) {
            $upload = $this->client->uploadStatus($uploadId);

            if (($upload['meeting_id'] ?? null) !== $meeting->id) {
                throw new CannotStartAiJob("Unggahan {$uploadId} milik rapat lain.");
            }
            if (($upload['status'] ?? null) !== 'ready') {
                $status = is_string($upload['status'] ?? null) ? $upload['status'] : 'tidak diketahui';

                throw new CannotStartAiJob("Unggahan {$uploadId} belum siap (status {$status}).");
            }

            $foreign = Recording::query()->where('ai_upload_id', $uploadId)->where('meeting_id', '!=', $meeting->id)->exists();
            if ($foreign) {
                throw new CannotStartAiJob("Unggahan {$uploadId} sudah tercatat di rapat lain.");
            }

            $uploads[$uploadId] = $upload;
        }

        return DB::transaction(function () use ($meeting, $uploadIds, $uploads, $filename): AiJob {
            $job = $meeting->aiJobs()->create(['status' => AiJobStatus::Pending]);

            foreach ($uploadIds as $index => $uploadId) {
                $upload = $uploads[$uploadId];
                $recording = Recording::query()->firstOrNew(['ai_upload_id' => $uploadId]);

                if (! $recording->exists) {
                    $recording->meeting_id = $meeting->id;
                    $recording->source = RecordingSource::Upload;
                    $recording->filename = $filename === null
                        ? $uploadId
                        : (count($uploadIds) > 1 ? $filename.' ('.($index + 1).')' : $filename);
                    $recording->mime = 'application/octet-stream';
                }

                $recording->size_bytes = is_int($upload['received_bytes'] ?? null) ? $upload['received_bytes'] : null;
                $recording->duration_ms = is_int($upload['duration_ms'] ?? null) ? $upload['duration_ms'] : null;
                $recording->sha256 = is_string($upload['sha256'] ?? null) ? $upload['sha256'] : null;
                $recording->upload_status = UploadStatus::Ready;
                $recording->playback_ready = (bool) ($upload['playback_ready'] ?? false);
                $recording->save();

                $job->recordings()->attach($recording->id, ['position' => $index + 1]);
            }

            activity()
                ->performedOn($meeting)
                ->event('ai_job_created')
                ->withProperties(['ai_job_id' => $job->id, 'upload_ids' => $uploadIds])
                ->log('Pekerjaan AI dibuat');

            return $job;
        });
    }

    /**
     * Isi POST /v1/jobs (`ai_job_request.schema.json`).
     *
     * @return array<string, mixed>
     *
     * @throws AiServiceError bila `AI_CALLBACK_URL` kosong
     */
    public function payload(AiJob $job): array
    {
        $callbackUrl = config('sinora.ai_callback_url');
        if (! is_string($callbackUrl) || $callbackUrl === '') {
            throw new AiServiceError(0, 'not_configured', 'AI_CALLBACK_URL belum diisi.');
        }

        $meeting = $job->meeting;

        return [
            'meeting_id' => $meeting->id,
            'upload_ids' => $job->recordings()->pluck('ai_upload_id')->values()->all(),
            'language' => 'id',
            'meeting' => [
                'title' => $meeting->title,
                'date' => $meeting->date->toDateString(),
                'agenda' => $meeting->agenda,
                'participants' => $meeting->participants === null
                    ? null
                    : array_values(array_map('strval', $meeting->participants)),
                'participants_summary' => $meeting->participants_summary,
            ],
            'glossary' => GlossaryTerm::forAiJob(),
            'options' => new stdClass, // objek {} menurut skema, bukan []
            'callback_url' => $callbackUrl,
        ];
    }

    /**
     * Status dari POST /v1/jobs hanya dipakai untuk queued/running; replay
     * idempoten bisa membawa status akhir, yang diterapkan polling lewat `seq`.
     *
     * @throws AiServiceError
     */
    public function submit(AiJob $job): AiJob
    {
        if ($job->external_job_id !== null) {
            return $job;
        }

        $created = $this->client->createJob($this->payload($job), "sinora-ai-job-{$job->meeting_id}-{$job->id}");

        $job->update([
            'external_job_id' => $created['job_id'],
            'status' => $created['status'] === 'running' ? AiJobStatus::Running : AiJobStatus::Queued,
        ]);

        $meeting = $job->meeting;
        if (in_array($meeting->status, [MeetingStatus::Scheduled, MeetingStatus::Recording, MeetingStatus::Processing, MeetingStatus::Failed], true)) {
            $meeting->update(['status' => MeetingStatus::Processing]);
        }

        activity()
            ->performedOn($meeting)
            ->event('ai_job_submitted')
            ->withProperties(['ai_job_id' => $job->id, 'external_job_id' => $created['job_id']])
            ->log('Pekerjaan AI dikirim');

        return $job;
    }
}
