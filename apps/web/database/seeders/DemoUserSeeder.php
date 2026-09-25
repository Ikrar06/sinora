<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Akun demo per peran (KF-01, KF-02) untuk pengembangan lokal dan gladi UI
 * tanpa AI. Dipanggil hanya di lingkungan local/testing, tidak pernah di
 * produksi (registrasi mandiri dimatikan, akun produksi dibuat manual oleh
 * admin lewat panel C).
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $demoAccounts = [
            [
                'name' => 'Notulis Demo',
                'email' => 'notulis@sinora.test',
                'role' => UserRole::Notulis,
                'jabatan' => 'Notulis',
            ],
            [
                'name' => 'Pimpinan Demo',
                'email' => 'pimpinan@sinora.test',
                'role' => UserRole::Pimpinan,
                'jabatan' => 'Pimpinan Rapat',
            ],
            [
                'name' => 'Admin Demo',
                'email' => 'admin@sinora.test',
                'role' => UserRole::Admin,
                'jabatan' => 'Administrator Sistem',
            ],
        ];

        foreach ($demoAccounts as $account) {
            User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'jabatan' => $account['jabatan'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                    'password' => 'password',
                ],
            );
        }
    }
}
