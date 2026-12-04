<?php

namespace Tests\Feature\Meetings;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Livewire\Dashboard\MeetingList;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Dasbor daftar rapat sesuai peran (UC-01 langkah 4, KNF-03).
 */
class MeetingListTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_cards_count_only_visible_meetings_and_filter_on_click(): void
    {
        $notulis = User::factory()->create();
        Meeting::factory()->count(2)->status(MeetingStatus::DraftReady)->create(['secretary_user_id' => $notulis->id, 'title' => 'Draf Milik Saya']);
        Meeting::factory()->status(MeetingStatus::Final)->create(['secretary_user_id' => $notulis->id, 'title' => 'Final Milik Saya']);
        Meeting::factory()->count(5)->status(MeetingStatus::DraftReady)->create(['title' => 'Draf Orang Lain']);

        $component = Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertViewHas('counts', fn (array $counts): bool => $counts === ['draft_ready' => 2, 'final' => 1])
            ->assertSee('Draf siap ditinjau')
            ->assertSee('Menunggu tanda tangan');

        $component->call('saring', 'final')
            ->assertSet('status', 'final')
            ->assertSee('Final Milik Saya')
            ->assertDontSee('Draf Milik Saya');

        $component->call('saring', 'final')->assertSet('status', '')->assertSee('Draf Milik Saya');
    }

    public function test_each_role_sees_only_its_meetings(): void
    {
        $notulis = User::factory()->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $own = Meeting::factory()->create([
            'title' => 'Rapat Uji Milik Notulis',
            'secretary_user_id' => $notulis->id,
            'chair_user_id' => $pimpinan->id,
        ]);
        Meeting::factory()->create(['title' => 'Rapat Uji Milik Orang Lain']);

        Livewire::actingAs($notulis)->test(MeetingList::class)
            ->assertSee('Rapat yang Anda catat atau buat.')
            ->assertSee('Rapat Uji Milik Notulis')
            ->assertDontSee('Rapat Uji Milik Orang Lain')
            ->assertSee('Buat Notula Baru')
            ->assertSee(route('meetings.edit', $own), escape: false);

        Livewire::actingAs($pimpinan)->test(MeetingList::class)
            ->assertSee('Rapat yang Anda pimpin.')
            ->assertSee('Rapat Uji Milik Notulis')
            ->assertDontSee('Rapat Uji Milik Orang Lain')
            ->assertDontSee('Buat Notula Baru')
            ->assertDontSee(route('meetings.edit', $own), escape: false);

        Livewire::actingAs($admin)->test(MeetingList::class)
            ->assertSee('Rapat Uji Milik Notulis')
            ->assertSee('Rapat Uji Milik Orang Lain');
    }

    public function test_rows_show_sigap_columns(): void
    {
        $meeting = Meeting::factory()->create([
            'title' => 'Rapat Koordinasi Verifikasi Berkas Inovasi',
            'date' => '2026-09-21',
            'start_time' => '08:30:00',
            'time_label' => null,
            'location' => 'Ruang Rapat BRIDA Kota Makassar',
            'chair_name' => 'Kepala Bidang',
            'status' => MeetingStatus::DraftReady,
        ]);

        Livewire::actingAs($meeting->secretary)->test(MeetingList::class)
            ->assertSeeInOrder([
                'Rapat Koordinasi Verifikasi Berkas Inovasi',
                'Senin, 21 September 2026',
                '08.30 WITA - Selesai',
                'Ruang Rapat BRIDA Kota Makassar',
                'Kepala Bidang',
                'Notulis: '.$meeting->secretary->name,
                'Draf siap',
            ]);
    }

    public function test_search_and_status_filter_narrow_the_list(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        Meeting::factory()->create(['title' => 'Rapat Evaluasi Litbang', 'location' => 'Aula Utama', 'status' => MeetingStatus::DraftReady]);
        Meeting::factory()->create(['title' => 'Rapat Verifikasi Berkas', 'chair_name' => 'Kepala Bidang Inovasi', 'status' => MeetingStatus::Scheduled]);

        Livewire::actingAs($admin)->test(MeetingList::class)
            ->set('search', 'Aula')
            ->assertSee('Rapat Evaluasi Litbang')
            ->assertDontSee('Rapat Verifikasi Berkas')
            ->set('search', 'Bidang Inovasi')
            ->assertSee('Rapat Verifikasi Berkas')
            ->assertDontSee('Rapat Evaluasi Litbang')
            ->set('search', '')
            ->set('status', MeetingStatus::DraftReady->value)
            ->assertSee('Rapat Evaluasi Litbang')
            ->assertDontSee('Rapat Verifikasi Berkas')
            ->set('status', MeetingStatus::Final->value)
            ->assertSee('Tidak ada rapat yang cocok.');
    }

    public function test_empty_list_guides_the_notulis(): void
    {
        Livewire::actingAs(User::factory()->create())->test(MeetingList::class)
            ->assertSee('Belum ada rapat. Pilih Buat Notula Baru untuk memulai.');

        Livewire::actingAs(User::factory()->role(UserRole::Pimpinan)->create())->test(MeetingList::class)
            ->assertSee('Belum ada rapat untuk Anda.');
    }

    public function test_dashboard_page_renders_for_every_role(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSeeLivewire(MeetingList::class);
        }
    }
}
