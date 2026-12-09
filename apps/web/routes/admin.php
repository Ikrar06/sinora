<?php

use App\Http\Controllers\Admin\ApiDocsDownloadController;
use App\Livewire\Admin\ApiDocs;
use App\Livewire\Admin\ApiTokenIndex;
use App\Livewire\Admin\GlossaryIndex;
use App\Livewire\Admin\SettingsForm;
use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\UserIndex;
use Illuminate\Support\Facades\Route;

/*
| Rute modul admin (milik C, ROLE_C_PLATFORM.md C6).
|
| Sudah didaftarkan di bootstrap/app.php dengan middleware `web`, `auth`,
| dan `can:admin` (administrator aktif), prefix `/admin`, dan awalan nama
| `admin.`. Tulis rute relatif terhadap prefix, misalnya:
|
|     Route::livewire('users', UserIndex::class)->name('users.index');
|
| menghasilkan GET /admin/users dengan nama `admin.users.index`.
*/

// Pengguna (UC-12, KF-19)
Route::livewire('users', UserIndex::class)->name('users.index');
Route::livewire('users/create', UserForm::class)->name('users.create');
Route::livewire('users/{user}/edit', UserForm::class)->name('users.edit');

// Pengaturan dan glosarium (UC-13, KF-20, KF-13, KNF-07)
Route::livewire('settings', SettingsForm::class)->name('settings');
Route::livewire('glossary', GlossaryIndex::class)->name('glossary');

// Token API baca-saja (KF-17, KNF-09)
Route::livewire('api-tokens', ApiTokenIndex::class)->name('api-tokens');
Route::livewire('api-tokens/dokumentasi', ApiDocs::class)->name('api-tokens.docs');
Route::get('api-tokens/dokumentasi/{file}', ApiDocsDownloadController::class)
    ->whereIn('file', ['openapi.yaml', 'collection.json'])
    ->name('api-tokens.docs.download');
