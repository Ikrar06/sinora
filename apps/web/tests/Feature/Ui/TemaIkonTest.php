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
 * Tema ikon aplikasi (Des 2026): ikon PNG dipakai sebagai logo dan favicon, panel login memakai
 * gambar latar bila tersedia, dan dasbor menampilkan sambutan dengan ringkasan status.
 */
class TemaIkonTest extends TestCase
{
    use RefreshDatabase;

    public function test_icon_files_exist_and_are_linked_as_favicons(): void
    {
        foreach (['favicon.ico', 'favicon-32.png', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png'] as $berkas) {
            $this->assertFileExists(public_path($berkas));
        }

        $this->get('/login')->assertOk()
            ->assertSee('href="/favicon.ico"', false)
            ->assertSee('href="/favicon-32.png"', false)
            ->assertSee('href="/apple-touch-icon.png"', false)
            ->assertSee('src="/icon-192.png"', false)
            ->assertDontSee('favicon.svg');
    }

    public function test_login_panel_uses_background_image_only_when_present(): void
    {
        $gambar = public_path('images/login-latar.webp');
        $adaSebelumnya = collect(['webp', 'jpg', 'png'])->contains(fn ($e) => is_file(public_path("images/login-latar.$e")));
        if ($adaSebelumnya) {
            $this->markTestSkipped('Gambar latar asli sudah ada; tidak diubah oleh tes.');
        }

        $this->get('/login')->assertOk()->assertDontSee('images/login-latar', false)->assertSee('tersusun dari rekaman.', false);

        @mkdir(dirname($gambar), 0775, true);
        file_put_contents($gambar, 'RIFF');
        try {
            $this->get('/login')->assertOk()->assertSee('src="/images/login-latar.webp"', false);
        } finally {
            @unlink($gambar);
        }
    }

    public function test_verification_page_shows_app_icon(): void
    {
        $this->get('/v/ABCDEFGHJK')->assertSee('src="/icon-192.png"', false);
    }

    public function test_dashboard_welcome_shows_status_summary_that_filters(): void
    {
        $notulis = User::factory()->create(['name' => 'Rina Notulis']);
        Meeting::factory()->count(2)->status(MeetingStatus::DraftReady)->create(['secretary_user_id' => $notulis->id]);
        Meeting::factory()->status(MeetingStatus::AwaitingSignature)->create(['secretary_user_id' => $notulis->id, 'title' => 'Tunggu TTD']);

        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertSee('Selamat datang, Rina')
            ->assertSeeInOrder(['2', 'Draf siap', '1', 'Menunggu tanda tangan', '0', 'Final'])
            ->call('saring', 'awaiting_signature')
            ->assertSet('status', 'awaiting_signature')
            ->assertSee('Tunggu TTD');
    }
}
