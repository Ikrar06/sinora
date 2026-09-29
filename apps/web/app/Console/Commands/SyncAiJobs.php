<?php

namespace App\Console\Commands;

use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Enums\AiJobStatus;
use App\Models\AiJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncAiJobs extends Command
{
    protected $signature = 'sinora:ai-sinkron';

    protected $description = 'Periksa status pekerjaan AI yang belum selesai dan impor hasilnya (polling terjadwal)';

    public function handle(AiJobSync $sync): int
    {
        $jobs = AiJob::query()
            ->whereNotNull('external_job_id')
            ->where(function ($query): void {
                $query->whereIn('status', [AiJobStatus::Queued, AiJobStatus::Running])
                    ->orWhere(function ($query): void {
                        $query->where('status', AiJobStatus::Succeeded)->whereNull('result_imported_at');
                    });
            })
            ->get();

        $changed = 0;
        foreach ($jobs as $job) {
            try {
                if ($sync->refresh($job)) {
                    $changed++;
                }
            } catch (AiServiceError $e) {
                $this->warn("Pekerjaan {$job->external_job_id}: {$e->getMessage()}");
                Log::warning('Polling pekerjaan AI gagal.', ['ai_job_id' => $job->id, 'code' => $e->errorCode]);
            }
        }

        $this->info("{$jobs->count()} pekerjaan diperiksa, {$changed} berubah.");

        return self::SUCCESS;
    }
}
