<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\ApiTokenIndex;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Token API baca-saja (KF-17, KNF-09, ROLE_C_PLATFORM.md C6).
 */
class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($this->admin);
    }

    public function test_only_admin_can_open_api_tokens(): void
    {
        $this->get('/admin/api-tokens')->assertOk()->assertSee('Token API')->assertSee('Belum ada token API.');

        $this->actingAs(User::factory()->role(UserRole::Notulis)->create())->get('/admin/api-tokens')->assertForbidden();
    }

    public function test_created_token_is_read_only_and_shown_once(): void
    {
        $this->travelTo(now()->startOfDay());

        $component = Livewire::test(ApiTokenIndex::class)
            ->set('name', '  SIGAP Brida ')
            ->set('expiresInDays', '90')
            ->call('create')
            ->assertHasNoErrors()
            ->assertSee('Salin token sekarang');

        $plain = (string) $component->get('plainToken');
        $token = PersonalAccessToken::findToken($plain);
        $this->assertNotNull($token);
        $this->assertSame('SIGAP Brida', $token->name);
        $this->assertTrue($token->tokenable->is($this->admin));
        $this->assertTrue($token->can('minutes:read'));
        $this->assertFalse($token->can('meetings:write'));
        $this->assertTrue(now()->addDays(90)->equalTo($token->expires_at));

        // Nilai token tidak disimpan polos dan tidak tampil lagi setelah ditutup atau dimuat ulang.
        $this->assertDatabaseMissing('personal_access_tokens', ['token' => $plain]);
        $component->call('dismissToken')->assertSet('plainToken', null)->assertDontSee($plain);
        $this->get('/admin/api-tokens')->assertSee('SIGAP Brida')->assertDontSee($plain);

        $activity = Activity::query()->where('event', 'api_token_created')->firstOrFail();
        $this->assertSame(['minutes:read'], $activity->properties['abilities']);
        $this->assertStringNotContainsString(explode('|', $plain)[1], (string) json_encode($activity->properties));
    }

    public function test_token_can_also_create_meetings_when_checked(): void
    {
        $component = Livewire::test(ApiTokenIndex::class)
            ->set('name', 'SIGAP Undangan')
            ->set('canCreateMeetings', true)
            ->call('create')
            ->assertHasNoErrors()
            ->assertSet('canCreateMeetings', false);

        $token = PersonalAccessToken::findToken((string) $component->get('plainToken'));
        $this->assertNotNull($token);
        $this->assertTrue($token->can('minutes:read'));
        $this->assertTrue($token->can('meetings:write'));
        $this->assertSame(['minutes:read', 'meetings:write'], Activity::query()->where('event', 'api_token_created')->sole()->properties['abilities']);

        // Tabel token menampilkan kemampuan tambahan.
        $this->get('/admin/api-tokens')->assertSee('Boleh membuat dan mengubah rapat')->assertSee('Buat dan ubah rapat');
    }

    public function test_token_list_marks_tokens_of_inactive_owners(): void
    {
        // Token yang dibuat sebelum penonaktifan mencabut token (data lama) tetap terlihat bertanda.
        $inactive = User::factory()->role(UserRole::Admin)->create(['name' => 'Admin Lama', 'is_active' => false]);
        $inactive->createToken('Integrasi lama', ['minutes:read']);
        $this->admin->createToken('Integrasi aktif', ['minutes:read']);

        $this->get('/admin/api-tokens')
            ->assertOk()
            ->assertSeeInOrder(['Integrasi lama', 'Admin Lama', 'Akun nonaktif'])
            ->assertSee('Integrasi aktif');
        $this->assertSame(1, substr_count((string) $this->get('/admin/api-tokens')->getContent(), 'Akun nonaktif'));
    }

    public function test_token_without_expiry_and_validation(): void
    {
        Livewire::test(ApiTokenIndex::class)->set('name', ' ')->call('create')->assertHasErrors(['name' => 'required']);
        Livewire::test(ApiTokenIndex::class)->set('name', 'Uji')->set('expiresInDays', '7')->call('create')->assertHasErrors(['expiresInDays']);
        $this->assertSame(0, PersonalAccessToken::query()->count());

        Livewire::test(ApiTokenIndex::class)->set('name', 'Integrasi')->set('expiresInDays', '')->call('create')->assertHasNoErrors();
        $this->assertNull(PersonalAccessToken::query()->sole()->expires_at);
    }

    public function test_revoked_token_can_no_longer_be_used(): void
    {
        $plain = $this->admin->createToken('SIGAP', ['minutes:read'])->plainTextToken;
        $token = PersonalAccessToken::findToken($plain);
        $this->assertNotNull($token);

        Livewire::test(ApiTokenIndex::class)->call('revoke', $token->id);

        $this->assertNull(PersonalAccessToken::findToken($plain));
        $revoked = Activity::query()->where('event', 'api_token_revoked')->firstOrFail();
        $this->assertSame('SIGAP', $revoked->properties['name']);
        $this->assertSame($this->admin->id, (int) $revoked->causer_id);
    }
}
