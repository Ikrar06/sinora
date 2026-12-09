<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Administrator pertama saat instalasi (KF-19, docs/manual/instalasi.md). Pengguna lain
 * dibuat dari halaman admin. Kata sandi diminta tanpa ditampilkan agar tidak tersimpan
 * di riwayat shell; tanpa terminal interaktif dibaca dari variabel SINORA_ADMIN_PASSWORD.
 */
class CreateAdmin extends Command
{
    protected $signature = 'sinora:buat-admin
        {email : Email administrator}
        {--nama=Administrator : Nama yang tampil di aplikasi}
        {--tambahan : Tetap buat walau sudah ada administrator (tanpa pertanyaan konfirmasi)}';

    protected $description = 'Buat akun administrator pertama (instalasi baru)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $name = trim((string) $this->option('nama'));

        $existingAdmins = User::query()->where('role', UserRole::Admin)->count();
        if ($existingAdmins > 0 && ! $this->option('tambahan')) {
            $this->warn("Sudah ada {$existingAdmins} administrator. Administrator berikutnya sebaiknya dibuat dari menu Pengguna.");
            if (! $this->input->isInteractive()) {
                $this->error('Dibatalkan. Tambahkan --tambahan bila memang perlu administrator lain dari terminal.');

                return self::FAILURE;
            }
            if (! $this->confirm('Tetap buat administrator tambahan?', false)) {
                $this->info('Dibatalkan.');

                return self::FAILURE;
            }
        }

        $password = getenv('SINORA_ADMIN_PASSWORD');
        $confirmation = $password;
        if (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Kata sandi kosong. Jalankan di terminal interaktif atau isi SINORA_ADMIN_PASSWORD.');

                return self::FAILURE;
            }
            $password = (string) $this->secret('Kata sandi (tidak ditampilkan)');
            $confirmation = (string) $this->secret('Ulangi kata sandi');
        }

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class, 'email')],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', Password::default(), 'confirmed'],
            ],
            [],
            ['email' => 'email', 'name' => 'nama', 'password' => 'kata sandi'],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        activity()
            ->performedOn($user)
            ->event('user_created')
            ->withProperties(['email' => $user->email, 'role' => $user->role->value, 'via' => 'artisan'])
            ->log('Administrator dibuat dari perintah instalasi');

        $this->info("Administrator {$user->email} dibuat. Masuk lewat halaman login, lalu tambahkan pengguna lain dari menu Pengguna.");

        return self::SUCCESS;
    }
}
