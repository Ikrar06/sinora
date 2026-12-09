<?php

namespace Tests\Feature\Api;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Membuat rapat lewat API (KF-17), misalnya dari undangan SIGAP.
 */
class MeetingStoreApiTest extends TestCase
{
    use RefreshDatabase;

    private User $notulis;

    private User $pimpinan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->notulis = User::factory()->role(UserRole::Notulis)->create(['email' => 'notulis@brida.test', 'name' => 'Notulis Brida']);
        $this->pimpinan = User::factory()->role(UserRole::Pimpinan)->create(['email' => 'kabid@brida.test']);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  list<string>  $abilities
     */
    private function token(array $abilities = ['minutes:read', 'meetings:write'], ?User $owner = null): string
    {
        $owner ??= User::factory()->role(UserRole::Admin)->create();

        return $owner->createToken('SIGAP', $abilities)->plainTextToken;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return array_merge([
            'nama_acara' => 'Rapat Koordinasi Inovasi Daerah',
            'tanggal' => '2026-12-15',
            'waktu_mulai' => '09:00',
            'tempat' => 'Ruang Rapat Lantai 2',
            'pimpinan_rapat' => 'Kepala Bidang Inovasi',
            'notulis_email' => 'notulis@brida.test',
            'peserta' => ['Kepala Bidang Inovasi', ' Sekretaris ', 'Kepala Bidang Inovasi', ''],
            'agenda' => 'Penyusunan laporan',
            'referensi_eksternal' => 'SIGAP-UND-1',
        ], $overrides);
    }

    public function test_creates_a_scheduled_meeting_for_the_chosen_secretary(): void
    {
        $response = $this->as($this->token())->postJson('/api/v1/meetings', $this->body([
            'pimpinan_email' => 'kabid@brida.test',
            'tanda_tangan_pimpinan' => true,
        ]))->assertCreated();

        $meeting = Meeting::query()->sole();
        $response->assertHeader('Location', route('api.v1.meetings.show', $meeting))
            ->assertJsonPath('meeting_id', $meeting->id)
            ->assertJsonPath('status', 'scheduled')
            ->assertJsonPath('referensi_eksternal', 'SIGAP-UND-1')
            ->assertJsonPath('rapat.nama_notulis', 'Notulis Brida')
            ->assertJsonPath('rapat.waktu_mulai', '09:00')
            ->assertJsonPath('rapat.peserta', ['Kepala Bidang Inovasi', 'Sekretaris'])
            ->assertJsonPath('notula.tersedia', false)
            ->assertJsonPath('tautan.notula', null);

        $this->assertSame(MeetingStatus::Scheduled, $meeting->status);
        $this->assertSame($this->notulis->id, $meeting->secretary_user_id);
        $this->assertSame($this->pimpinan->id, $meeting->chair_user_id);
        $this->assertTrue($meeting->require_chair_signature);

        $log = Activity::query()->where('event', 'meeting_created')->sole();
        $this->assertSame('api', $log->properties['via']);
        $this->assertSame('SIGAP-UND-1', $log->properties['external_ref']);
    }

    public function test_resending_the_same_reference_returns_the_existing_meeting(): void
    {
        $token = $this->token();
        $first = $this->as($token)->postJson('/api/v1/meetings', $this->body())->assertCreated()->json('meeting_id');

        $this->as($token)->postJson('/api/v1/meetings', $this->body(['nama_acara' => 'Judul lain']))
            ->assertOk()
            ->assertJsonPath('meeting_id', $first)
            ->assertJsonPath('rapat.nama_acara', 'Rapat Koordinasi Inovasi Daerah');
        $this->assertSame(1, Meeting::query()->count());

        // Tanpa referensi, setiap permintaan membuat rapat baru.
        $this->as($token)->postJson('/api/v1/meetings', $this->body(['referensi_eksternal' => null]))->assertCreated();
        $this->assertSame(2, Meeting::query()->count());
    }

    public function test_requires_the_write_ability(): void
    {
        $this->postJson('/api/v1/meetings', $this->body())->assertUnauthorized();
        $this->as($this->token(['minutes:read']))->postJson('/api/v1/meetings', $this->body())
            ->assertForbidden()
            ->assertJsonPath('message', 'Token ini tidak punya kemampuan meetings:write. Minta admin SINORA membuat token dengan kemampuan itu.');
        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_owner_must_be_allowed_to_create_meetings(): void
    {
        $owner = User::factory()->role(UserRole::Pimpinan)->create();

        $this->as($this->token(owner: $owner))->postJson('/api/v1/meetings', $this->body())->assertForbidden();
    }

    public function test_validates_like_the_meeting_form(): void
    {
        $token = $this->token();

        $this->as($token)->postJson('/api/v1/meetings', $this->body(['tempat' => '', 'tanggal' => '15-12-2026', 'waktu_mulai' => '9 pagi']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tempat', 'tanggal', 'waktu_mulai']);

        $inactive = User::factory()->role(UserRole::Notulis)->inactive()->create();
        $this->as($token)->postJson('/api/v1/meetings', $this->body(['notulis_email' => $inactive->email]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.notulis_email.0', 'Email notulis bukan akun notulis SINORA yang aktif.');
        $this->as($token)->postJson('/api/v1/meetings', $this->body(['notulis_email' => 'kabid@brida.test']))
            ->assertJsonValidationErrors('notulis_email');
        $this->as($token)->postJson('/api/v1/meetings', $this->body(['pimpinan_email' => 'notulis@brida.test']))
            ->assertJsonPath('errors.pimpinan_email.0', 'Email pimpinan bukan akun pimpinan SINORA yang aktif.');
        $this->as($token)->postJson('/api/v1/meetings', $this->body(['tanda_tangan_pimpinan' => true]))
            ->assertJsonPath('errors.tanda_tangan_pimpinan.0', 'Isi pimpinan_email agar pimpinan dapat menandatangani notula.');
        $this->as($token)->postJson('/api/v1/meetings', $this->body(['peserta' => array_fill(0, 101, 'Peserta')]))
            ->assertJsonValidationErrors('peserta');

        $this->assertSame(0, Meeting::query()->count());
    }
}
