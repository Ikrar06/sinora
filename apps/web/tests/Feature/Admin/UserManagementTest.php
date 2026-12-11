<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\UserIndex;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Modul admin pengguna (UC-12, KF-19, ROLE_C_PLATFORM.md C6).
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->role(UserRole::Admin)->create();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/users')->assertRedirect('/login');
    }

    public function test_non_admin_roles_are_forbidden(): void
    {
        foreach ([UserRole::Notulis, UserRole::Pimpinan] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get('/admin/users')
                ->assertForbidden();
        }
    }

    public function test_admin_sees_user_list_in_indonesian(): void
    {
        $this->actingAs($this->admin());
        User::factory()->create(['name' => 'Budi Notulis', 'nip' => '198001012005011001']);

        $this->get('/admin/users')
            ->assertOk()
            ->assertSee('Kelola Pengguna')
            ->assertSee('Budi Notulis')
            ->assertSee('198001012005011001');
    }

    public function test_list_can_be_filtered_by_search_role_and_status(): void
    {
        $this->actingAs($this->admin());
        User::factory()->create(['name' => 'Ani Notulis', 'email' => 'ani@sinora.test']);
        User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Kepala Bidang', 'email' => 'pimpinan@sinora.test']);
        User::factory()->inactive()->create(['name' => 'Staf Lama', 'email' => 'lama@sinora.test']);

        Livewire::test(UserIndex::class)
            ->set('search', 'Ani')
            ->assertSee('Ani Notulis')
            ->assertDontSee('Kepala Bidang')
            ->set('search', '')
            ->set('role', 'pimpinan')
            ->assertSee('Kepala Bidang')
            ->assertDontSee('Ani Notulis')
            ->set('role', '')
            ->set('status', 'nonaktif')
            ->assertSee('Staf Lama')
            ->assertDontSee('Ani Notulis');
    }

    public function test_admin_can_create_user_and_activation_link_is_sent(): void
    {
        Notification::fake();
        $this->actingAs($this->admin());

        Livewire::test(UserForm::class)
            ->set('name', 'Citra Notulis')
            ->set('email', 'Citra@Brida.go.id')
            ->set('nip', '199001012015012001')
            ->set('jabatan', 'Analis Kebijakan')
            ->set('role', 'notulis')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'citra@brida.go.id')->firstOrFail();
        $this->assertSame(UserRole::Notulis, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame('Analis Kebijakan', $user->jabatan);
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_required_fields_and_valid_role_are_validated(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(UserForm::class)
            ->set('name', '')
            ->set('email', 'bukan-email')
            ->set('role', 'superadmin')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'email' => 'email', 'role']);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $this->actingAs($this->admin());
        User::factory()->create(['email' => 'ganda@brida.go.id']);

        Livewire::test(UserForm::class)
            ->set('name', 'Pengguna Ganda')
            ->set('email', 'GANDA@brida.go.id')
            ->call('save')
            ->assertHasErrors(['email' => 'unique']);

        $this->assertSame(1, User::query()->where('email', 'ganda@brida.go.id')->count());
    }

    public function test_admin_can_update_user_without_changing_password(): void
    {
        $this->actingAs($this->admin());
        $user = User::factory()->create(['name' => 'Nama Lama']);
        $password = $user->password;

        Livewire::test(UserForm::class, ['user' => $user])
            ->assertSet('name', 'Nama Lama')
            ->set('name', 'Nama Baru')
            ->set('role', 'pimpinan')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame(UserRole::Pimpinan, $user->role);
        $this->assertSame($password, $user->password);
    }

    public function test_edit_page_is_reachable_through_route(): void
    {
        $this->actingAs($this->admin());
        $user = User::factory()->create(['name' => 'Dewi Pimpinan']);

        $this->get(route('admin.users.edit', $user))->assertOk()->assertSee('Ubah Pengguna');
    }

    public function test_admin_can_deactivate_and_reactivate_user(): void
    {
        $this->actingAs($this->admin());
        $user = User::factory()->create();

        Livewire::test(UserIndex::class)->call('toggleActive', $user->id);
        $this->assertFalse($user->refresh()->is_active);

        Livewire::test(UserIndex::class)->call('toggleActive', $user->id);
        $this->assertTrue($user->refresh()->is_active);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_deactivating_user_revokes_their_api_tokens(): void
    {
        $this->actingAs($this->admin());
        $owner = User::factory()->role(UserRole::Admin)->create();
        $plain = $owner->createToken('SIGAP Brida', ['minutes:read'])->plainTextToken;
        $owner->createToken('Cadangan', ['minutes:read', 'meetings:write']);
        $other = User::factory()->role(UserRole::Admin)->create();
        $other->createToken('Sistem lain', ['minutes:read']);

        Livewire::test(UserIndex::class)->call('toggleActive', $owner->id);

        $this->assertFalse($owner->refresh()->is_active);
        $this->assertSame(0, $owner->tokens()->count());
        $this->assertSame(1, $other->tokens()->count(), 'token akun lain tidak ikut dicabut');
        $log = Activity::query()->where('event', 'user_deactivated')->latest('id')->firstOrFail();
        $this->assertSame(2, $log->properties['tokens_revoked']);

        // Tanpa sesi admin, token lama ditolak API.
        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->getJson('/api/v1/token')->assertUnauthorized();

        // Mengaktifkan kembali tidak memulihkan token yang sudah dicabut.
        $this->actingAs($this->admin());
        Livewire::test(UserIndex::class)->call('toggleActive', $owner->id);
        $this->assertTrue($owner->refresh()->is_active);
        $this->assertSame(0, $owner->tokens()->count());
        $this->assertArrayNotHasKey('tokens_revoked', Activity::query()->where('event', 'user_activated')->firstOrFail()->properties->all());
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(UserIndex::class)->call('toggleActive', $admin->id);

        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = $this->admin();
        User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($admin);

        Livewire::test(UserForm::class, ['user' => $admin])
            ->set('role', 'notulis')
            ->call('save')
            ->assertHasErrors('role');

        $this->assertSame(UserRole::Admin, $admin->refresh()->role);
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }
}
