<?php

// Variabel integrasi layanan AI (docs/roles/ROLE_A_WEB.md B6.1). Web dan AI
// berjalan di mesin terpisah tanpa volume bersama (kontrak 2.0); semua
// komunikasi lewat HTTPS memakai variabel berikut.
return [

    // Dipanggil dari server (unggah, job status, hasil).
    'ai_service_url' => env('AI_SERVICE_URL'),

    // Dikirim ke browser untuk unggah bertahap, playback, dan WebSocket
    // transkrip live (wss://.../v1/live). Bisa berbeda dari ai_service_url
    // bila di belakang reverse proxy/tunnel yang berbeda dari akses server.
    'ai_public_url' => env('AI_PUBLIC_URL'),

    // Rahasia bersama web <-> AI (HMAC/JWT HS256), string acak 64 karakter.
    'ai_shared_secret' => env('AI_SHARED_SECRET'),

    // URL yang dikirim ke AI agar AI dapat memanggil balik web saat job
    // selesai (routes/api.php milik B/A, lihat B6.2).
    'ai_callback_url' => env('AI_CALLBACK_URL'),

];
