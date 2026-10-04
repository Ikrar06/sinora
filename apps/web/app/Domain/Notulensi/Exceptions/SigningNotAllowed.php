<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Langkah tanda tangan notula yang tidak dapat dijalankan (UC-08), misalnya
 * masih ada bagian bertanda, penanda tangan bukan orang yang berhak, atau
 * gambar tanda tangan tidak sah. Pesan ditujukan kepada pengguna.
 */
final class SigningNotAllowed extends RuntimeException {}
