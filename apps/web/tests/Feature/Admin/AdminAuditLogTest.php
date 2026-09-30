<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\GlossaryIndex;
use App\Livewire\Admin\SettingsForm;
use App\Livewire\Admin\UserForm;
use App\Livewire\Admin\UserIndex;
use App\Models\GlossaryTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Aksi modul admin tercatat di log audit (KNF-08, ROLE_C_PLATFORM.md C6).
 */
class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($this->admin);
    }

    private function logged(string $event): Activity
    {
        $activity = Activity::query()->where('event', $event)->latest('id')->first();
        $this->assertNotNull($activity, "Event {$event} tidak tercatat.");
        $this->assertSame($this->admin->id, (int) $activity->causer_id, 'Pelaku harus admin yang masuk.');

        return $activity;
    }

    public function test_user_management_actions_are_logged(): void
    {
        Notification::fake();

        Livewire::test(UserForm::class)
            ->set('name', 'Citra Notulis')->set('email', 'citra@brida.go.id')->set('role', 'notulis')
            ->call('save');
        $user = User::query()->where('email', 'citra@brida.go.id')->firstOrFail();

        $created = $this->logged('user_created');
        $this->assertSame($user->id, (int) $created->subject_id);
        $this->assertSame('notulis', $created->properties['role']);
        $this->logged('activation_link_sent');

        Livewire::test(UserForm::class, ['user' => $user])->set('jabatan', 'Analis')->call('save');
        $this->assertSame(['jabatan'], $this->logged('user_updated')->properties['fields']);

        Livewire::test(UserIndex::class)->call('toggleActive', $user->id);
        $this->logged('user_deactivated');
        Livewire::test(UserIndex::class)->call('toggleActive', $user->id);
        $this->logged('user_activated');
    }

    public function test_saving_without_changes_does_not_log_update(): void
    {
        $user = User::factory()->create();

        Livewire::test(UserForm::class, ['user' => $user])->call('save');

        $this->assertFalse(Activity::query()->where('event', 'user_updated')->exists());
    }

    public function test_settings_changes_are_logged_with_changed_keys_only(): void
    {
        Storage::fake('local');

        Livewire::test(SettingsForm::class)
            ->set('nama', 'Brida Kota Makassar')
            ->set('retensiAudioHari', '30')
            ->set('logoKiri', UploadedFile::fake()->image('pemkot.png', 60, 60))
            ->call('save');

        $keys = $this->logged('settings_updated')->properties['keys'];
        sort($keys);
        $this->assertSame(['instansi.logo_kiri_path', 'instansi.nama', 'retensi.audio_hari'], $keys);

        Livewire::test(SettingsForm::class)->call('removeLogo', 'kiri');
        $this->assertSame(['instansi.logo_kiri_path'], $this->logged('settings_logo_removed')->properties['keys']);
    }

    public function test_glossary_actions_are_logged(): void
    {
        $component = Livewire::test(GlossaryIndex::class)->set('term', 'Brida')->call('save');
        $term = GlossaryTerm::query()->where('term', 'Brida')->firstOrFail();
        $this->assertSame('Brida', $this->logged('glossary_term_created')->properties['term']);

        $component->call('edit', $term->id)->set('note', 'Badan Riset')->call('save');
        $this->logged('glossary_term_updated');

        $component->set('csv', UploadedFile::fake()->createWithContent('g.csv', "istilah,keterangan\nSIGAP,Sistem Brida\nBrida,baru\n"))
            ->call('import');
        $imported = $this->logged('glossary_imported');
        $this->assertSame(1, $imported->properties['added']);
        $this->assertSame(1, $imported->properties['updated']);

        $component->call('export');
        $this->logged('glossary_exported');

        $component->call('delete', $term->id);
        $this->assertSame('Brida', $this->logged('glossary_term_deleted')->properties['term']);
    }
}
