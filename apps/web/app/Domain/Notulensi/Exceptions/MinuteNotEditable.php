<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Notula yang sudah diajukan untuk tanda tangan atau final tidak boleh diubah;
 * perubahan dilakukan lewat versi baru (KNF-06).
 */
final class MinuteNotEditable extends RuntimeException
{
    public function __construct(public readonly int $minuteId)
    {
        parent::__construct("Notula {$minuteId} bukan draf dan tidak dapat diubah.");
    }
}
