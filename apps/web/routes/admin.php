<?php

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

