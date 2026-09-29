<?php

namespace Tests\Feature\Meetings;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman rapat: informasi rapat berurutan seperti PDF SIGAP (A6.9) dan akses
 * sesuai `MeetingPolicy`.
 */
class MeetingShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_the_meeting_information_in_sigap_order(): void
    {
        $meeting = Meeting::factory()->create([
            'title' => 'Rapat Koordinasi Verifikasi Berkas Inovasi',
            'date' => '2026-09-21',
            'start_time' => '08:30:00',
            'time_label' => null,
            'location' => 'Ruang Rapat BRIDA Kota Makassar',
            'chair_name' => 'Kepala Bidang',
            'participants_summary' => 'Kepala Bidang dan staf verifikasi',
            'agenda' => "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD",
            'participants' => ['Kepala Bidang', 'Staf Verifikasi'],
        ]);

        $this->actingAs($meeting->secretary)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('Dijadwalkan')
            ->assertSee('Ubah Data Rapat')
            ->assertSeeInOrder([
                'Hari / Tanggal', 'Senin, 21 September 2026',
                'Waktu', '08.30 WITA - Selesai',
                'Tempat', 'Ruang Rapat BRIDA Kota Makassar',
                'Acara / Pembahasan', 'Rapat Koordinasi Verifikasi Berkas Inovasi',
                'Pimpinan Rapat', 'Kepala Bidang',
                'Peserta Rapat', 'Kepala Bidang dan staf verifikasi',
                'Notulis', $meeting->secretary->name,
                'Agenda', '1. Verifikasi berkas inovasi',
                'Daftar peserta', 'Staf Verifikasi',
            ]);
    }

    public function test_custom_time_label_is_shown_as_written(): void
    {
        $meeting = Meeting::factory()->create(['start_time' => '09:00:00', 'time_label' => '09.00 - 12.00 WITA']);

        $this->actingAs($meeting->secretary)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('09.00 - 12.00 WITA')
            ->assertDontSee('09.00 WITA - Selesai');
    }

    public function test_access_follows_the_policy(): void
    {
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = Meeting::factory()->create(['chair_user_id' => $pimpinan->id]);
        $final = Meeting::factory()->status(MeetingStatus::Final)->create();

        $this->actingAs(User::factory()->create())->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs(User::factory()->role(UserRole::Pimpinan)->create())->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($pimpinan)->get(route('meetings.show', $meeting))->assertOk()->assertDontSee('Ubah Data Rapat');
        $this->actingAs(User::factory()->role(UserRole::Admin)->create())->get(route('meetings.show', $meeting))->assertOk()->assertSee('Ubah Data Rapat');
        $this->actingAs($final->secretary)->get(route('meetings.show', $final))->assertOk()->assertDontSee('Ubah Data Rapat');
    }

    public function test_editors_are_warned_when_the_chair_has_no_account(): void
    {
        $warning = 'Pimpinan belum ditautkan ke akun SINORA';
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $unlinked = Meeting::factory()->create(['chair_name' => 'Kepala Bidang']);
        $linked = Meeting::factory()->create(['chair_user_id' => $pimpinan->id]);

        $this->actingAs($unlinked->secretary)->get(route('meetings.show', $unlinked))->assertOk()->assertSee($warning);
        $this->actingAs($linked->secretary)->get(route('meetings.show', $linked))->assertOk()->assertDontSee($warning);
        $this->actingAs($pimpinan)->get(route('meetings.show', $linked))->assertOk()->assertDontSee($warning);
    }

    public function test_route_accepts_ulids_in_any_case_and_rejects_other_ids(): void
    {
        // Rapat demo memakai meeting_id fixture kontrak yang berhuruf besar.
        $meeting = Meeting::factory()->create(['id' => '01J8Z6Q4X1ABCDEF1234567890']);

        $this->actingAs($meeting->secretary)->get('/meetings/01J8Z6Q4X1ABCDEF1234567890')->assertOk();
        $this->actingAs($meeting->secretary)->get('/meetings/bukan-ulid')->assertNotFound();
    }
}
