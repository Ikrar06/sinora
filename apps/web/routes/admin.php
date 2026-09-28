<?php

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
