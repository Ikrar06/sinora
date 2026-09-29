<?php

namespace App\Console\Commands;

use App\Domain\Notulensi\Ai\AiServiceError;
use App\Domain\Notulensi\Ai\ServerUploader;
use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Models\Meeting;
use Illuminate\Console\Command;

class UploadMeetingAudio extends Command
{
    protected $signature = 'sinora:ai-unggah
        {rapat : ID rapat (ULID)}
        {berkas : Path berkas audio}
        {--proses : Lanjutkan dengan sinora:ai-proses --tunggu}';

    protected $description = 'Unggah berkas audio dari server ke layanan AI (uji integrasi), lalu opsional proses menjadi draf notula';

    public function handle(): int
    {
        $meeting = Meeting::query()->find($this->argument('rapat'));
        if (! $meeting instanceof Meeting) {
            $this->error("Rapat {$this->argument('rapat')} tidak ditemukan.");

            return self::FAILURE;
        }

        $this->warn('Pastikan rekaman bukan data rapat asli Brida bila AI diakses lewat Funnel publik.');

        try {
            $uploader = app(ServerUploader::class);
        } catch (AiServiceError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $path = (string) $this->argument('berkas');

        try {
            $uploadId = $uploader->upload($meeting, $path);
        } catch (CannotStartAiJob|AiServiceError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("upload_id: {$uploadId}");

        if (! $this->option('proses')) {
            return self::SUCCESS;
        }

        return $this->call('sinora:ai-proses', [
            'rapat' => $meeting->id,
            'upload_ids' => [$uploadId],
            '--berkas' => basename($path),
            '--tunggu' => true,
        ]);
    }
}
