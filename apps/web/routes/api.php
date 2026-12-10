<?php

use App\Http\Controllers\Api\AiCallbackController;
use App\Http\Controllers\Api\MeetingDestroyController;
use App\Http\Controllers\Api\MeetingIndexController;
use App\Http\Controllers\Api\MeetingMinutesController;
use App\Http\Controllers\Api\MeetingPdfController;
use App\Http\Controllers\Api\MeetingShowController;
use App\Http\Controllers\Api\MeetingStoreController;
use App\Http\Controllers\Api\MeetingUpdateController;
use App\Http\Controllers\Api\TokenShowController;
use Illuminate\Support\Facades\Route;

// Callback layanan AI → web (kontrak 2.1). Tanpa sesi atau CSRF; diautentikasi HMAC.
Route::post('/internal/ai/callback', AiCallbackController::class)
    ->middleware('throttle:120,1')
    ->name('api.ai.callback');

// API integrasi (KF-17, A6.10): token Sanctum dari halaman admin, 60 permintaan/menit per token.
// Baca butuh kemampuan minutes:read; membuat, mengubah, dan menghapus rapat butuh meetings:write.
// Cek token berlaku untuk token aktif apa pun.
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api-minutes'])->group(function (): void {
    Route::middleware('abilities:minutes:read')->group(function (): void {
        Route::get('meetings', MeetingIndexController::class)->name('api.v1.meetings.index');
        Route::get('meetings/{meeting}', MeetingShowController::class)
            ->whereUlid('meeting')
            ->name('api.v1.meetings.show');
        Route::get('meetings/{meeting}/minutes', MeetingMinutesController::class)
            ->whereUlid('meeting')
            ->name('api.v1.meetings.minutes');
        Route::get('meetings/{meeting}/document', MeetingPdfController::class)
            ->whereUlid('meeting')
            ->name('api.v1.meetings.document');
    });

    Route::get('token', TokenShowController::class)->name('api.v1.token');

    Route::middleware('abilities:'.MeetingStoreController::ABILITY)->group(function (): void {
        Route::post('meetings', MeetingStoreController::class)->name('api.v1.meetings.store');
        Route::patch('meetings/{meeting}', MeetingUpdateController::class)
            ->whereUlid('meeting')
            ->name('api.v1.meetings.update');
        Route::delete('meetings/{meeting}', MeetingDestroyController::class)
            ->whereUlid('meeting')
            ->name('api.v1.meetings.destroy');
    });
});
