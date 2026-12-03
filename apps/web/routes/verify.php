<?php

use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| Rute verifikasi dokumen publik (milik C, ROLE_C_PLATFORM.md C8, UC-10, KF-16).
|
| Didaftarkan di bootstrap/app.php dengan middleware `web` dan `throttle:verify`
| (30 permintaan per menit per IP, AppServiceProvider), tanpa login dan tanpa prefix.
*/

Route::get('v/{code}', [VerificationController::class, 'show'])->name('verify.show');
Route::post('v/{code}/check', [VerificationController::class, 'check'])->name('verify.check');
