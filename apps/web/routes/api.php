<?php

use App\Http\Controllers\Api\AiCallbackController;
use App\Http\Controllers\Api\MeetingMinutesController;
use Illuminate\Support\Facades\Route;

// Callback layanan AI → web (kontrak 2.1). Tanpa sesi atau CSRF; diautentikasi HMAC.
Route::post('/internal/ai/callback', AiCallbackController::class)
    ->middleware('throttle:120,1')
    ->name('api.ai.callback');

// API baca-saja untuk integrasi SIGAP (KF-17, A6.10): token Sanctum dari halaman
// admin dengan ability minutes:read, 60 permintaan/menit per token.
Route::prefix('v1')->middleware(['auth:sanctum', 'abilities:minutes:read', 'throttle:api-minutes'])->group(function (): void {
    Route::get('meetings/{meeting}/minutes', MeetingMinutesController::class)
        ->whereUlid('meeting')
        ->name('api.v1.meetings.minutes');
});
