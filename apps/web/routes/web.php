<?php

use App\Http\Controllers\Dev\PdfPreviewController;
use Illuminate\Support\Facades\Route;

// Aplikasi internal tanpa halaman sambutan: tamu diarahkan ke login oleh middleware auth.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

// Pratinjau templat PDF dari fixture kontrak, hanya untuk pengembangan lokal (A7 M0).
if (app()->environment('local')) {
    Route::get('dev/pdf-preview', PdfPreviewController::class)->name('dev.pdf-preview');
}

require __DIR__.'/settings.php';
