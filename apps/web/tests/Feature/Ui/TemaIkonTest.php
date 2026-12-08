<?php

namespace Tests\Feature\Ui;

use App\Enums\MeetingStatus;
use App\Livewire\Dashboard\MeetingList;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tema ikon aplikasi (Des 2026): satu tanda vektor (favicon.svg) untuk logo dan favicon di semua
 * ukuran, gambar latar gelombang di login, dan gelombang vektor di sambutan dasbor.
 */
class TemaIkonTest extends TestCase
{
    use RefreshDatabase;

    public function test_icon_files_exist_and_are_linked_as_favicons(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'favicon-32.png', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png'] as $berkas) {
            $this->assertFileExists(public_path($berkas));
        }

        $this->get('/login')->assertOk()
            ->assertSee('href="/favicon.ico"', false)
            ->assertSee('href="/favicon-32.png"', false)
            ->assertSee('href="/apple-touch-icon.png"', false)
            ->assertSee('href="/favicon.svg"', false)
            ->assertSee('src="/favicon.svg"', false);
    }

    public function test_login_panel_uses_committed_background_image(): void
    {
        $this->assertFileExists(public_path('images/login-latar.webp'));
        $this->assertFileExists(public_path('images/gelombang.svg'));

        $this->get('/login')->assertOk()
            ->assertSee('src="/images/login-latar.webp"', false)
            ->assertSee('tersusun dari rekaman.', false);
    }

    public function test_verification_page_shows_app_icon(): void
    {
        $this->get('/v/ABCDEFGHJK')->assertSee('src="/favicon.svg"', false);
    }

    public function test_sidebar_uses_the_vector_mark(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()
            ->assertSee('src="/favicon.svg"', false);

        $svg = (string) file_get_contents(public_path('favicon.svg'));
        $this->assertStringContainsString('viewBox="0 0 32 32"', $svg);
    }

    public function test_dashboard_welcome_greets_user_without_repeating_status_counts(): void
    {
        $notulis = User::factory()->create(['name' => 'Rina Notulis']);
        Meeting::factory()->count(2)->status(MeetingStatus::DraftReady)->create(['secretary_user_id' => $notulis->id]);

        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertSee('Selamat datang, Rina')
            ->assertSee('Daftar Rapat')
            ->assertSee('src="/images/gelombang.svg"', false)
            // Jumlah per status hanya ada di tab, tidak diulang sebagai kartu.
            ->assertDontSee('kaca rounded-xl', false);
    }
}
