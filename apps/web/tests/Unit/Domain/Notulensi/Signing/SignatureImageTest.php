<?php

namespace Tests\Unit\Domain\Notulensi\Signing;

use App\Domain\Notulensi\Exceptions\SigningNotAllowed;
use App\Domain\Notulensi\Signing\SignatureImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SignaturePng;

/**
 * Gambar tanda tangan dari kanvas (UC-08): hanya PNG asli berukuran wajar,
 * diperiksa tanpa GD.
 */
class SignatureImageTest extends TestCase
{
    public function test_a_png_data_uri_is_accepted_and_round_trips(): void
    {
        $image = SignatureImage::fromDataUri(SignaturePng::dataUri());

        $this->assertSame(SignaturePng::bytes(), $image->bytes);
        $this->assertSame(SignaturePng::dataUri(), $image->dataUri());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidUris(): array
    {
        $jpegLike = 'data:image/png;base64,'.base64_encode("\xff\xd8\xff\xe0".str_repeat('a', 100));

        return [
            'bukan data uri png' => ['data:image/jpeg;base64,'.base64_encode(SignaturePng::bytes()), 'harus berupa gambar PNG'],
            'svg' => ['data:image/svg+xml;base64,'.base64_encode('<svg/>'), 'harus berupa gambar PNG'],
            'base64 rusak' => ['data:image/png;base64,***', 'rusak'],
            'isi bukan png' => [$jpegLike, 'harus berupa gambar PNG'],
            'png terpotong' => ['data:image/png;base64,'.base64_encode(substr(SignaturePng::bytes(), 0, 20)), 'rusak'],
            'terlalu kecil' => [SignaturePng::dataUri(10, 10), 'tidak wajar'],
            'terlalu lebar' => [SignaturePng::dataUri(5000, 100), 'tidak wajar'],
            'terlalu besar' => ['data:image/png;base64,'.str_repeat('A', 800 * 1024), 'terlalu besar'],
        ];
    }

    #[DataProvider('invalidUris')]
    public function test_invalid_images_are_rejected_with_a_user_message(string $uri, string $message): void
    {
        $this->expectException(SigningNotAllowed::class);
        $this->expectExceptionMessage($message);

        SignatureImage::fromDataUri($uri);
    }
}
