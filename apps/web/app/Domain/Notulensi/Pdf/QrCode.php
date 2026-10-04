<?php

namespace App\Domain\Notulensi\Pdf;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode as Generator;
use chillerlan\QRCode\QROptions;
use RuntimeException;

/**
 * QR verifikasi untuk PDF (KF-16): PNG data URI, karena DomPDF tidak andal
 * merender SVG (kontrak `verifikasi.qr_png_data_uri`). Dibuat lokal dengan
 * `chillerlan/php-qrcode` (GD), tanpa layanan eksternal.
 */
final class QrCode
{
    private const PREFIX = 'data:image/png;base64,';

    public static function pngDataUri(string $content): string
    {
        $options = new QROptions([
            // Di versi 5.0 `outputInterface` hanya berlaku untuk keluaran custom; bawaan selain ini SVG.
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'eccLevel' => EccLevel::M,
            'scale' => 6,
            'quietzoneSize' => 2,
            'outputBase64' => true,
        ]);

        $uri = (string) (new Generator($options))->render($content);
        if (! str_starts_with($uri, self::PREFIX)) {
            throw new RuntimeException('QR verifikasi tidak dihasilkan sebagai PNG.');
        }

        return $uri;
    }
}
