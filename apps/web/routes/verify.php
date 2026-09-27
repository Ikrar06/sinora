<?php

use Illuminate\Support\Facades\Route;

/*
| Rute verifikasi dokumen publik (milik C, ROLE_C_PLATFORM.md C8).
|
| Sudah didaftarkan di bootstrap/app.php dengan middleware `web` dan
| `throttle:verify` (30 permintaan per menit per IP, AppServiceProvider),
| tanpa login dan tanpa prefix. Contoh:
|
|     Route::get('v/{code}', [VerificationController::class, 'show'])->name('verify.show');
*/
