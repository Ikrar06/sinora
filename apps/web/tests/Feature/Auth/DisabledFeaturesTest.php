<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Registrasi mandiri, verifikasi email, dan passkey dimatikan
 * (config/fortify.php): akun SINORA dibuat oleh admin lewat seeder atau
 * panel admin, bukan formulir publik, dan 2FA saja sudah cukup sebagai
 * faktor tambahan. Tes ini mengunci keputusan itu supaya tidak diaktifkan
 * kembali tanpa sengaja.
 */
class DisabledFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('register'));
        $this->assertFalse(Route::has('register.store'));
    }

    public function test_registration_page_returns_not_found(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_email_verification_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('verification.notice'));
        $this->assertFalse(Route::has('verification.verify'));
        $this->assertFalse(Route::has('verification.send'));
    }

    public function test_user_with_unverified_email_can_reach_dashboard(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_passkey_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('passkey.login-options'));
        $this->assertFalse(Route::has('passkey.login'));
        $this->assertFalse(Route::has('passkey.confirm-options'));
        $this->assertFalse(Route::has('passkey.confirm'));
        $this->assertFalse(Route::has('well-known.passkeys'));
    }
}
