<?php

namespace Tests\Unit\Support;

use App\Models\AppSetting;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App\Support\Settings (B6.6): nilai bawaan, fallback config, dan invalidasi cache.
 */
class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_from_b66_are_seeded_by_migration(): void
    {
        foreach (Settings::DEFAULTS as $key => $value) {
            $this->assertSame($value, Settings::get($key), "Kunci {$key}");
        }
        $this->assertSame(['notulis'], Settings::get('penandatangan.default'));
        $this->assertNull(Settings::get('retensi.audio_hari'));
    }

    public function test_set_persists_and_invalidates_cache(): void
    {
        $this->assertSame('Badan Riset dan Inovasi Daerah Kota Makassar', Settings::get('instansi.nama'));

        Settings::set('instansi.nama', 'Brida Uji');
        Settings::set('retensi.audio_hari', 30);

        $this->assertSame('Brida Uji', Settings::get('instansi.nama'));
        $this->assertSame(30, Settings::get('retensi.audio_hari'));
        $this->assertSame('Brida Uji', AppSetting::query()->findOrFail('instansi.nama')->value);
    }

    public function test_unknown_key_falls_back_to_config_then_default(): void
    {
        config(['sinora.contoh.kunci' => 'dari config']);

        $this->assertSame('dari config', Settings::get('contoh.kunci', 'bawaan'));
        $this->assertSame('bawaan', Settings::get('tidak.ada', 'bawaan'));
        $this->assertNull(Settings::get('tidak.ada'));
    }

    public function test_stored_null_is_returned_instead_of_default(): void
    {
        Settings::set('instansi.logo_kiri_path', null);

        $this->assertNull(Settings::get('instansi.logo_kiri_path', 'bawaan'));
    }
}
