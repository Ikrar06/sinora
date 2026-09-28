<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/settings/profile')->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test(Profile::class)
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);

        // Verifikasi email dimatikan (config/fortify.php): mengubah email
        // tidak lagi memicu unverifikasi karena tidak ada alur verifikasi
        // yang bereaksi terhadapnya.
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_users_cannot_delete_their_own_account(): void
    {
        // Akun dinonaktifkan administrator, bukan dihapus (C6): rapat, notula,
        // dan tanda tangan tetap merujuk pengguna.
        $this->actingAs(User::factory()->create());

        $this->get('/settings/profile')
            ->assertOk()
            ->assertDontSee('Hapus akun');
    }
}
