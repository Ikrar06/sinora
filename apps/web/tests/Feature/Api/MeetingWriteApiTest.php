<?php

namespace Tests\Feature\Api;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Mengubah dan menghapus rapat lewat API (KF-17), misalnya saat undangan SIGAP dijadwal ulang
 * atau dibatalkan, serta cek token.
 */
class MeetingWriteApiTest extends TestCase
{
    use RefreshDatabase;

    private User $notulis;

    private User $pimpinan;

    private Meeting $meeting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->notulis = User::factory()->role(UserRole::Notulis)->create(['email' => 'notulis@brida.test']);
        $this->pimpinan = User::factory()->role(UserRole::Pimpinan)->create(['email' => 'kabid@brida.test']);
        $this->meeting = Meeting::factory()->create([
            'title' => 'Rapat Koordinasi',
            'date' => '2026-12-15',
            'secretary_user_id' => $this->notulis->id,
            'external_ref' => 'SIGAP-UND-1',
            'participants' => ['Kepala Bidang Inovasi'],
        ]);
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
        $owner ??= User::factory()->role(UserRole::Admin)->create(['name' => 'Admin SINORA']);

        return $owner->createToken('SIGAP', $abilities)->plainTextToken;
    }

    private function url(?Meeting $meeting = null): string
    {
        return '/api/v1/meetings/'.($meeting ?? $this->meeting)->id;
    }

    public function test_reschedules_only_the_fields_sent(): void
    {
        $this->as($this->token())->patchJson($this->url(), [
            'tanggal' => '2026-12-16',
            'waktu_mulai' => '13:30',
            'tempat' => 'Aula Brida',
            'peserta' => ['Kepala Bidang Inovasi', ' Kepala Bidang Riset ', ''],
        ])->assertOk()
            ->assertJsonPath('meeting_id', $this->meeting->id)
            ->assertJsonPath('rapat.tanggal', '2026-12-16')
            ->assertJsonPath('rapat.hari_tanggal', 'Rabu, 16 Desember 2026')
            ->assertJsonPath('rapat.waktu_mulai', '13:30')
            ->assertJsonPath('rapat.tempat', 'Aula Brida')
            ->assertJsonPath('rapat.nama_acara', 'Rapat Koordinasi')
            ->assertJsonPath('rapat.peserta', ['Kepala Bidang Inovasi', 'Kepala Bidang Riset'])
            ->assertJsonPath('referensi_eksternal', 'SIGAP-UND-1');

        $log = Activity::query()->where('event', 'meeting_updated')->sole();
        $this->assertSame('api', $log->properties['via']);
        $this->assertEqualsCanonicalizing(['date', 'start_time', 'location', 'participants'], $log->properties['fields']);
    }

    public function test_changes_signers_and_can_release_the_chair_account(): void
    {
        $other = User::factory()->role(UserRole::Notulis)->create(['email' => 'notulis2@brida.test']);
        $this->as($this->token())->patchJson($this->url(), [
            'notulis_email' => 'notulis2@brida.test',
            'pimpinan_email' => 'kabid@brida.test',
            'tanda_tangan_pimpinan' => true,
        ])->assertOk();
        $this->meeting->refresh();
        $this->assertSame($other->id, $this->meeting->secretary_user_id);
        $this->assertSame($this->pimpinan->id, $this->meeting->chair_user_id);
        $this->assertTrue($this->meeting->require_chair_signature);

        // Tanda tangan pimpinan butuh akun pimpinan yang sudah tersimpan atau dikirim.
        $this->as($this->token())->patchJson($this->url(), ['pimpinan_email' => null])->assertOk();
        $this->meeting->refresh();
        $this->assertNull($this->meeting->chair_user_id);
        $this->assertFalse($this->meeting->require_chair_signature);
        $this->as($this->token())->patchJson($this->url(), ['tanda_tangan_pimpinan' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tanda_tangan_pimpinan');
    }

    public function test_rejects_blank_required_fields_and_reused_reference(): void
    {
        Meeting::factory()->create(['external_ref' => 'SIGAP-UND-2']);

        $this->as($this->token())->patchJson($this->url(), ['tempat' => '', 'tanggal' => '16-12-2026'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tempat', 'tanggal']);
        $this->as($this->token())->patchJson($this->url(), ['referensi_eksternal' => 'SIGAP-UND-2'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.referensi_eksternal.0', 'Referensi eksternal ini sudah dipakai rapat lain.');
        // Referensi miliknya sendiri boleh dikirim ulang.
        $this->as($this->token())->patchJson($this->url(), ['referensi_eksternal' => 'SIGAP-UND-1'])->assertOk();
        $this->assertSame('Rapat Koordinasi', $this->meeting->refresh()->title);
    }

    public function test_recorded_or_processed_meetings_cannot_be_changed_or_deleted(): void
    {
        $recorded = Meeting::factory()->create(['secretary_user_id' => $this->notulis->id]);
        Recording::factory()->create(['meeting_id' => $recorded->id]);
        $processed = Meeting::factory()->status(MeetingStatus::DraftReady)->create(['secretary_user_id' => $this->notulis->id]);

        foreach ([$recorded, $processed] as $meeting) {
            $this->as($this->token())->patchJson($this->url($meeting), ['tempat' => 'Aula'])
                ->assertStatus(409)
                ->assertJsonPath('message', 'Rapat sudah direkam atau diproses; ubah data rapat di SINORA.');
            $this->as($this->token())->deleteJson($this->url($meeting))
                ->assertStatus(409)
                ->assertJsonPath('message', 'Rapat sudah direkam atau diproses sehingga tidak bisa dihapus.');
            $this->assertModelExists($meeting);
        }
    }

    public function test_deletes_a_cancelled_scheduled_meeting_and_logs_it(): void
    {
        $this->as($this->token())->deleteJson($this->url())->assertNoContent();

        $this->assertModelMissing($this->meeting);
        $log = Activity::query()->where('event', 'meeting_deleted')->sole();
        $this->assertSame('SIGAP-UND-1', $log->properties['external_ref']);
        $this->assertSame('Rapat Koordinasi', $log->properties['title']);
        $this->assertSame('2026-12-15', $log->properties['date']);

        // Menghapus ulang: 404 berbahasa Indonesia, aman untuk pengiriman ulang.
        $this->as($this->token())->deleteJson($this->url())
            ->assertNotFound()
            ->assertJsonPath('message', 'Rapat tidak ditemukan.');
    }

    public function test_write_needs_the_ability_and_rights_over_the_meeting(): void
    {
        $this->as($this->token(['minutes:read']))->patchJson($this->url(), ['tempat' => 'Aula'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Token ini tidak punya kemampuan meetings:write. Minta admin SINORA membuat token dengan kemampuan itu.');
        $this->as($this->token(['minutes:read']))->deleteJson($this->url())->assertForbidden();

        // Notulis lain tidak berhak atas rapat ini; notulisnya sendiri berhak.
        $stranger = User::factory()->role(UserRole::Notulis)->create();
        $this->as($this->token(owner: $stranger))->patchJson($this->url(), ['tempat' => 'Aula'])->assertForbidden();
        $this->as($this->token(owner: $stranger))->deleteJson($this->url())->assertForbidden();
        $this->as($this->token(owner: $this->notulis))->patchJson($this->url(), ['tempat' => 'Aula'])->assertOk();

        // Akun pemilik dinonaktifkan.
        $inactive = User::factory()->role(UserRole::Admin)->create(['is_active' => false]);
        $this->as($this->token(owner: $inactive))->deleteJson($this->url())->assertForbidden();
        $this->assertModelExists($this->meeting);

        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        $this->deleteJson($this->url())->assertUnauthorized();
    }

    public function test_token_check_returns_name_abilities_and_owner(): void
    {
        $owner = User::factory()->role(UserRole::Admin)->create(['name' => 'Admin SINORA']);
        $token = $owner->createToken('SIGAP', ['minutes:read'], now()->addDays(30));

        $this->as($token->plainTextToken)->getJson('/api/v1/token')
            ->assertOk()
            ->assertJsonPath('nama_token', 'SIGAP')
            ->assertJsonPath('kemampuan', ['minutes:read'])
            ->assertJsonPath('pemilik.nama', 'Admin SINORA')
            ->assertJsonPath('pemilik.peran', 'admin')
            ->assertJsonPath('berlaku_sampai', $token->accessToken->expires_at?->copy()->timezone('Asia/Makassar')->toIso8601String());

        // Token baca saja dan token tulis saja sama-sama boleh mengecek diri.
        $this->as($this->token(['meetings:write']))->getJson('/api/v1/token')
            ->assertOk()
            ->assertJsonPath('kemampuan', ['meetings:write'])
            ->assertJsonPath('berlaku_sampai', null);
    }
}
