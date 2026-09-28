<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Akun yang dinonaktifkan administrator (C6) tidak dapat masuk, dan sesi
 * yang sedang berjalan berakhir pada permintaan berikutnya (KF-02, UC-01).
 */
class InactiveUserTest extends TestCase
{
    use RefreshDatabase;

    private const PESAN = 'Akun Anda dinonaktifkan. Hubungi administrator.';

    public function test_deactivated_users_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors(['email' => self::PESAN]);

        $this->assertGuest();
    }

    public function test_wrong_password_does_not_reveal_that_the_account_is_deactivated(): void
    {
        $user = User::factory()->inactive()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'salah',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertNotSame(self::PESAN, session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_active_session_ends_after_the_account_is_deactivated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['is_active' => false]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => self::PESAN]);

        $this->assertGuest();
    }

    public function test_deactivated_users_get_403_on_json_requests(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->getJson(route('dashboard'))
            ->assertForbidden()
            ->assertJson(['message' => self::PESAN]);

        $this->assertGuest();
    }
}
