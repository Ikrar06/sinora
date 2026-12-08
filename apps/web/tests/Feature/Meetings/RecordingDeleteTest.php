<?php

namespace Tests\Feature\Meetings;

use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\UploadStatus;
use App\Enums\UserRole;
use App\Livewire\Meetings\RecordingPanel;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakesAiService;
use Tests\TestCase;

/**
 * Tombol Hapus rekaman di halaman rapat (KNF-07, IS-08): audio dihapus di layanan AI
 * (`DELETE /v1/uploads/{id}`), baris rekaman ditandai Terhapus, dan aksi dicatat.
 */
class RecordingDeleteTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    public function test_notulis_deletes_a_recording_and_the_audio_is_removed_from_the_ai_service(): void
    {
        $meeting = Meeting::factory()->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_salah', 'filename' => 'salah-unggah.wav']);
        $this->fakeAi(['ai.test/v1/uploads/upl_salah' => Http::response(null, 204)]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertSeeHtml('data-test="hapus-rekaman-'.$recording->id.'"')
            ->call('hapusRekaman', $recording->id)
            ->assertDispatched('rapat-diperbarui')
            ->assertSee('Terhapus')
            ->assertDontSeeHtml('data-test="hapus-rekaman-'.$recording->id.'"');

        Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE' && $r->url() === 'http://ai.test/v1/uploads/upl_salah');

        $recording->refresh();
        $this->assertSame(UploadStatus::Deleted, $recording->upload_status);
        $this->assertNotNull($recording->purged_at);
        $this->assertFalse($recording->playback_ready);

        $log = Activity::query()->where('event', 'recording_deleted')->sole();
        $this->assertTrue($log->subject->is($meeting));
        $this->assertTrue($log->causer->is($meeting->secretary));
        $this->assertSame('upl_salah', $log->getExtraProperty('upload_id'));
    }

    public function test_upload_in_use_keeps_the_recording_and_other_errors_do_too(): void
    {
        $meeting = Meeting::factory()->create();
        $dipakai = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_dipakai']);
        $galat = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_galat']);
        $this->fakeAi([
            'ai.test/v1/uploads/upl_dipakai' => Http::response(['error' => ['code' => 'upload_in_use', 'message' => 'Masih dipakai']], 409),
            'ai.test/v1/uploads/upl_galat' => Http::response(['error' => ['code' => 'internal', 'message' => 'Rusak']], 500),
        ]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('hapusRekaman', $dipakai->id)
            ->call('hapusRekaman', $galat->id)
            ->assertNotDispatched('rapat-diperbarui');

        $this->assertSame(UploadStatus::Ready, $dipakai->refresh()->upload_status);
        $this->assertNull($dipakai->purged_at);
        $this->assertNull($galat->refresh()->purged_at);
        $this->assertSame(0, Activity::query()->where('event', 'recording_deleted')->count());
    }

    public function test_upload_already_gone_from_the_ai_service_is_marked_deleted(): void
    {
        $meeting = Meeting::factory()->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_hilang']);
        $this->fakeAi(['ai.test/v1/uploads/upl_hilang' => Http::response(['error' => ['code' => 'not_found', 'message' => 'Tidak ada']], 404)]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('hapusRekaman', $recording->id);

        $this->assertSame(UploadStatus::Deleted, $recording->refresh()->upload_status);
    }

    public function test_recording_of_another_meeting_cannot_be_deleted_through_this_panel(): void
    {
        $meeting = Meeting::factory()->create();
        $lain = Recording::factory()->create();
        $this->fakeAi([]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('hapusRekaman', $lain->id);

        $this->assertNull($lain->refresh()->purged_at);
        Http::assertNothingSent();
    }

    public function test_chair_cannot_delete_and_nobody_can_while_a_job_is_running(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = Meeting::factory()->create(['chair_user_id' => $chair->id]);
        $recording = Recording::factory()->for($meeting)->create();
        $this->fakeAi([]);

        Livewire::actingAs($chair)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertDontSeeHtml('data-test="hapus-rekaman-'.$recording->id.'"')
            ->call('hapusRekaman', $recording->id)
            ->assertForbidden();

        AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Running]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertDontSeeHtml('data-test="hapus-rekaman-'.$recording->id.'"')
            ->call('hapusRekaman', $recording->id)
            ->assertForbidden();

        $this->assertNull($recording->refresh()->purged_at);
        Http::assertNothingSent();
    }

    public function test_after_final_only_admin_can_delete(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $meeting = Meeting::factory()->status(MeetingStatus::Final)->create();
        $recording = Recording::factory()->for($meeting)->create(['ai_upload_id' => 'upl_final']);
        $this->fakeAi(['ai.test/v1/uploads/upl_final' => Http::response(null, 204)]);

        Livewire::actingAs($meeting->secretary)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->call('hapusRekaman', $recording->id)
            ->assertForbidden();
        $this->assertNull($recording->refresh()->purged_at);

        Livewire::actingAs($admin)->test(RecordingPanel::class, ['meeting' => $meeting])
            ->assertSeeHtml('data-test="hapus-rekaman-'.$recording->id.'"')
            ->call('hapusRekaman', $recording->id);
        $this->assertSame(UploadStatus::Deleted, $recording->refresh()->upload_status);
    }
}
