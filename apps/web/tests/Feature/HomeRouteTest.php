<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * SINORA adalah aplikasi internal: tanpa halaman sambutan dan tanpa sisa
 * tautan starter kit Laravel (audit issue #7, R-01).
 */
class HomeRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_redirects_to_dashboard(): void
    {
        $this->get(route('home'))->assertRedirect('/dashboard');
    }

    public function test_guests_end_up_on_the_login_page(): void
    {
        $this->followingRedirects()
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('login.store'), false);
    }

    public function test_authenticated_users_land_on_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create());

        $this->followingRedirects()
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('livewire-starter-kit')
            ->assertDontSee('laravel.com');
    }

    public function test_views_contain_no_starter_kit_links(): void
    {
        $files = Finder::create()->files()->in(resource_path('views'))->name('*.php');

        foreach ($files as $file) {
            $contents = $file->getContents();

            $this->assertStringNotContainsString('livewire-starter-kit', $contents, $file->getRelativePathname());
            $this->assertStringNotContainsString('laravel.com', $contents, $file->getRelativePathname());
        }
    }
}
