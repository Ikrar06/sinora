<?php

/*
 * Proksi tepercaya (dibaca middleware TrustProxies bawaan Laravel).
 *
 * Kosong = tidak ada proksi yang dipercaya: X-Forwarded-For/-Proto dari klien
 * diabaikan, sehingga IP untuk throttle login, throttle /v/{code}, dan log
 * aktivitas tidak bisa dipalsukan. Ini nilai untuk shared hosting tanpa proksi.
 *
 * Isi hanya dengan alamat proksi yang benar-benar meneruskan permintaan,
 * dipisah koma (IP atau CIDR), misalnya:
 * - web di compose di belakang Tailscale Funnel: 172.16.0.0/12 (gateway bridge Docker);
 * - web langsung di host di belakang tailscale serve/Funnel: 127.0.0.1.
 * Jangan pakai "*" di produksi.
 */
return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
