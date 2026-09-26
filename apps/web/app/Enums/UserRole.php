<?php

namespace App\Enums;

/**
 * Peran pengguna (KF-02). Nilai string harus sama persis dengan enum kolom
 * `users.role` di migrasi `database/migrations/*_add_role_columns_to_users_table.php`.
 */
enum UserRole: string
{
    case Notulis = 'notulis';
    case Pimpinan = 'pimpinan';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Notulis => 'Notulis',
            self::Pimpinan => 'Pimpinan Rapat',
            self::Admin => 'Administrator',
        };
    }
}
