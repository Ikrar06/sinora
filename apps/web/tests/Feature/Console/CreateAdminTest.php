<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

afterEach(fn () => putenv('SINORA_ADMIN_PASSWORD'));

it('membuat administrator aktif dari kata sandi yang diketik', function () {
    $this->artisan('sinora:buat-admin', ['email' => 'Admin@Brida.test', '--nama' => 'Admin Brida'])
        ->expectsQuestion('Kata sandi (tidak ditampilkan)', 'rahasia-panjang-123')
        ->expectsQuestion('Ulangi kata sandi', 'rahasia-panjang-123')
        ->assertSuccessful();

    $user = User::query()->where('email', 'admin@brida.test')->sole();
    expect($user->role)->toBe(UserRole::Admin)
        ->and($user->is_active)->toBeTrue()
        ->and($user->name)->toBe('Admin Brida')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('rahasia-panjang-123', $user->password))->toBeTrue();
});

it('menolak konfirmasi kata sandi yang berbeda', function () {
    $this->artisan('sinora:buat-admin', ['email' => 'admin@brida.test'])
        ->expectsQuestion('Kata sandi (tidak ditampilkan)', 'rahasia-panjang-123')
        ->expectsQuestion('Ulangi kata sandi', 'lain-sama-sekali-1')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('menolak email yang sudah terdaftar', function () {
    User::factory()->create(['email' => 'admin@brida.test']);

    $this->artisan('sinora:buat-admin', ['email' => 'admin@brida.test'])
        ->expectsQuestion('Kata sandi (tidak ditampilkan)', 'rahasia-panjang-123')
        ->expectsQuestion('Ulangi kata sandi', 'rahasia-panjang-123')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('membaca kata sandi dari variabel lingkungan tanpa terminal interaktif', function () {
    putenv('SINORA_ADMIN_PASSWORD=rahasia-panjang-123');

    $this->artisan('sinora:buat-admin', ['email' => 'admin@brida.test', '--no-interaction' => true])
        ->assertSuccessful();

    expect(User::query()->where('role', UserRole::Admin)->count())->toBe(1);
});

it('gagal tanpa kata sandi bila tidak interaktif', function () {
    $this->artisan('sinora:buat-admin', ['email' => 'admin@brida.test', '--no-interaction' => true])
        ->expectsOutputToContain('SINORA_ADMIN_PASSWORD')
        ->assertFailed();
});

it('meminta konfirmasi bila sudah ada administrator dan batal bila ditolak', function () {
    User::factory()->create(['role' => UserRole::Admin]);

    $this->artisan('sinora:buat-admin', ['email' => 'kedua@brida.test'])
        ->expectsOutputToContain('Sudah ada 1 administrator')
        ->expectsConfirmation('Tetap buat administrator tambahan?', 'no')
        ->assertFailed();

    expect(User::query()->where('email', 'kedua@brida.test')->exists())->toBeFalse();
});

it('membuat administrator tambahan setelah dikonfirmasi', function () {
    User::factory()->create(['role' => UserRole::Admin]);

    $this->artisan('sinora:buat-admin', ['email' => 'kedua@brida.test'])
        ->expectsConfirmation('Tetap buat administrator tambahan?', 'yes')
        ->expectsQuestion('Kata sandi (tidak ditampilkan)', 'rahasia-panjang-123')
        ->expectsQuestion('Ulangi kata sandi', 'rahasia-panjang-123')
        ->assertSuccessful();

    expect(User::query()->where('role', UserRole::Admin)->count())->toBe(2);
});

it('menolak administrator tambahan tanpa --tambahan bila tidak interaktif', function () {
    User::factory()->create(['role' => UserRole::Admin]);
    putenv('SINORA_ADMIN_PASSWORD=rahasia-panjang-123');

    $this->artisan('sinora:buat-admin', ['email' => 'kedua@brida.test', '--no-interaction' => true])
        ->expectsOutputToContain('--tambahan')
        ->assertFailed();

    $this->artisan('sinora:buat-admin', ['email' => 'ketiga@brida.test', '--tambahan' => true, '--no-interaction' => true])
        ->assertSuccessful();

    expect(User::query()->where('role', UserRole::Admin)->count())->toBe(2);
});
