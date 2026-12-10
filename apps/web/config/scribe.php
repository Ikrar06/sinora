<?php

/*
 * Dokumentasi API baca-saja (KF-17, T11) dibuat dengan Scribe: `composer docs:api`
 * menulis HTML statis, koleksi Postman, dan OpenAPI ke `docs/api/` di akar repo.
 *
 * Scribe hanya dependensi pengembangan. Di server (composer install --no-dev)
 * kelasnya tidak ada, jadi berkas ini mengembalikan konfigurasi kosong.
 */

use Knuckles\Scribe\Config\AuthIn;
use Knuckles\Scribe\Config\Defaults;
use Knuckles\Scribe\Extracting\Strategies;

use function Knuckles\Scribe\Config\removeStrategies;

if (! class_exists(Defaults::class)) {
    return [];
}

return [
    'title' => 'API SINORA',
    'description' => 'API untuk sistem lain (misalnya SIGAP): mencari rapat, mengambil notula, mengunduh PDF bertanda tangan, dan membuat rapat.',
    'intro_text' => <<<'INTRO'
        API ini dipakai sistem lain (misalnya SIGAP) untuk bekerja dengan rapat dan notula di SINORA: mencari rapat dan memantau perubahannya, mengambil jalannya rapat (teks bernomor dan larik paragraf) beserta rinciannya, mengunduh PDF notula bertanda tangan, dan membuat rapat dari undangan.

        <aside>Membaca butuh token dengan kemampuan <code>minutes:read</code>; membuat rapat butuh <code>meetings:write</code>. Narasi, tinjauan, dan tanda tangan tetap dilakukan di SINORA. Batasnya 60 permintaan per menit untuk setiap token; permintaan berikutnya dijawab <code>429</code>. Setiap pemanggilan dicatat di log aktivitas.</aside>
        INTRO,
    // Alamat contoh di dokumentasi; ganti dengan alamat instalasi lewat SCRIBE_BASE_URL saat membuat ulang.
    'base_url' => env('SCRIBE_BASE_URL', 'https://sinora.example.go.id'),
    'routes' => [
        [
            // Hanya API publik; callback internal layanan AI tidak didokumentasikan di sini (lihat contracts/).
            'match' => ['prefixes' => ['api/v1/*'], 'domains' => ['*']],
            'include' => [],
            'exclude' => [],
        ],
    ],
    'type' => 'static',
    'theme' => 'default',
    // Jalur absolut: Flysystem menolak jalur relatif berisi '..' saat menyalin aset.
    'static' => ['output_path' => realpath(base_path('../..')).'/docs/api'],
    'laravel' => ['add_routes' => false, 'docs_url' => '/docs', 'assets_directory' => null, 'middleware' => []],
    'external' => ['html_attributes' => []],
    // Dokumen statis di repo: tanpa tombol coba langsung.
    'try_it_out' => ['enabled' => false, 'base_url' => null, 'use_csrf' => false, 'csrf_url' => '/sanctum/csrf-cookie'],
    'auth' => [
        'enabled' => true,
        'default' => true,
        'in' => AuthIn::BEARER->value,
        'name' => 'Authorization',
        'use_value' => null,
        'placeholder' => '{TOKEN_API}',
        'extra_info' => 'Token dibuat admin SINORA di halaman <b>Admin, Token API</b>. Setiap token punya kemampuan <code>minutes:read</code> (membaca); centang Boleh membuat rapat untuk menambah <code>meetings:write</code>. Token hanya ditampilkan sekali saat dibuat; simpan di sisi server sistem pemanggil, jangan di peramban.',
    ],
    'example_languages' => ['bash', 'php', 'javascript'],
    'postman' => ['enabled' => true, 'overrides' => []],
    'openapi' => ['enabled' => true, 'version' => '3.0.3', 'overrides' => [], 'generators' => []],
    'groups' => ['default' => 'Notula', 'order' => ['Token', 'Rapat', 'Notula']],
    'logo' => false,
    // Tanpa tanggal agar pembuatan ulang tidak mengubah berkas bila isi API sama.
    'last_updated' => 'Versi API: v1',
    'examples' => ['faker_seed' => 1234, 'models_source' => ['factoryMake']],
    'strategies' => [
        'metadata' => [...Defaults::METADATA_STRATEGIES],
        'headers' => [
            ...Defaults::HEADERS_STRATEGIES,
            Strategies\StaticData::withSettings(data: ['Accept' => 'application/json']),
        ],
        'urlParameters' => [...Defaults::URL_PARAMETERS_STRATEGIES],
        'queryParameters' => [...Defaults::QUERY_PARAMETERS_STRATEGIES],
        'bodyParameters' => [...Defaults::BODY_PARAMETERS_STRATEGIES],
        // Contoh respons berasal dari anotasi di controller; Scribe tidak memanggil aplikasi atau basis data.
        'responses' => removeStrategies(Defaults::RESPONSES_STRATEGIES, [Strategies\Responses\ResponseCalls::class]),
        'responseFields' => [...Defaults::RESPONSE_FIELDS_STRATEGIES],
    ],
    'database_connections_to_transact' => [],
    'fractal' => ['serializer' => null],
];
