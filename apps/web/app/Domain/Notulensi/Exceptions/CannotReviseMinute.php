<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Versi revisi tidak bisa dibuat (rapat belum final atau sudah direvisi).
 * Pesan untuk pengguna.
 */
final class CannotReviseMinute extends RuntimeException {}
