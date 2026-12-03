<?php

use App\Http\Controllers\Api\AiCallbackController;
use Illuminate\Support\Facades\Route;

// Callback layanan AI → web (kontrak 2.1). Tanpa sesi atau CSRF; diautentikasi HMAC.
Route::post('/internal/ai/callback', AiCallbackController::class)
    ->middleware('throttle:120,1')
    ->name('api.ai.callback');
