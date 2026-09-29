<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman galat bawaan Laravel memakai kunci terjemahan; `lang/id.json`
 * membuatnya berbahasa Indonesia (KNF-23).
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_forbidden_page_is_in_indonesian(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Pimpinan)->create())
            ->get(route('meetings.create'))
            ->assertForbidden()
            ->assertSee('Anda tidak berwenang melakukan tindakan ini.')
            ->assertDontSee('This action is unauthorized.');
    }

    public function test_not_found_page_is_in_indonesian(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard/meetings/create')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertDontSee('Not Found');
    }
}
