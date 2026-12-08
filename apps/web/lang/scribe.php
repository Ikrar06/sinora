<?php

// Label halaman dokumentasi API buatan Scribe (`composer docs:api`). Scribe membaca lang/scribe.php, bukan lang/id/.
return [
    'labels' => [
        'search' => 'Cari',
        'base_url' => 'Alamat dasar',
    ],

    'auth' => [
        'none' => 'API ini tidak memerlukan autentikasi.',
        'instruction' => [
            'query' => 'Sertakan parameter kueri **`:parameterName`** pada setiap permintaan.',
            'body' => 'Sertakan parameter **`:parameterName`** di badan permintaan.',
            'query_or_body' => 'Sertakan parameter **`:parameterName`** di kueri atau di badan permintaan.',
            'bearer' => 'Sertakan header **`Authorization`** bernilai **`"Bearer :placeholder"`** pada setiap permintaan.',
            'basic' => 'Sertakan header **`Authorization`** berbentuk **`"Basic {credentials}"`**.',
            'header' => 'Sertakan header **`:parameterName`** bernilai **`":placeholder"`** pada setiap permintaan.',
        ],
        'details' => 'Endpoint yang memerlukan token ditandai `requires authentication` di bawah.',
    ],

    'headings' => [
        'introduction' => 'Pengantar',
        'auth' => 'Autentikasi',
    ],

    'endpoint' => [
        'request' => 'Permintaan',
        'headers' => 'Header',
        'url_parameters' => 'Parameter URL',
        'body_parameters' => 'Parameter badan',
        'query_parameters' => 'Parameter kueri',
        'response' => 'Respons',
        'response_fields' => 'Isi respons',
        'example_request' => 'Contoh permintaan',
        'example_response' => 'Contoh respons',
        'responses' => [
            'binary' => 'Data biner',
            'empty' => 'Respons kosong',
        ],
    ],

    'try_it_out' => [
        'open' => 'Coba',
        'cancel' => 'Batal',
        'send' => 'Kirim permintaan',
        'loading' => 'Mengirim…',
        'received_response' => 'Respons diterima',
        'request_failed' => 'Permintaan gagal dengan galat',
        'error_help' => 'Periksa sambungan jaringan dan pastikan API berjalan serta mengizinkan CORS.',
    ],

    'links' => [
        'postman' => 'Unduh koleksi Postman',
        'openapi' => 'Unduh spesifikasi OpenAPI',
    ],
];
