<?php

namespace App\Listeners;

use App\Domain\Notulensi\Events\MinuteSignaturesCompleted;
use App\Jobs\PublishMinute;

/**
 * Tanda tangan lengkap → antrekan penerbitan PDF (UC-08 langkah 5, UC-09).
 * Didaftarkan lewat event discovery Laravel.
 */
class QueueMinutePublication
{
    public function handle(MinuteSignaturesCompleted $event): void
    {
        PublishMinute::dispatch($event->minute->id);
    }
}
