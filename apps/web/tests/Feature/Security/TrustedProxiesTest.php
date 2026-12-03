<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * X-Forwarded-For/-Proto hanya dipercaya dari TRUSTED_PROXIES. Tanpa itu, klien
 * bisa memalsukan IP dan mengakali throttle login, throttle /v/{code}, dan log aktivitas.
 */
class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/__uji/ip', fn () => [
            'ip' => request()->ip(),
            'secure' => request()->isSecure(),
        ]);
    }

    /**
     * @param  array<string, string>  $server
     * @return array{ip: string, secure: bool}
     */
    private function probe(array $server): array
    {
        /** @var array{ip: string, secure: bool} $json */
        $json = $this->call('GET', '/__uji/ip', server: $server + [
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->assertOk()->json();

        return $json;
    }

    public function test_tanpa_proksi_tepercaya_header_diteruskan_diabaikan(): void
    {
        config(['trustedproxy.proxies' => null]);

        $hasil = $this->probe(['REMOTE_ADDR' => '198.51.100.7']);

        $this->assertSame('198.51.100.7', $hasil['ip']);
        $this->assertFalse($hasil['secure']);
    }

    public function test_proksi_dalam_daftar_dipercaya(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1, 172.16.0.0/12']);

        $hasil = $this->probe(['REMOTE_ADDR' => '172.19.0.1']);

        $this->assertSame('203.0.113.9', $hasil['ip']);
        $this->assertTrue($hasil['secure']);
    }

    public function test_klien_di_luar_daftar_tidak_bisa_memalsukan_ip(): void
    {
        config(['trustedproxy.proxies' => '172.16.0.0/12']);

        $hasil = $this->probe(['REMOTE_ADDR' => '198.51.100.7']);

        $this->assertSame('198.51.100.7', $hasil['ip']);
        $this->assertFalse($hasil['secure']);
    }

    public function test_bawaan_konfigurasi_tidak_mempercayai_siapa_pun(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));

        $hasil = $this->probe(['REMOTE_ADDR' => '198.51.100.7']);

        $this->assertSame('198.51.100.7', $hasil['ip']);
    }
}
