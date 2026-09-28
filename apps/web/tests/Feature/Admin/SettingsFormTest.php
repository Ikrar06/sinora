<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\SettingsForm;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Halaman pengaturan (UC-13, KF-20, KNF-07, B6.6).
 */
class SettingsFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
    }

    public function test_only_admin_can_open_settings(): void
    {
        $this->get('/admin/settings')->assertOk()->assertSee('Pengaturan Aplikasi');

        $this->actingAs(User::factory()->create())->get('/admin/settings')->assertForbidden();
    }

    public function test_form_is_prefilled_with_b66_defaults(): void
    {
        Livewire::test(SettingsForm::class)
            ->assertSet('nama', 'Badan Riset dan Inovasi Daerah Kota Makassar')
            ->assertSet('kopBaris', "PEMERINTAH KOTA MAKASSAR\nBADAN RISET DAN INOVASI DAERAH")
            ->assertSet('pimpinanBawaan', false)
            ->assertSet('retensiAudioHari', '');
    }

    public function test_settings_are_saved(): void
    {
        Livewire::test(SettingsForm::class)
            ->set('nama', 'Brida Kota Makassar')
            ->set('alamat', 'Jl. Contoh No. 1 · brida@makassarkota.go.id')
            ->set('kopBaris', "PEMERINTAH KOTA MAKASSAR\n\n  BADAN RISET DAN INOVASI DAERAH  ")
            ->set('pimpinanBawaan', true)
            ->set('retensiAudioHari', '30')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Brida Kota Makassar', Settings::get('instansi.nama'));
        $this->assertSame(['PEMERINTAH KOTA MAKASSAR', 'BADAN RISET DAN INOVASI DAERAH'], Settings::get('instansi.kop_baris'));
        $this->assertSame(['notulis', 'pimpinan'], Settings::get('penandatangan.default'));
        $this->assertSame(30, Settings::get('retensi.audio_hari'));
    }

    public function test_empty_retention_means_audio_is_kept(): void
    {
        Settings::set('retensi.audio_hari', 30);

        Livewire::test(SettingsForm::class)->set('retensiAudioHari', '')->call('save')->assertHasNoErrors();

        $this->assertNull(Settings::get('retensi.audio_hari'));
    }

    public function test_invalid_values_are_rejected(): void
    {
        Livewire::test(SettingsForm::class)
            ->set('nama', '')
            ->set('kopBaris', '')
            ->set('retensiAudioHari', '0')
            ->call('save')
            ->assertHasErrors(['nama' => 'required', 'kopBaris' => 'required', 'retensiAudioHari' => 'min']);
    }

    public function test_logo_png_is_stored_privately_and_old_file_replaced(): void
    {
        Storage::fake('local');

        Livewire::test(SettingsForm::class)
            ->set('logoKiri', UploadedFile::fake()->image('pemkot.png', 120, 120))
            ->call('save')
            ->assertHasNoErrors();

        $path = Settings::get('instansi.logo_kiri_path');
        $this->assertSame('branding/logo-kiri.png', $path);
        Storage::disk('local')->assertExists($path);

        Livewire::test(SettingsForm::class)
            ->set('logoKiri', UploadedFile::fake()->image('pemkot.jpg', 120, 120))
            ->call('save');

        Storage::disk('local')->assertMissing('branding/logo-kiri.png');
        Storage::disk('local')->assertExists((string) Settings::get('instansi.logo_kiri_path'));
    }

    public function test_logo_must_be_png_or_jpeg_and_at_most_1mb(): void
    {
        Storage::fake('local');

        Livewire::test(SettingsForm::class)
            ->set('logoKanan', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
            ->call('save')
            ->assertHasErrors('logoKanan');

        Livewire::test(SettingsForm::class)
            ->set('logoKanan', UploadedFile::fake()->image('besar.png')->size(1500))
            ->call('save')
            ->assertHasErrors(['logoKanan' => 'max']);

        $this->assertNull(Settings::get('instansi.logo_kanan_path'));
    }

    public function test_logo_can_be_removed(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('branding/logo-kanan.png', 'x');
        Settings::set('instansi.logo_kanan_path', 'branding/logo-kanan.png');

        Livewire::test(SettingsForm::class)->call('removeLogo', 'kanan');

        $this->assertNull(Settings::get('instansi.logo_kanan_path'));
        Storage::disk('local')->assertMissing('branding/logo-kanan.png');
    }
}
