<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Rapat sudah punya notula, jadi hasil AI tidak diimpor lagi. Mencegah impor
 * ganda saat callback dan polling tiba bersamaan, dan melindungi suntingan
 * notulis. Kebijakan Proses Ulang setelah draf ada (KF-21) diputuskan terpisah.
 */
final class MinutesAlreadyExist extends RuntimeException
{
    public function __construct(public readonly string $meetingId)
    {
        parent::__construct("Rapat {$meetingId} sudah memiliki notula; hasil AI tidak diimpor ulang.");
    }
}
