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
 * dengan `docs/api/`, dan unduhan memakai alamat SINORA ini.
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

        foreach (['notulis' => UserRole::Notulis, 'pimpinan' => UserRole::Pimpinan] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get('/admin/api-tokens/dokumentasi')->assertForbidden();
            $this->actingAs($user)->get('/admin/api-tokens/dokumentasi/openapi.yaml')->assertForbidden();
        }
    }

    public function test_docs_page_shows_endpoint_fields_and_every_status_with_this_app_url(): void
    {
        $meeting = $this->importedMeeting();

        $response = $this->actingAs($this->admin)->get('/admin/api-tokens/dokumentasi')
            ->assertOk()
            ->assertSee('Dokumentasi API')
            ->assertSee(ApiDocumentation::PATH)
            ->assertSee('Ambil notula rapat')
            ->assertSee('minutes:read')
            ->assertSee('60 permintaan per menit per token')
            // Contoh perintah memakai alamat aplikasi dan rapat sungguhan, bukan alamat contoh Scribe.
            ->assertSee(url('/api/v1/meetings/'.$meeting->id.'/minutes'))
            ->assertDontSee(ApiDocumentation::PLACEHOLDER_URL)
            ->assertSee('jalannya_rapat.teks')
            ->assertSee('Notula masih memiliki bagian bertanda yang belum dikonfirmasi notulis.');

        foreach ([200, 401, 403, 404, 409, 429] as $status) {
            $response->assertSee('data-test="status-'.$status.'"', false);
        }
    }

    public function test_docs_page_falls_back_to_documented_example_id_without_meetings(): void
    {
        $this->actingAs($this->admin)->get('/admin/api-tokens/dokumentasi')
            ->assertOk()
            ->assertSee(url('/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx/minutes'));
    }

    public function test_token_page_links_to_docs(): void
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
