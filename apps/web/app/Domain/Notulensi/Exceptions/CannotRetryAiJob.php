<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Pekerjaan AI tidak bisa dilanjutkan dari tahap terakhir (bukan pekerjaan
 * terakhir, tidak gagal, belum pernah terkirim, rapat sudah punya notula, atau
 * ditolak layanan AI). Pesan untuk pengguna.
 */
final class CannotRetryAiJob extends RuntimeException {}
