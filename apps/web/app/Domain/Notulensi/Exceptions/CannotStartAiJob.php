<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Pekerjaan AI tidak bisa dibuat (unggahan belum siap, milik rapat lain,
 * rapat sudah punya notula, dan sebagainya). Pesan untuk operator.
 */
final class CannotStartAiJob extends RuntimeException {}
