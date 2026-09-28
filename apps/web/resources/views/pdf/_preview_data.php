<?php

/*
| Data pratinjau templat pdf.notula (ROLE_C_PLATFORM.md C7), dipakai rute pengembangan
| /dev/pdf-preview. Isi diambil dari fixture kontrak di root repo, sehingga berkas ini
| hanya berfungsi di lingkungan pengembangan (folder contracts/ tidak ikut ke hosting).
|
| Varian: 'lengkap' (tindak lanjut, QR) atau 'minimal' (dua penanda tangan, tanpa QR).
*/

use App\Domain\Notulensi\Pdf\NotulaPdfData;

return function (string $varian = 'lengkap'): NotulaPdfData {
    $berkas = $varian === 'minimal' ? 'notula_pdf_data.minimal.example.json' : 'notula_pdf_data.example.json';
    $path = base_path('../../contracts/fixtures/'.$berkas);

    if (! is_file($path)) {
        throw new RuntimeException("Fixture pratinjau tidak ditemukan: {$path}");
    }

    /** @var array<string, mixed> $data */
    $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    return NotulaPdfData::fromArray($data);
};
