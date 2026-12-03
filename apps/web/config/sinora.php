<?php

// Konfigurasi SINORA. Bagian integrasi layanan AI mengikuti
// docs/roles/ROLE_A_WEB.md B6.1: web dan AI berjalan di mesin terpisah tanpa
// volume bersama (kontrak 2.1); semua komunikasi lewat HTTPS.
return [

    // View templat PDF notula (B6.5, milik C). Menerima satu variabel `$doc`
    // bertipe App\Domain\Notulensi\Pdf\NotulaPdfData dan dirender DomPDF.
    'pdf_view' => 'pdf.notula',

    // Penerbitan PDF (A6.8, KF-15). Kota pada baris "Makassar, 21 September 2026"
    // di atas tanda tangan.
    'kota_ttd' => env('SINORA_KOTA_TTD', 'Makassar'),

    // Verifikasi QR (KF-16): kode verifikasi dan QR ke APP_URL/v/{kode} hanya
    // dibuat bila aktif (A4: verification_code null bila QR tidak aktif).
    // Halaman verifikasi /v/{kode} (C8) tersedia; matikan bila APP_URL tidak publik.
    // Host tambahan selain host APP_URL (dipisah koma), mis. akses lokal di PC demo.
    'trusted_hosts' => env('TRUSTED_HOSTS', 'localhost,127.0.0.1'),

    'verifikasi_qr' => (bool) env('SINORA_VERIFIKASI_QR', true),

    // Dipanggil dari server (unggah, job status, hasil).
    'ai_service_url' => env('AI_SERVICE_URL'),

    // Dikirim ke browser untuk unggah bertahap, playback, dan WebSocket
    // transkrip live (wss://.../v1/live). Bisa berbeda dari ai_service_url
    // bila di belakang reverse proxy/tunnel yang berbeda dari akses server.
    'ai_public_url' => env('AI_PUBLIC_URL'),

    // Opsional: AI_PUBLIC_URL per host yang dipakai peramban membuka web,
    // format "host=url,host=url" (host tanpa port, dicocokkan persis). Lihat
    // App\Domain\Notulensi\Ai\AiPublicUrl.
    'ai_public_url_by_host' => env('AI_PUBLIC_URL_BY_HOST'),

    // Kontrak 2.1: tiga rahasia terpisah (menggantikan AI_SHARED_SECRET) agar
    // satu rahasia yang bocor tidak membuka fungsi lain. Masing-masing string
    // acak 64 karakter hex, sama dengan nilai di layanan AI.

    // Bearer server web -> AI (job, status, hasil, retry, GET/DELETE unggahan).
    'ai_api_key' => env('AI_API_KEY'),

    // Kunci JWT HS256 untuk token peramban -> AI (scope upload, live, playback).
    'ai_jwt_secret' => env('AI_JWT_SECRET'),

    // Kunci HMAC callback AI -> web atas "timestamp.body_mentah".
    'ai_callback_secret' => env('AI_CALLBACK_SECRET'),

    // URL yang dikirim ke AI agar AI dapat memanggil balik web saat job
    // selesai (routes/api.php milik B/A, lihat B6.2).
    'ai_callback_url' => env('AI_CALLBACK_URL'),

];
