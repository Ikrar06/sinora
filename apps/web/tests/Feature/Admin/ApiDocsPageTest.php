<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\ApiDocumentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Halaman Dokumentasi API di aplikasi (KF-17): dibaca dari anotasi controller yang sama
 * dengan `docs/api/`, contoh memakai alamat SINORA ini, dan unduhan memakai alamat yang sama.
 */
class ApiDocsPageTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->role(UserRole::Admin)->create();
    }

    public function test_only_admin_can_open_the_docs_and_downloads(): void
    {
        $this->get('/admin/api-tokens/dokumentasi')->assertRedirect('/login');

        foreach ([UserRole::Notulis, UserRole::Pimpinan] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get('/admin/api-tokens/dokumentasi')->assertForbidden();
            $this->actingAs($user)->get('/admin/api-tokens/dokumentasi/openapi.yaml')->assertForbidden();
        }
    }

    public function test_docs_page_lists_every_endpoint_with_params_examples_and_statuses(): void
    {
        $meeting = $this->importedMeeting();

        $response = $this->actingAs($this->admin)->get('/admin/api-tokens/dokumentasi')
            ->assertOk()
            ->assertSee('Dokumentasi API')
            ->assertSee('data-test="buka-semua"', false)
            ->assertSee('minutes:read')
            ->assertSee('meetings:write')
            ->assertDontSee(ApiDocumentation::PLACEHOLDER_URL);

        foreach (app(ApiDocumentation::class)->endpoints() as $endpoint) {
            // Tiap endpoint laci tertutup; isinya tetap ada di HTML.
            $response->assertSee('<details id="'.$endpoint->anchor().'"', false)
                ->assertDontSee('<details id="'.$endpoint->anchor().'" open', false)
                // Jalur boleh patah baris hanya setelah garis miring.
                ->assertSee(str_replace('/', '/<wbr>', e($endpoint->path)), false)
                ->assertSee($endpoint->summary());
            foreach ($endpoint->responses() as $status) {
                $response->assertSee('data-test="status-'.$endpoint->anchor().'-'.$status['status'].'"', false);
            }
        }

        // Contoh memakai alamat aplikasi dan rapat sungguhan.
        $response->assertSee(url('/api/v1/meetings/'.$meeting->id.'/minutes'))
            ->assertSee(url('/api/v1/meetings/'.$meeting->id.'/document'))
            ->assertSee(url('/api/v1/meetings?status=final,awaiting_signature&per_halaman=20'))
            // Parameter dan isi permintaan dari anotasi.
            ->assertSee('diperbarui_sejak')
            ->assertSee('notulis_email')
            ->assertSee('referensi_eksternal')
            ->assertSee('X-Sinora-Sha256')
            ->assertSee('Notula masih memiliki bagian bertanda yang belum dikonfirmasi notulis.');
    }

    public function test_docs_page_falls_back_to_documented_example_id_without_meetings(): void
    {
        $this->actingAs($this->admin)->get('/admin/api-tokens/dokumentasi')
            ->assertOk()
            ->assertSee(url('/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx/minutes'));
    }

    public function test_token_page_links_to_docs_and_highlights_menu(): void
    {
        $this->actingAs($this->admin)->get('/admin/api-tokens')
            ->assertOk()
            ->assertSee(route('admin.api-tokens.docs'));
    }

    public function test_downloads_use_this_app_url(): void
    {
        $this->actingAs($this->admin);

        $yaml = $this->get('/admin/api-tokens/dokumentasi/openapi.yaml')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="sinora-openapi.yaml"')
            ->getContent();
        $this->assertStringContainsString("url: '".rtrim(url('/'), '/')."'", (string) $yaml);
        $this->assertStringNotContainsString(ApiDocumentation::PLACEHOLDER_URL, (string) $yaml);

        $json = $this->get('/admin/api-tokens/dokumentasi/collection.json')->assertOk()->getContent();
        $collection = json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(rtrim(url('/'), '/'), $collection['variable'][0]['value']);

        $this->get('/admin/api-tokens/dokumentasi/index.html')->assertNotFound();
    }

    public function test_download_copies_match_generated_docs(): void
    {
        // `docs/` tidak ikut dirilis; `composer docs:api` menyalin keduanya ke resources/api/.
        foreach (array_keys(ApiDocumentation::DOWNLOADS) as $file) {
            $this->assertSame(
                str_replace("\r\n", "\n", (string) file_get_contents(base_path('../../docs/api/'.$file))),
                str_replace("\r\n", "\n", (string) file_get_contents(resource_path('api/'.$file))),
                "resources/api/{$file} berbeda dari docs/api/{$file}; jalankan composer docs:api.",
            );
        }
    }
}
