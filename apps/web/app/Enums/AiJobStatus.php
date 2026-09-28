<?php

namespace App\Enums;

/**
 * Status pekerjaan AI di sisi web. `pending` hanya ada di web (job tercatat
 * tetapi belum diterima layanan AI); nilai lain cermin `AiJobStatus.status`
 * di `contracts/schemas/ai_job_status.schema.json`. Kolom database tetap
 * string agar nilai baru tidak butuh migrasi.
 */
enum AiJobStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }
}
