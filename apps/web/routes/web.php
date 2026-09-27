<?php

use Illuminate\Support\Facades\Route;

// Aplikasi internal tanpa halaman sambutan: tamu diarahkan ke login oleh middleware auth.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
