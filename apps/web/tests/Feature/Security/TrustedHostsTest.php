<?php

namespace Tests\Feature\Security;

use App\Support\TrustedHosts;
use Illuminate\Foundation\Application;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Host tepercaya (cegah peracunan Host header, mis. tautan reset kata sandi ke domain
 * penyerang lewat Funnel). TrustHosts bawaan tidak aktif di tes/local, jadi tes ini
 * memaksanya aktif seperti di APP_ENV=production.
 */
class TrustedHostsTest extends TestCase
{
    protected function tearDown(): void
    {
        TrustHosts::flushState();
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    public function test_pola_dari_daftar_host(): void
    {
        $this->assertSame(['^localhost$', '^127\.0\.0\.1$'], TrustedHosts::patterns(' localhost, 127.0.0.1 ,'));
        $this->assertSame([], TrustedHosts::patterns(null));
    }

    public function test_bawaan_konfigurasi(): void
    {
        $this->assertSame('localhost,127.0.0.1', config('sinora.trusted_hosts'));
    }

    public function test_host_app_url_dan_daftar_diterima_host_asing_ditolak(): void
    {
        config(['app.url' => 'https://sinora-gpu.contoh.ts.net']);
        TrustHosts::at(fn (): array => TrustedHosts::patterns('localhost,127.0.0.1'));
        $middleware = new class($this->app) extends TrustHosts
        {
            public function __construct(Application $app)
            {
                parent::__construct($app);
            }

            protected function shouldSpecifyTrustedHosts()
            {
                return true;
            }
        };

        foreach (['sinora-gpu.contoh.ts.net', 'localhost', '127.0.0.1'] as $host) {
            $request = Request::create('http://'.$host.'/login');
            $response = $middleware->handle($request, fn (Request $r): Response => new Response($r->getHost()));
            $this->assertSame($host, $response->getContent());
        }

        $this->expectException(SuspiciousOperationException::class);
        $request = Request::create('http://evil.example/forgot-password');
        $middleware->handle($request, fn (Request $r): Response => new Response($r->getHost()));
    }
}
