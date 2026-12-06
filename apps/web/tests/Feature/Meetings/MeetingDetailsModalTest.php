<?php

namespace Tests\Feature\Meetings;

use App\Domain\Notulensi\Services\QuickMeeting;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Livewire\Meetings\MeetingShow;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Modal "Lengkapi data rapat" di halaman rapat (rapat Rekam Sekarang, KF-04, UC-02).
 * Tempat dan pimpinan dilengkapi tanpa pindah halaman, karena pindah halaman
 * membuang perekam yang sedang berjalan di panel Rekaman.
 */
class MeetingDetailsModalTest extends TestCase
{
    use RefreshDatabase;

    private function quickMeeting(bool $requireChairSignature = false): Meeting
    {
        $notulis = User::factory()->create();
        $meeting = app(QuickMeeting::class)->create($notulis);
        $meeting->update(['require_chair_signature' => $requireChairSignature]);

        return $meeting->refresh();
    }

    private function notulisOf(Meeting $meeting): User
    {
        // Ambil sebagai objek sendiri: MeetingShow::mount() memuat relasi dengan kolom terbatas.
        return User::query()->findOrFail($meeting->secretary_user_id);
    }

    public function test_halaman_rapat_membuka_modal_bukan_pindah_ke_formulir(): void
    {
        $meeting = $this->quickMeeting();

        $this->actingAs($this->notulisOf($meeting))->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertSee('data-test="buka-lengkapi-data"', false)
            ->assertSee('data-test="form-lengkapi-data"', false)
            ->assertSee('perekaman tetap berjalan selama formulir ini diisi');
    }

    public function test_notulis_melengkapi_tempat_dan_pimpinan_dari_modal(): void
    {
        $meeting = $this->quickMeeting();

        Livewire::actingAs($this->notulisOf($meeting))->test(MeetingShow::class, ['meeting' => $meeting])
            ->set('tempat', '  Ruang Rapat Brida ')
            ->set('pimpinan', 'Kepala Brida Kota Makassar')
            ->call('simpanDataRapat')
            ->assertHasNoErrors()
            ->assertDispatched('modal-close', name: 'lengkapi-data')
            ->assertDispatched('toast-show')
            ->assertDontSee('Data rapat belum lengkap');

        $meeting->refresh();
        $this->assertSame('Ruang Rapat Brida', $meeting->location);
        $this->assertSame('Kepala Brida Kota Makassar', $meeting->chair_name);
        $this->assertNull($meeting->chair_user_id);
        $this->assertSame([], $meeting->missingDetails());
        $this->assertSame(MeetingStatus::Scheduled, $meeting->status);

        $log = Activity::query()->where('event', 'meeting_updated')->sole();
        $this->assertSame($meeting->secretary_user_id, $log->causer_id);
        $this->assertEqualsCanonicalizing(['location', 'chair_name'], $log->properties['fields']);
    }

    public function test_isian_wajib_kosong_ditolak_dengan_pesan_indonesia(): void
    {
        $meeting = $this->quickMeeting();

        $component = Livewire::actingAs($this->notulisOf($meeting))->test(MeetingShow::class, ['meeting' => $meeting])
            ->set('tempat', '   ')
            ->set('pimpinan', '')
            ->call('simpanDataRapat')
            ->assertHasErrors(['tempat' => 'required', 'pimpinan' => 'required'])
            ->assertNotDispatched('modal-close');

        $this->assertSame('Kolom tempat wajib diisi.', $component->errors()->first('tempat'));
        $this->assertSame('Kolom pimpinan rapat wajib diisi.', $component->errors()->first('pimpinan'));
        $this->assertSame(['tempat', 'pimpinan rapat'], $meeting->refresh()->missingDetails());
        $this->assertFalse(Activity::query()->where('event', 'meeting_updated')->exists());
    }

    public function test_akun_pimpinan_wajib_bila_tanda_tangan_pimpinan_diwajibkan(): void
    {
        $meeting = $this->quickMeeting(requireChairSignature: true);
        $chair = User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Dr. Kepala Brida']);

        $component = Livewire::actingAs($this->notulisOf($meeting))->test(MeetingShow::class, ['meeting' => $meeting])
            ->set('tempat', 'Ruang Rapat Brida')
            ->set('pimpinan', 'Kepala Brida')
            ->call('simpanDataRapat')
            ->assertHasErrors('akunPimpinan');
        $this->assertSame('Pilih akun pimpinan agar pimpinan dapat menandatangani notula.', $component->errors()->first('akunPimpinan'));
        $this->assertSame('', $meeting->refresh()->location);

        // Memilih akun mengisi nama pimpinan dari akun, kecuali ditulis sendiri.
        $component
            ->set('pimpinan', '')
            ->set('akunPimpinan', (string) $chair->id)
            ->assertSet('pimpinan', 'Dr. Kepala Brida')
            ->call('simpanDataRapat')
            ->assertHasNoErrors();

        $meeting->refresh();
        $this->assertSame($chair->id, $meeting->chair_user_id);
        $this->assertSame('Dr. Kepala Brida', $meeting->chair_name);
    }

    public function test_akun_yang_bukan_pimpinan_aktif_ditolak(): void
    {
        $meeting = $this->quickMeeting();
        $notulisLain = User::factory()->create();
        $pimpinanNonaktif = User::factory()->role(UserRole::Pimpinan)->create(['is_active' => false]);

        foreach ([$notulisLain, $pimpinanNonaktif] as $akun) {
            $component = Livewire::actingAs($this->notulisOf($meeting))->test(MeetingShow::class, ['meeting' => $meeting])
                ->set('tempat', 'Ruang Rapat Brida')
                ->set('pimpinan', 'Kepala Brida')
                ->set('akunPimpinan', (string) $akun->id)
                ->call('simpanDataRapat')
                ->assertHasErrors(['akunPimpinan' => 'exists']);
            $this->assertSame('Pilih akun pimpinan yang aktif.', $component->errors()->first('akunPimpinan'));
        }
        $this->assertNull($meeting->refresh()->chair_user_id);
    }

    public function test_pengguna_tanpa_hak_ubah_ditolak(): void
    {
        $meeting = $this->quickMeeting();
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting->update(['chair_user_id' => $chair->id]);

        // Pimpinan boleh melihat rapat tetapi tidak mengubah datanya.
        Livewire::actingAs($chair)->test(MeetingShow::class, ['meeting' => $meeting->refresh()])
            ->assertDontSee('data-test="form-lengkapi-data"', false)
            ->set('tempat', 'Ruang lain')
            ->set('pimpinan', 'Orang lain')
            ->call('simpanDataRapat')
            ->assertForbidden();

        $this->assertSame('', $meeting->refresh()->location);
    }

    public function test_rapat_final_tidak_dapat_diubah_dari_modal(): void
    {
        $meeting = $this->quickMeeting();
        $notulis = $this->notulisOf($meeting);
        $meeting->update(['status' => MeetingStatus::Final]);

        Livewire::actingAs($notulis)->test(MeetingShow::class, ['meeting' => $meeting->refresh()])
            ->set('tempat', 'Ruang Rapat Brida')
            ->set('pimpinan', 'Kepala Brida')
            ->call('simpanDataRapat')
            ->assertForbidden();

        $this->assertSame('', $meeting->refresh()->location);
    }
}
