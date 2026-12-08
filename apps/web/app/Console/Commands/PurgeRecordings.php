<?php

namespace App\Console\Commands;

use App\Domain\Notulensi\Ai\AiServiceClient;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Enums\MeetingStatus;
use App\Enums\UploadStatus;
use App\Models\Recording;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Retensi audio rapat (C5.6, KNF-07). Bila `retensi.audio_hari` diatur, audio rekaman dari rapat
 * berstatus final yang PDF-nya terbit lebih lama dari N hari dihapus di layanan AI
 * (`DELETE /v1/uploads/{id}`). Transkrip, notula, dan PDF tetap disimpan; web sendiri tidak
 * menyimpan audio. Unggahan yang masih dipakai pekerjaan AI (`409 upload_in_use`) dicoba lagi
 * pada jadwal berikutnya.
 */
class PurgeRecordings extends Command
{
    protected $signature = 'sinora:purge-recordings {--dry-run : Tampilkan rekaman yang akan dihapus tanpa menghapus}';

    protected $description = 'Hapus audio rekaman rapat final yang melewati masa simpan (retensi.audio_hari)';

    public function handle(): int
    {
        $days = Settings::get('retensi.audio_hari');
        if (! is_int($days) || $days < 1) {
            $this->info('Masa simpan audio tidak diatur; tidak ada rekaman yang dihapus.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $recordings = Recording::query()
            ->with('meeting')
            ->whereNull('purged_at')
            ->whereNotNull('ai_upload_id')
            ->where('upload_status', '!=', UploadStatus::Deleted)
            ->whereHas('meeting', fn (Builder $meeting) => $meeting
                ->where('status', MeetingStatus::Final)
                ->whereHas('publishedDocuments', fn (Builder $doc) => $doc->where('published_at', '<=', $cutoff)))
            ->orderBy('id')
            ->get();

        if ($recordings->isEmpty()) {
            $this->info("Tidak ada rekaman yang melewati masa simpan {$days} hari.");

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($recordings as $recording) {
                $this->line("Akan dihapus: {$recording->ai_upload_id} ({$recording->filename}, rapat {$recording->meeting_id})");
            }
            $this->info("{$recordings->count()} rekaman akan dihapus (dry run, tidak ada yang diubah).");

            return self::SUCCESS;
        }

        try {
            $client = AiServiceClient::fromConfig();
        } catch (AiServiceError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $purged = 0;
        $postponed = 0;
        foreach ($recordings as $recording) {
            try {
                $client->deleteUpload((string) $recording->ai_upload_id);
            } catch (AiServiceError $e) {
                if ($e->httpStatus !== 404) {
                    // 409 upload_in_use dan galat sementara: dicoba lagi pada jadwal berikutnya.
                    $postponed++;
                    $this->warn("Ditunda: {$recording->ai_upload_id} ({$e->errorCode})");
                    Log::warning('Retensi audio ditunda.', ['recording_id' => $recording->id, 'code' => $e->errorCode]);

                    continue;
                }
                // 404: unggahan sudah tidak ada di layanan AI; cukup tandai terhapus.
            }

            $recording->update([
                'purged_at' => now(),
                'upload_status' => UploadStatus::Deleted,
                'playback_ready' => false,
            ]);
            activity()
                ->performedOn($recording->meeting)
                ->event('recording_purged')
                ->withProperties(['recording_id' => $recording->id, 'upload_id' => $recording->ai_upload_id, 'retensi_hari' => $days])
                ->log('Audio rekaman dihapus (masa simpan habis)');
            $purged++;
        }

        $this->info("{$purged} rekaman dihapus, {$postponed} ditunda.");

        return self::SUCCESS;
    }
}
