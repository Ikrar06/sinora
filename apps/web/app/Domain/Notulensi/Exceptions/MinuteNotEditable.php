<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Hanya versi kerja yang boleh diubah. Versi yang sudah disimpan, diajukan
 * untuk tanda tangan, atau final tidak diubah; perubahan dilakukan lewat versi
 * baru (KF-12, KNF-06).
 */
final class MinuteNotEditable extends RuntimeException
{
    public function __construct(public readonly int $minuteId)
    {
        parent::__construct("Notula {$minuteId} bukan versi kerja dan tidak dapat diubah.");
    }
}
