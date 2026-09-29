<?php

namespace App\Console\Commands;

use App\Domain\Notulensi\Ai\AiJobStarter;
use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Domain\Notulensi\Ai\StageLabel;
use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Enums\AiJobStatus;
use App\Jobs\ProcessRecording;
use App\Models\AiJob;
use App\Models\Meeting;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Throwable;

class ProcessMeetingAudio extends Command
{
    protected $signature = 'sinora:ai-proses
        {rapat : ID rapat (ULID)}
        {upload_ids* : Satu atau lebih upload_id berurutan}
        {--berkas= : Nama berkas untuk rekaman baru}
        {--tunggu : Pantau sampai selesai lalu impor}
        {--interval=5 : Detik antar-pemeriksaan}
        {--batas=1800 : Batas tunggu dalam detik}
        {--batalkan-pending : Batalkan pekerjaan AI yang macet sebelum terkirim (lebih dari 10 menit)}';

    protected $description = 'Kirim unggahan yang sudah siap di layanan AI untuk diproses menjadi draf notula';

    public function handle(): int
    {
        $meeting = Meeting::query()->find($this->argument('rapat'));
        if (! $meeting instanceof Meeting) {
            $this->error("Rapat {$this->argument('rapat')} tidak ditemukan.");

            return self::FAILURE;
        }

        try {
            $starter = app(AiJobStarter::class);
            $sync = app(AiJobSync::class);
        } catch (AiServiceError $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('batalkan-pending')) {
            $cancelled = $starter->cancelStalePending($meeting);
            if ($cancelled > 0) {
                $this->info("{$cancelled} pekerjaan AI macet dibatalkan.");
            }
        }

        /** @var list<string> $uploadIds */
        $uploadIds = array_values((array) $this->argument('upload_ids'));
        $filename = $this->option('berkas');

        try {
            $job = $starter->prepare($meeting, $uploadIds, is_string($filename) && $filename !== '' ? $filename : null);
        } catch (CannotStartAiJob|AiServiceError $e) {
            $this->error($e->getMessage());
            if ($meeting->aiJobs()->where('status', AiJobStatus::Pending)->whereNull('external_job_id')->exists()) {
                $this->line('Bila pekerjaan itu macet sebelum terkirim, jalankan ulang dengan --batalkan-pending.');
            }

            return self::FAILURE;
        }

        try {
            ProcessRecording::dispatchSync($job->id);
        } catch (Throwable $e) {
            $this->warn('Pengiriman ke layanan AI gagal: '.$e->getMessage());
        }

        $job->refresh();
        if ($job->status === AiJobStatus::Failed || $job->external_job_id === null) {
            return $this->failed($job);
        }

        $this->info("Pekerjaan AI {$job->external_job_id} dibuat.");

        if (! $this->option('tunggu')) {
            return self::SUCCESS;
        }

        return $this->wait($job, $sync);
    }

    private function wait(AiJob $job, AiJobSync $sync): int
    {
        $interval = max(1, (int) $this->option('interval'));
        $deadline = now()->addSeconds(max(1, (int) $this->option('batas')));
        $last = null;

        while (true) {
            try {
                $sync->refresh($job);
            } catch (AiServiceError $e) {
                $this->warn($e->getMessage());
            }
            $job->refresh();

            $line = StageLabel::for($job->stage).' '.(int) round($job->progress * 100).'%';
            if ($line !== $last) {
                $this->line('['.now()->format('H:i:s').'] '.$line);
                $last = $line;
            }

            if ($job->status === AiJobStatus::Failed) {
                return $this->failed($job);
            }
            if ($job->status === AiJobStatus::Succeeded && $job->result_imported_at !== null) {
                $this->info('Draf notula siap: '.route('meetings.editor', $job->meeting_id));

                return self::SUCCESS;
            }
            if (now()->greaterThanOrEqualTo($deadline)) {
                $this->warn('Belum selesai; polling terjadwal (sinora:ai-sinkron) akan melanjutkan.');

                return self::SUCCESS;
            }

            Sleep::for($interval)->seconds();
        }
    }

    private function failed(AiJob $job): int
    {
        $this->error('Pekerjaan AI gagal: '.($job->error_code ?? 'tidak diketahui').' - '.($job->error_message ?? 'pekerjaan belum terkirim ke layanan AI.'));

        return self::FAILURE;
    }
}
