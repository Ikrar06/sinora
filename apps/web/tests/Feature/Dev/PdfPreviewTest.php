<?php

namespace Tests\Feature\Dev;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rute pengembangan /dev/pdf-preview (ROLE_A_WEB.md A7 M0): merender templat
 * PDF milik C dari fixture kontrak, hanya saat APP_ENV=local dan hanya untuk pengguna
 * yang login (demo lewat Funnel publik tidak boleh membuka render DomPDF tanpa batas).
 */
class PdfPreviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Memuat ulang routes/web.php seolah aplikasi berjalan di lingkungan local.
     */
    private function asLocal(bool $login = true): void
    {
        $this->app['env'] = 'local';

        Route::middleware('web')->group(base_path('routes/web.php'));
        Route::getRoutes()->refreshNameLookups();

        if ($login) {
            $this->actingAs(User::factory()->create());
        }
    }

    public function test_guest_is_redirected_to_login_even_in_local(): void
    {
        $this->asLocal(login: false);

        $this->get('/dev/pdf-preview')->assertRedirect('/login');
    }

    public function test_route_is_not_registered_outside_local(): void
    {
        $this->assertFalse(Route::has('dev.pdf-preview'));

        $this->get('/dev/pdf-preview')->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function varian(): array
    {
        return [
            'lengkap' => ['lengkap'],
            'minimal' => ['minimal'],
        ];
    }

    #[DataProvider('varian')]
    public function test_local_preview_renders_a_pdf_for_each_variant(string $varian): void
    {
        $this->asLocal();

        $response = $this->get('/dev/pdf-preview?varian='.$varian);

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_full_variant_is_the_default(): void
    {
        $this->asLocal();

        $this->get('/dev/pdf-preview?html=1')
            ->assertOk()
            ->assertSee('NOTULA RAPAT')
            ->assertSee('Tindak lanjut:');
    }

    public function test_html_mode_renders_the_template_without_dompdf(): void
    {
        $this->asLocal();

        $this->get('/dev/pdf-preview?varian=minimal&html=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('NOTULA RAPAT')
            ->assertDontSee('Tindak lanjut:');
    }

    public function test_unknown_variant_returns_404(): void
    {
        $this->asLocal();

        $this->get('/dev/pdf-preview?varian=rahasia')->assertNotFound();
    }
}
