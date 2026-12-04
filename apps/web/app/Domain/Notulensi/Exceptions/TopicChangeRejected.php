<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Perubahan topik yang tidak dapat dijalankan (KF-23), misalnya topik tujuan
 * sama dengan topik asal atau pemisahan yang memindahkan semua butir. Pesan
 * ditujukan kepada pengguna.
 */
final class TopicChangeRejected extends RuntimeException {}
