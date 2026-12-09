<?php

use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/*
 * Aktivitas masuk tercatat di log audit (KNF-08), tanpa pernah mencatat kata sandi.
 */

function aktivitasAuth(string $event): ?Activity
{
    return Activity::query()->where('log_name', 'auth')->where('event', $event)->latest('id')->first();
}

it('mencatat masuk yang berhasil beserta pelakunya', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $log = aktivitasAuth('login');
    expect($log)->not->toBeNull()
        ->and((int) $log->causer_id)->toBe($user->id)
        ->and($log->properties->get('ip'))->toBe('127.0.0.1');
});

it('mencatat percobaan gagal dengan email tetapi tanpa kata sandi', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => strtoupper($user->email), 'password' => 'salah-sekali-123']);

    $log = aktivitasAuth('login_failed');
    expect($log)->not->toBeNull()
        ->and($log->properties->get('email'))->toBe(mb_strtolower($user->email))
        ->and(json_encode($log->properties))->not->toContain('salah-sekali-123');
    $this->assertGuest();
});

it('mencatat percobaan dengan email yang tidak terdaftar', function () {
    $this->post(route('login.store'), ['email' => 'tidak.ada@contoh.test', 'password' => 'apa-saja-123']);

    $log = aktivitasAuth('login_failed');
    expect($log)->not->toBeNull()
        ->and($log->causer_id)->toBeNull()
        ->and($log->properties->get('email'))->toBe('tidak.ada@contoh.test');
});

it('mencatat keluar', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect();

    expect(aktivitasAuth('logout'))->not->toBeNull()
        ->and((int) aktivitasAuth('logout')->causer_id)->toBe($user->id);
});
