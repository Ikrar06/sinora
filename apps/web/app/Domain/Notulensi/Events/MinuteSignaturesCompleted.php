<?php

namespace App\Domain\Notulensi\Events;

use App\Models\Minute;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Semua tanda tangan yang diwajibkan untuk satu versi notula sudah lengkap
 * (UC-08 langkah 5). Titik sambung penerbitan PDF (`PublishMinute`, KF-15).
 */
final class MinuteSignaturesCompleted
{
    use Dispatchable;

    public function __construct(public readonly Minute $minute) {}
}
