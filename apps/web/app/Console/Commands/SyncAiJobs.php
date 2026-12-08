<?php

namespace App\Console\Commands;

use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Enums\AiJobStatus;
use App\Models\AiJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncAiJobs extends Command
{
    protected $signature = 'sinora:ai-sinkron';

    protected $description = 'Periksa status pekerjaan AI yang belum selesai dan impor hasilnya (polling terjadwal)';

    public function handle(): int
    {
        $jobs = AiJob::query()
            ->with('meeting')
            ->whereNotNull('external_job_id')
            ->where(function ($query): void {
                $query->whereIn('status', [AiJobStatus::Queued, AiJobStatus::Running])
                    ->orWhere(function ($query): void {
                        $query->where('status', AiJobStatus::Succeeded)->whereNull('result_imported_at');
                    });
            })
            ->orderBy('id')
            ->get();

        if ($jobs->isEmpty()) {
            $this->info('0 pekerjaan diperiksa, 0 berubah.');

            return self::SUCCESS;
        }

        try {
            $sync = app(AiJobSync::class);
        } catch (AiServiceError $e) {
            $this->error($e->getMessage());
            Log::warning('Polling pekerjaan AI dilewati: konfigurasi belum lengkap.', ['code' => $e->errorCode]);

            return self::FAILURE;
        }

        $changed = 0;
        foreach ($jobs as $job) {
            try {
                if ($sync->refresh($job)) {
                    $changed++;
                }
            } catch (AiServiceError $e) {
                $this->warn("Pekerjaan {$job->external_job_id}: {$e->getMessage()}");
                Log::warning('Polling pekerjaan AI gagal.', ['ai_job_id' => $job->id, 'code' => $e->errorCode]);
            } catch (Throwable $e) {
                report($e);
                $this->warn("Pekerjaan {$job->external_job_id}: galat tak terduga ({$e->getMessage()}).");
            }
        }

        $this->info("{$jobs->count()} pekerjaan diperiksa, {$changed} berubah.");

        return self::SUCCESS;
    }
}
