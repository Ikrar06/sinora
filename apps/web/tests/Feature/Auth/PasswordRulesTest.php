<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/**
 * Aturan kata sandi produksi (KNF-02): kuat, tetapi diperiksa sepenuhnya di server SINORA.
 * Tidak ada permintaan ke layanan pihak ketiga, sehingga simpan kata sandi tetap cepat saat
 * offline (demo Expo) atau di hosting yang memblokir koneksi keluar.
 */
class PasswordRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'production';
        Http::preventStrayRequests();
        Http::fake();
    }

    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    private function lolos(string $sandi): bool
    {
        return Validator::make(['password' => $sandi], ['password' => [Password::default()]])->passes();
    }

    public function test_validasi_kata_sandi_produksi_tidak_menghubungi_layanan_luar(): void
    {
        $this->assertTrue($this->lolos('Rahasia-Brida-2026'));

        Http::assertNothingSent();
    }

    public function test_aturan_produksi_tetap_menuntut_kata_sandi_kuat(): void
    {
        $this->assertFalse($this->lolos('Pendek-1'), 'kurang dari 12 karakter');
        $this->assertFalse($this->lolos('rahasia-brida-2026'), 'tanpa huruf besar');
        $this->assertFalse($this->lolos('Rahasia-Brida-Kota'), 'tanpa angka');
        $this->assertFalse($this->lolos('RahasiaBrida2026'), 'tanpa simbol');

        Http::assertNothingSent();
    }
}
