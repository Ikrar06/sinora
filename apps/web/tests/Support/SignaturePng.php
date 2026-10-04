<?php

namespace Tests\Support;

/**
 * PNG putih polos untuk tes tanda tangan, dibuat tanpa ekstensi GD.
 */
final class SignaturePng
{
    public static function bytes(int $width = 400, int $height = 150): string
    {
        $row = "\x00".str_repeat("\xff\xff\xff", $width);
        $data = (string) gzcompress(str_repeat($row, $height));

        return "\x89PNG\r\n\x1a\n"
            .self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .self::chunk('IDAT', $data)
            .self::chunk('IEND', '');
    }

    public static function dataUri(int $width = 400, int $height = 150): string
    {
        return 'data:image/png;base64,'.base64_encode(self::bytes($width, $height));
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
