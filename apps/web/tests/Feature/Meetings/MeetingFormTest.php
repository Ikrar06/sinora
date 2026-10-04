<?php

namespace Tests\Feature\Meetings;

use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Livewire\Meetings\MeetingForm;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Formulir data rapat (UC-02, KF-03) dengan isian wajib sesuai UC-02 dan
 * akses sesuai `MeetingPolicy`.
 */
class MeetingFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_notulis_creates_a_scheduled_meeting(): void
    {
        $notulis = User::factory()->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();

        Livewire::actingAs($notulis)->test(MeetingForm::class)
            ->set('title', '  Rapat Koordinasi Verifikasi Berkas Inovasi ')
            ->set('date', '2026-09-21')
            ->set('startTime', '08:30')
            ->set('location', 'Ruang Rapat BRIDA Kota Makassar')
            ->set('chairName', 'Kepala Bidang')
            ->set('chairUserId', (string) $pimpinan->id)
            ->set('participantsSummary', 'Kepala Bidang dan staf verifikasi')
            ->set('participants', "Kepala Bidang\n\n  Sekretaris \r\nKepala Bidang\nStaf Verifikasi")
            ->set('agenda', "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD")
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('meetings.show', Meeting::query()->sole()));

        $meeting = Meeting::query()->sole();
        $this->assertSame('Rapat Koordinasi Verifikasi Berkas Inovasi', $meeting->title);
        $this->assertSame('2026-09-21', $meeting->date->toDateString());
        $this->assertSame('08:30:00', $meeting->start_time);
        $this->assertNull($meeting->time_label);
        $this->assertSame(MeetingStatus::Scheduled, $meeting->status);
        $this->assertTrue($meeting->secretary->is($notulis));
        $this->assertTrue($meeting->creator->is($notulis));
        $this->assertTrue($meeting->chair->is($pimpinan));
        $this->assertSame(['Kepala Bidang', 'Sekretaris', 'Staf Verifikasi'], $meeting->participants);
        $this->assertSame('meeting_created', Activity::query()->sole()->event);
    }

    public function test_required_fields_follow_uc02_with_indonesian_messages(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(MeetingForm::class)
            ->call('save')
            ->assertHasErrors(['title' => 'required', 'date' => 'required', 'startTime' => 'required', 'location' => 'required', 'chairName' => 'required'])
            ->assertHasNoErrors(['timeLabel', 'chairUserId', 'participantsSummary', 'participants', 'agenda', 'secretaryUserId']);

        $this->assertSame('Kolom nama acara wajib diisi.', $component->errors()->first('title'));
        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_form_leaves_validation_to_the_server_and_marks_required_fields(): void
    {
        // Validasi bawaan peramban berbahasa sesuai peramban ("Please fill in this field").
        $this->actingAs(User::factory()->create())->get(route('meetings.create'))
            ->assertOk()
            ->assertSee('novalidate', escape: false)
            ->assertSee('Wajib');
    }

    public function test_choosing_a_chair_account_fills_the_chair_name_unless_written_by_hand(): void
    {
        $first = User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Pimpinan Pertama']);
        $second = User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Pimpinan Kedua']);
        $notulis = User::factory()->create(['name' => 'Notulis Biasa']);

        Livewire::actingAs($notulis)->test(MeetingForm::class)
            ->set('chairUserId', (string) $first->id)
            ->assertSet('chairName', 'Pimpinan Pertama')
            // Nama hasil isian otomatis ikut berganti saat akun diganti.
            ->set('chairUserId', (string) $second->id)
            ->assertSet('chairName', 'Pimpinan Kedua')
            // Akun selain pimpinan tidak mengisi apa pun.
            ->set('chairUserId', (string) $notulis->id)
            ->assertSet('chairName', 'Pimpinan Kedua')
            // Nama atau jabatan yang ditulis sendiri tidak ditimpa.
            ->set('chairName', 'Kepala BRIDA Kota Makassar')
            ->set('chairUserId', (string) $first->id)
            ->assertSet('chairName', 'Kepala BRIDA Kota Makassar');
    }

    public function test_optional_fields_are_stored_as_null_when_blank(): void
    {
        $notulis = User::factory()->create();

        $this->validForm(Livewire::actingAs($notulis)->test(MeetingForm::class))
            ->set('timeLabel', '   ')
            ->set('participantsSummary', ' ')
            ->set('participants', "\n \n")
            ->set('agenda', '  ')
            ->call('save')
            ->assertHasNoErrors();

        $meeting = Meeting::query()->sole();
        $this->assertNull($meeting->time_label);
        $this->assertNull($meeting->participants_summary);
        $this->assertNull($meeting->participants);
        $this->assertNull($meeting->agenda);
        $this->assertNull($meeting->chair_user_id);
    }

    public function test_chair_account_must_be_an_active_pimpinan(): void
    {
        $notulis = User::factory()->create();
        $inactivePimpinan = User::factory()->role(UserRole::Pimpinan)->inactive()->create();

        $component = $this->validForm(Livewire::actingAs($notulis)->test(MeetingForm::class));

        foreach ([$notulis->id, $inactivePimpinan->id] as $userId) {
            $component->set('chairUserId', (string) $userId)->call('save')->assertHasErrors(['chairUserId' => 'exists']);
            $this->assertSame('Pilih akun pimpinan yang aktif.', $component->errors()->first('chairUserId'));
        }

        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_participant_list_is_limited(): void
    {
        $component = $this->validForm(Livewire::actingAs(User::factory()->create())->test(MeetingForm::class));

        $tooMany = implode("\n", array_map(fn (int $i): string => "Peserta {$i}", range(1, MeetingForm::MAX_PARTICIPANTS + 1)));
        $component->set('participants', $tooMany)->call('save')->assertHasErrors('participants');
        $this->assertSame('Daftar peserta paling banyak 100 nama.', $component->errors()->first('participants'));

        $component->set('participants', str_repeat('a', 256))->call('save')->assertHasErrors('participants');
        $this->assertSame('Setiap nama peserta paling panjang 255 karakter.', $component->errors()->first('participants'));

        $this->assertSame(0, Meeting::query()->count());
    }

    public function test_admin_chooses_the_notulis_of_a_new_meeting(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $notulis = User::factory()->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();

        $component = $this->validForm(Livewire::actingAs($admin)->test(MeetingForm::class))
            ->call('save')
            ->assertHasErrors(['secretaryUserId' => 'required'])
            ->set('secretaryUserId', (string) $pimpinan->id)
            ->call('save')
            ->assertHasErrors(['secretaryUserId' => 'exists']);
        $this->assertSame('Pilih akun notulis yang aktif.', $component->errors()->first('secretaryUserId'));

        $component->set('secretaryUserId', (string) $notulis->id)->call('save')->assertHasNoErrors();

        $meeting = Meeting::query()->sole();
        $this->assertTrue($meeting->secretary->is($notulis));
        $this->assertTrue($meeting->creator->is($admin));
    }

    public function test_notulis_cannot_assign_another_notulis(): void
    {
        $notulis = User::factory()->create();
        $other = User::factory()->create();

        $this->validForm(Livewire::actingAs($notulis)->test(MeetingForm::class))
            ->set('secretaryUserId', (string) $other->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Meeting::query()->sole()->secretary->is($notulis));
    }

    public function test_notulis_edits_own_meeting_and_only_changed_fields_are_logged(): void
    {
        $meeting = Meeting::factory()->create([
            'start_time' => '09:00:00',
            'chair_name' => 'Kepala Bidang',
            'participants' => ['Kepala Bidang', 'Sekretaris'],
        ]);

        Livewire::actingAs($meeting->secretary)->test(MeetingForm::class, ['meeting' => $meeting])
            ->assertSet('title', $meeting->title)
            ->assertSet('date', $meeting->date->toDateString())
            ->assertSet('startTime', '09:00')
            ->assertSet('participants', "Kepala Bidang\nSekretaris")
            ->set('title', 'Rapat dengan judul baru')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('meetings.show', $meeting));

        $this->assertSame('Rapat dengan judul baru', $meeting->fresh()->title);
        $log = Activity::query()->where('event', 'meeting_updated')->sole();
        $this->assertSame(['title'], $log->getExtraProperty('fields'));
    }

    public function test_form_pages_follow_the_policy(): void
    {
        $meeting = Meeting::factory()->create();
        $final = Meeting::factory()->status(MeetingStatus::Final)->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting->update(['chair_user_id' => $pimpinan->id]);

        $this->actingAs($meeting->secretary)->get(route('meetings.create'))->assertOk()->assertSee('Buat Notula Baru');
        $this->actingAs($meeting->secretary)->get(route('meetings.edit', $meeting))->assertOk()->assertSee('Ubah Data Rapat');
        $this->actingAs($pimpinan)->get(route('meetings.create'))->assertForbidden();
        $this->actingAs($pimpinan)->get(route('meetings.edit', $meeting))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('meetings.edit', $meeting))->assertForbidden();
        $this->actingAs($final->secretary)->get(route('meetings.edit', $final))->assertForbidden();
    }

    public function test_saving_rechecks_access_when_the_meeting_became_final(): void
    {
        $meeting = Meeting::factory()->create(['chair_name' => 'Kepala Bidang']);
        $component = Livewire::actingAs($meeting->secretary)->test(MeetingForm::class, ['meeting' => $meeting]);

        $meeting->update(['status' => MeetingStatus::Final]);

        $component->set('title', 'Perubahan setelah final')->call('save')->assertForbidden();
        $this->assertNotSame('Perubahan setelah final', $meeting->fresh()->title);
    }

    public function test_chair_signature_defaults_from_settings_and_needs_a_chair_account(): void
    {
        $notulis = User::factory()->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();

        $this->validForm(Livewire::actingAs($notulis)->test(MeetingForm::class))
            ->assertSet('requireChairSignature', false);

        Settings::set('penandatangan.default', ['notulis', 'pimpinan']);

        $component = $this->validForm(Livewire::actingAs($notulis)->test(MeetingForm::class))
            ->assertSet('requireChairSignature', true)
            ->call('save')
            ->assertHasErrors(['requireChairSignature'])
            ->assertSee('Pilih akun pimpinan agar pimpinan dapat menandatangani notula.');

        $component->set('chairUserId', (string) $pimpinan->id)->call('save')->assertHasNoErrors();

        $this->assertTrue(Meeting::query()->sole()->require_chair_signature);
    }

    public function test_signers_are_locked_while_the_minute_awaits_signatures(): void
    {
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $other = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = Meeting::factory()->create(['chair_user_id' => $pimpinan->id, 'require_chair_signature' => true]);
        $minute = $meeting->minutes()->create(['version' => 1, 'status' => MinuteStatus::AwaitingSignature, 'saved_at' => now()]);
        $meeting->update(['current_minute_id' => $minute->id, 'status' => MeetingStatus::AwaitingSignature]);

        Livewire::actingAs($meeting->secretary)->test(MeetingForm::class, ['meeting' => $meeting])
            ->assertSee('Penanda tangan dikunci')
            ->set('chairUserId', (string) $other->id)
            ->set('requireChairSignature', false)
            ->set('location', 'Ruang Rapat Lantai 2')
            ->call('save')
            ->assertHasNoErrors();

        $meeting->refresh();
        $this->assertSame('Ruang Rapat Lantai 2', $meeting->location);
        $this->assertSame($pimpinan->id, $meeting->chair_user_id);
        $this->assertTrue($meeting->require_chair_signature);
    }

    private function validForm(Testable $component): Testable
    {
        return $component
            ->set('title', 'Rapat Koordinasi Verifikasi Berkas Inovasi')
            ->set('date', '2026-09-21')
            ->set('startTime', '08:30')
            ->set('location', 'Ruang Rapat BRIDA Kota Makassar')
            ->set('chairName', 'Kepala Bidang');
    }
}
