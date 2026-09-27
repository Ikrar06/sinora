<?php

namespace Tests\Feature;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Berkas rute milik C (routes/admin.php, routes/verify.php) didaftarkan
 * sekali oleh A di bootstrap/app.php (ROLE_A_WEB.md A7 M0, tabel B2).
 * Perilaku grup (non-admin ditolak, throttle) diuji C saat rutenya ditambah.
 */
class RouteRegistrationTest extends TestCase
{
    public function test_route_files_owned_by_platform_are_loaded(): void
    {
        $loaded = array_map(fn (string $path): string => (string) realpath($path), get_included_files());

        $this->assertContains(realpath(base_path('routes/admin.php')), $loaded);
        $this->assertContains(realpath(base_path('routes/verify.php')), $loaded);
    }

    public function test_admin_gate_is_defined(): void
    {
        $this->assertTrue(Gate::has('admin'));
    }

    public function test_verify_limiter_allows_30_requests_per_minute_per_ip(): void
    {
        $limiter = RateLimiter::limiter('verify');
        $this->assertNotNull($limiter);

        $limit = $limiter(Request::create('/v/KODE', server: ['REMOTE_ADDR' => '203.0.113.7']));

        $this->assertInstanceOf(Limit::class, $limit);
        $this->assertSame(30, $limit->maxAttempts);
        $this->assertSame(60, $limit->decaySeconds);
        $this->assertSame('203.0.113.7', $limit->key);
    }
}
