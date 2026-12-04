<?php

namespace Tests\Feature\Api;

use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\PublishedDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * API baca-saja KF-17 (A6.10).
 */
class MeetingMinutesApiTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    /**
     * Guard Sanctum menyimpan pengguna dari permintaan sebelumnya di dalam satu
     * tes; lupakan agar setiap permintaan memakai tokennya sendiri.
     */
    private function withFreshToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function token(?User $user = null, array $abilities = ['minutes:read']): string
    {
        $user ??= User::factory()->role(UserRole::Admin)->create();

        return $user->createToken('SIGAP', $abilities)->plainTextToken;
    }

    private function confirmedMeeting(): Meeting
    {
        $meeting = $this->importedMeeting(['location' => 'Ruang Rapat Brida', 'chair_name' => 'Kepala Bidang']);
        app(MinuteReview::class)->confirmAll($meeting->currentMinute()->sole(), $meeting->secretary);

        return $meeting->refresh();
    }

    private function url(Meeting $meeting): string
    {
        return "/api/v1/meetings/{$meeting->id}/minutes";
    }

    public function test_requires_a_token_with_the_read_ability(): void
    {
        $meeting = $this->confirmedMeeting();

        $this->getJson($this->url($meeting))->assertUnauthorized();
        $this->withFreshToken($this->token(abilities: ['lain']))->getJson($this->url($meeting))->assertForbidden();
    }

    public function test_returns_sigap_fields_and_numbered_text(): void
    {
        $meeting = $this->confirmedMeeting();
        $expected = app(MinuteReview::class)->sigapText($meeting->currentMinute()->sole());

        $response = $this->withFreshToken($this->token())->getJson($this->url($meeting))
            ->assertOk()
            ->assertJsonPath('meeting_id', $meeting->id)
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('versi', 2)
            ->assertJsonPath('nomor_dokumen', null)
            ->assertJsonPath('diterbitkan_pada', null)
            ->assertJsonPath('rapat.nama_acara', $meeting->title)
            ->assertJsonPath('rapat.tempat', 'Ruang Rapat Brida')
            ->assertJsonPath('rapat.pimpinan_rapat', 'Kepala Bidang')
            ->assertJsonPath('rapat.nama_notulis', $meeting->secretary->name)
            ->assertJsonPath('jalannya_rapat.teks', $expected);

        $paragraphs = $response->json('jalannya_rapat.paragraf');
        $this->assertCount(8, $paragraphs);
        $this->assertStringStartsWith('1. '.$paragraphs[0], (string) $expected);
        $this->assertStringNotContainsString('SPK_', $response->getContent());

        $log = Activity::query()->where('event', 'api_minutes_read')->sole();
        $this->assertSame($meeting->id, $log->subject_id);
        $this->assertSame(2, $log->properties['version']);
    }

    public function test_unconfirmed_flags_block_unpublished_minutes(): void
    {
        $meeting = $this->importedMeeting();

        $this->withFreshToken($this->token())->getJson($this->url($meeting))
            ->assertStatus(409)
            ->assertJsonPath('message', 'Notula masih memiliki bagian bertanda yang belum dikonfirmasi notulis.');
    }

    public function test_published_version_is_returned_even_while_a_revision_is_edited(): void
    {
        $meeting = $this->confirmedMeeting();
        $published = $meeting->currentMinute()->sole();
        $published->update(['status' => MinuteStatus::Final, 'saved_at' => now()]);
        PublishedDocument::factory()->create([
            'minute_id' => $published->id,
            'document_no' => 'NTL-000042',
            'published_at' => Carbon::parse('2026-09-21 02:41:00', 'UTC'),
        ]);
        // Versi revisi berikutnya sedang disunting.
        $meeting->minutes()->create(['version' => 3, 'status' => MinuteStatus::Draft]);
        $meeting->update(['current_minute_id' => $meeting->minutes()->where('version', 3)->value('id')]);

        $this->withFreshToken($this->token())->getJson($this->url($meeting))
            ->assertOk()
            ->assertJsonPath('status', 'final')
            ->assertJsonPath('versi', 2)
            ->assertJsonPath('nomor_dokumen', 'NTL-000042')
            ->assertJsonPath('diterbitkan_pada', '2026-09-21T10:41:00+08:00')
            ->assertJsonCount(8, 'jalannya_rapat.paragraf');
    }

    public function test_token_owner_needs_access_to_the_meeting(): void
    {
        $meeting = $this->confirmedMeeting();
        $other = User::factory()->role(UserRole::Notulis)->create();

        $this->withFreshToken($this->token($other))->getJson($this->url($meeting))->assertForbidden();
        $this->withFreshToken($this->token($meeting->secretary))->getJson($this->url($meeting))->assertOk();
    }

    public function test_deactivated_owner_is_rejected(): void
    {
        $meeting = $this->confirmedMeeting();
        $admin = User::factory()->role(UserRole::Admin)->inactive()->create();

        $this->withFreshToken($this->token($admin))->getJson($this->url($meeting))->assertForbidden();
    }

    public function test_missing_meeting_and_minutes_return_404(): void
    {
        $token = $this->token();

        $this->withFreshToken($token)->getJson('/api/v1/meetings/01J8Z6Q4X1ABCDEF1234567899/minutes')->assertNotFound();
        $this->withFreshToken($token)->getJson($this->url(Meeting::factory()->create()))
            ->assertNotFound()
            ->assertJsonPath('message', 'Notula rapat ini belum tersedia.');
    }

    public function test_requests_are_throttled_per_token(): void
    {
        $meeting = $this->importedMeeting();
        $token = $this->token();

        for ($i = 0; $i < 60; $i++) {
            $this->withFreshToken($token)->getJson($this->url($meeting))->assertStatus(409);
        }
        $this->withFreshToken($token)->getJson($this->url($meeting))->assertStatus(429);
        $this->withFreshToken($this->token())->getJson($this->url($meeting))->assertStatus(409);
    }
}
