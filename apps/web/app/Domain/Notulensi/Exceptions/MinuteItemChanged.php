<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Teks bagian notula sudah berubah sejak mulai disunting, misalnya dari tab
 * atau perangkat lain. Perubahan ditolak agar tidak menimpa tanpa disadari.
 */
final class MinuteItemChanged extends RuntimeException
{
    public function __construct(public readonly int $itemId)
    {
        parent::__construct("Bagian notula {$itemId} sudah berubah sejak mulai disunting.");
    }
}
