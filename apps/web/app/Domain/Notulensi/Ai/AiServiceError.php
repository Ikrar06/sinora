<?php

namespace App\Domain\Notulensi\Ai;

use RuntimeException;

/**
 * Galat dari layanan AI atau konfigurasinya. `httpStatus` 0 berarti gagal
 * koneksi atau konfigurasi belum lengkap.
 */
final class AiServiceError extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    /**
     * Galat 4xx (kecuali 408 dan 429) tidak akan berhasil bila diulang.
     */
    public function isPermanent(): bool
    {
        return $this->httpStatus >= 400
            && $this->httpStatus <= 499
            && ! in_array($this->httpStatus, [408, 429], true);
    }
}
