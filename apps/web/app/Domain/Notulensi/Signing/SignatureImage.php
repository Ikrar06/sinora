<?php

namespace App\Domain\Notulensi\Signing;

use App\Domain\Notulensi\Exceptions\SigningNotAllowed;

/**
 * Gambar tanda tangan dari kanvas peramban (UC-08, KF-14): data URI PNG,
 * diperiksa tanpa ekstensi GD (ADR-004) agar hanya PNG asli dengan ukuran
 * wajar yang tersimpan. Kontrak `notula_pdf_data` memakai PNG data URI.
 */
final class SignatureImage
{
    public const MAX_BYTES = 512 * 1024;

    private const PREFIX = 'data:image/png;base64,';

    private const PNG_MAGIC = "\x89PNG\r\n\x1a\n";

    private function __construct(public readonly string $bytes) {}

    /**
     * @throws SigningNotAllowed
     */
    public static function fromDataUri(string $dataUri): self
    {
        if (! str_starts_with($dataUri, self::PREFIX)) {
            throw new SigningNotAllowed('Tanda tangan harus berupa gambar PNG.');
        }

        $encoded = substr($dataUri, strlen(self::PREFIX));
        if (strlen($encoded) > intdiv(self::MAX_BYTES * 4, 3) + 4) {
            throw new SigningNotAllowed('Gambar tanda tangan terlalu besar.');
        }

        $bytes = base64_decode($encoded, true);
        if ($bytes === false) {
            throw new SigningNotAllowed('Gambar tanda tangan rusak. Ulangi tanda tangan.');
        }

        return self::fromBytes($bytes);
    }

    /**
     * @throws SigningNotAllowed
     */
    public static function fromBytes(string $bytes): self
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new SigningNotAllowed('Gambar tanda tangan terlalu besar.');
        }

        if (! str_starts_with($bytes, self::PNG_MAGIC)) {
            throw new SigningNotAllowed('Tanda tangan harus berupa gambar PNG.');
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[2] !== IMAGETYPE_PNG) {
            throw new SigningNotAllowed('Gambar tanda tangan rusak. Ulangi tanda tangan.');
        }

        [$width, $height] = $info;
        if ($width < 50 || $height < 20 || $width > 4000 || $height > 2000) {
            throw new SigningNotAllowed('Ukuran gambar tanda tangan tidak wajar.');
        }

        return new self($bytes);
    }

    public function dataUri(): string
    {
        return self::PREFIX.base64_encode($this->bytes);
    }
}
