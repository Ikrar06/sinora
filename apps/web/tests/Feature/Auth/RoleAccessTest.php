<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pembatasan akses berdasarkan peran (KF-02): gate `admin` dan middleware `role`.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'role:pimpinan,admin'])
            ->get('/_uji/peran', fn () => 'ok');
    }

    /**
     * @return array<string, array{UserRole, bool}>
     */
    public static function adminGate(): array
    {
        return [
            'admin' => [UserRole::Admin, true],
            'pimpinan' => [UserRole::Pimpinan, false],
            'notulis' => [UserRole::Notulis, false],
        ];
    }

    #[DataProvider('adminGate')]
    public function test_admin_gate_only_allows_administrators(UserRole $role, bool $allowed): void
    {
        $user = User::factory()->role($role)->create();

        $this->assertSame($allowed, Gate::forUser($user)->allows('admin'));
    }

    public function test_admin_gate_denies_deactivated_administrators(): void
    {
        $user = User::factory()->role(UserRole::Admin)->inactive()->create();

        $this->assertFalse(Gate::forUser($user)->allows('admin'));
    }

    public function test_has_role_accepts_any_of_the_given_roles(): void
    {
        $user = User::factory()->role(UserRole::Pimpinan)->make();

        $this->assertTrue($user->hasRole(UserRole::Notulis, UserRole::Pimpinan));
        $this->assertFalse($user->hasRole(UserRole::Admin));
        $this->assertFalse($user->isAdmin());
    }

    public function test_role_middleware_redirects_guests_to_login(): void
    {
        $this->get('/_uji/peran')->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{UserRole, int}>
     */
    public static function roleMiddleware(): array
    {
        return [
            'notulis ditolak' => [UserRole::Notulis, 403],
            'pimpinan diizinkan' => [UserRole::Pimpinan, 200],
            'admin diizinkan' => [UserRole::Admin, 200],
        ];
    }

    #[DataProvider('roleMiddleware')]
    public function test_role_middleware_allows_only_listed_roles(UserRole $role, int $status): void
    {
        $this->actingAs(User::factory()->role($role)->create())
            ->get('/_uji/peran')
            ->assertStatus($status);
    }
}
