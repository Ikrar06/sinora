<?php

namespace App\Domain\Notulensi\Ai;

use App\Enums\AiJobStatus;
use App\Enums\UploadStatus;
use App\Models\Meeting;
use Throwable;

/**
 * URL audio rapat untuk pemutar peramban (A6.4, A6.6): playback job AI yang
 * selesai, atau rekaman yang siap diputar, dengan token scope `playback`
 * (paling lama 15 menit). Null bila tidak ada audio atau layanan AI belum
 * dikonfigurasi.
 */
final class PlaybackUrl
{
    /**
     * @param  string  $host  host yang dipakai peramban membuka web (lihat AiPublicUrl)
     */
    public function forMeeting(Meeting $meeting, string $host): ?string
    {
        $baseUrl = AiPublicUrl::for($host);
        if ($baseUrl === null) {
            return null;
        }

        try {
            // Di dalam try: penerbit token melempar AiServiceError bila AI_JWT_SECRET kosong.
            $tokens = app(AiTokenIssuer::class);

            $aiJob = $meeting->aiJobs()
                ->where('status', AiJobStatus::Succeeded)
                ->whereNotNull('external_job_id')
                ->latest()
                ->first();

            if ($aiJob !== null && is_string($aiJob->external_job_id) && $aiJob->external_job_id !== '') {
                return "{$baseUrl}/v1/jobs/".rawurlencode($aiJob->external_job_id).'/playback?token='.$tokens->issue($meeting->id, 'playback');
            }

            $recording = $meeting->recordings()
                ->where('upload_status', UploadStatus::Ready)
                ->where('playback_ready', true)
                ->first();

            if ($recording !== null && $recording->ai_upload_id !== '') {
                return "{$baseUrl}/v1/uploads/".rawurlencode($recording->ai_upload_id).'/playback?token='.$tokens->issue($meeting->id, 'playback');
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
