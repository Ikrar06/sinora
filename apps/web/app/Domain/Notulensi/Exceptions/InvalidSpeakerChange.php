<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Perubahan pemetaan pembicara yang tidak valid (UC-06), misalnya menggabungkan
 * label ke dirinya sendiri atau ke label yang sudah digabung. Pesan ditujukan
 * kepada pengguna.
 */
final class InvalidSpeakerChange extends RuntimeException {}
