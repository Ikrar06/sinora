<?php

namespace Tests\Feature\Meetings;

use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Livewire\Editor\NarrativeEditor;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Rekam Sekarang: rapat mendadak tanpa formulir; data dilengkapi kemudian, dan notula
 * tidak dapat diajukan untuk tanda tangan sebelum tempat dan pimpinan diisi.
 */
class QuickMeetingTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_notulis_membuat_rapat_cepat_dan_diarahkan_ke_perekaman(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05 06:30:00', 'UTC'));
        $notulis = User::factory()->create();

        $response = $this->actingAs($notulis)->post(route('meetings.quick'));

        $meeting = Meeting::query()->sole();
        $response->assertRedirect(route('meetings.show', ['meeting' => $meeting, 'rekam' => 1]));
        $this->assertSame('Rapat Sabtu, 5 Desember 2026, 14.30 WITA', $meeting->title);
        $this->assertSame('2026-12-05', $meeting->date->toDateString());
        $this->assertSame('14:30', substr($meeting->start_time, 0, 5));
        $this->assertSame($notulis->id, $meeting->secretary_user_id);
        $this->assertSame(MeetingStatus::Scheduled, $meeting->status);
        $this->assertSame(['tempat', 'pimpinan rapat'], $meeting->missingDetails());
        $this->assertDatabaseHas('activity_log', ['event' => 'meeting_quick_created']);

        $this->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('Data rapat belum lengkap')
            ->assertSee('Tempat dan pimpinan rapat belum diisi')
            ->assertSee('Belum diisi');
    }

    public function test_pimpinan_tidak_dapat_membuat_rapat_cepat(): void
    {
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();

        $this->actingAs($pimpinan)->post(route('meetings.quick'))->assertForbidden();
        $this->post('/logout');
        $this->post(route('meetings.quick'))->assertRedirect(route('login'));
        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_pengajuan_tanda_tangan_ditolak_sampai_data_lengkap(): void
    {
        Queue::fake();
        $meeting = $this->importedMeeting();
        app(MinuteReview::class)->confirmAll($meeting->currentMinute, $meeting->secretary);
        $meeting->update(['location' => '', 'chair_name' => null, 'require_chair_signature' => false]);

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('submitForSignature')
            ->assertDispatched('toast-show')
            ->assertNoRedirect();
        $this->assertSame(MinuteStatus::Draft, $meeting->refresh()->currentMinute->status);

        $meeting->update(['location' => 'Ruang Rapat Brida', 'chair_name' => 'Kepala Brida']);
        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('submitForSignature');
        $this->assertSame(MinuteStatus::AwaitingSignature, $meeting->refresh()->currentMinute->status);
    }

    public function test_dibatasi_agar_tidak_membuat_rapat_berulang(): void
    {
        $notulis = User::factory()->create();
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($notulis)->post(route('meetings.quick'))->assertRedirect();
        }
        $this->actingAs($notulis)->post(route('meetings.quick'))->assertStatus(429);
    }
}
