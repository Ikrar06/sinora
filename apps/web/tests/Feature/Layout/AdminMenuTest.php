<?php

namespace Tests\Feature\Layout;

use App\Enums\UserRole;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Menu "Administrasi" di sidebar (KF-02) mengarah ke modul admin milik C
 * (routes/admin.php, C6) dan hanya tampil untuk administrator aktif.
 */
class AdminMenuTest extends TestCase
{
    use RefreshDatabase;

    private const LABEL = ['Administrasi', 'Pengguna', 'Pengaturan Aplikasi', 'Glosarium'];

    public function test_administrators_see_the_admin_menu(): void
    {
        $response = $this->actingAs(User::factory()->role(UserRole::Admin)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(self::LABEL);

        foreach (['admin.users.index', 'admin.settings', 'admin.glossary'] as $route) {
            $response->assertSee('href="'.route($route).'"', false);
        }
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonAdmin(): array
    {
        return [
            'notulis' => [UserRole::Notulis],
            'pimpinan' => [UserRole::Pimpinan],
        ];
    }

    #[DataProvider('nonAdmin')]
    public function test_other_roles_do_not_see_the_admin_menu(UserRole $role): void
    {
        $response = $this->actingAs(User::factory()->role($role)->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Administrasi');

        foreach (['admin.users.index', 'admin.settings', 'admin.glossary'] as $route) {
            $response->assertDontSee('href="'.route($route).'"', false);
        }
    }

    public function test_users_item_is_marked_current_on_user_pages(): void
    {
        $html = (string) $this->actingAs(User::factory()->role(UserRole::Admin)->create())
            ->get(route('admin.users.index'))
            ->assertOk()
            ->getContent();

        $this->assertTrue($this->linkIsCurrent($html, route('admin.users.index')));
        $this->assertFalse($this->linkIsCurrent($html, route('admin.glossary')));
    }

    /**
     * Flux menandai item sidebar aktif dengan atribut `data-current` pada
     * tautannya. Diperiksa lewat DOM karena nama kelas Tailwind Flux juga
     * memuat teks `data-current:` (varian), sehingga pencarian teks keliru.
     */
    private function linkIsCurrent(string $html, string $url): bool
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        $link = (new DOMXPath($dom))->query('//a[@data-flux-sidebar-item][@href="'.$url.'"]')?->item(0);

        $this->assertInstanceOf(DOMElement::class, $link, "Tautan sidebar {$url} tidak ditemukan.");

        return $link->hasAttribute('data-current');
    }
}
