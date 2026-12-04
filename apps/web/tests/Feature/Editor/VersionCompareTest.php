<?php

namespace Tests\Feature\Editor;

use App\Domain\Notulensi\Services\MinuteEditing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Domain\Notulensi\Services\MinuteVersions;
use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Livewire\Editor\VersionCompare;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Bandingkan dan pulihkan versi notula (KF-12).
 */
class VersionCompareTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    /**
     * Versi kerja 2: paragraf 4 diubah, satu paragraf ditambah, butir I11 dihapus.
     */
    private function editedMeeting(): Meeting
    {
        $meeting = $this->importedMeeting();
        $editing = new MinuteEditing;
        $p4 = $this->part($meeting, '4');
        $editing->updateText($p4, str_replace('174', '175', $p4->text), $p4->text);
        $editing->add($meeting->currentMinute()->sole(), MinuteSection::JalannyaRapat, 'Peserta sepakat rapat lanjutan pekan depan.');
        $editing->delete($this->part($meeting, 'I11'));

        return $meeting->refresh();
    }

    private function texts(Minute $minute): array
    {
        return $minute->items()->reorder()->orderBy('section')->orderBy('position')->pluck('text')->all();
    }

    public function test_page_compares_last_saved_version_with_the_working_copy(): void
    {
        $meeting = $this->editedMeeting();

        $this->actingAs($meeting->secretary)->get(route('meetings.versions', $meeting))
            ->assertOk()
            ->assertSeeInOrder(['1', 'diubah', '1', 'ditambah', '1', 'dihapus'])
            ->assertSee('<del class="diff-del">174</del>', false)
            ->assertSee('<ins class="diff-ins">175</ins>', false)
            ->assertSee('Peserta sepakat rapat lanjutan pekan depan.')
            ->assertSee('data-status="removed"', false)
            ->assertDontSee('data-status="same"', false)
            ->assertSee('data-test="pulihkan-versi"', false);
    }

    public function test_confirming_a_flag_counts_as_a_change(): void
    {
        $meeting = $this->importedMeeting();
        app(MinuteReview::class)->confirm($this->part($meeting, '7'), $meeting->secretary);

        $this->actingAs($meeting->secretary)->get(route('meetings.versions', $meeting))
            ->assertOk()
            ->assertSee('Sebelumnya bertanda, belum dikonfirmasi')
            ->assertSee('Sekarang tanda sudah dikonfirmasi');
    }

    public function test_unchanged_parts_can_be_shown(): void
    {
        $meeting = $this->editedMeeting();

        Livewire::actingAs($meeting->secretary)->test(VersionCompare::class, ['meeting' => $meeting])
            ->assertSet('from', 1)
            ->assertSet('to', 2)
            ->set('showSame', true)
            ->assertSee('data-status="same"', false);
    }

    public function test_restore_keeps_working_edits_as_a_saved_version(): void
    {
        $meeting = $this->editedMeeting();
        $original = $this->texts(Minute::query()->where('meeting_id', $meeting->id)->where('version', 1)->sole());

        Livewire::actingAs($meeting->secretary)->test(VersionCompare::class, ['meeting' => $meeting])
            ->call('restore')
            ->assertRedirect(route('meetings.editor', $meeting));

        $meeting->refresh();
        $v2 = Minute::query()->where('meeting_id', $meeting->id)->where('version', 2)->sole();
        $this->assertNotNull($v2->saved_at);
        $this->assertSame('Disimpan otomatis sebelum memulihkan versi 1', $v2->revision_note);
        $this->assertContains('Peserta sepakat rapat lanjutan pekan depan.', $this->texts($v2));

        $working = $meeting->currentMinute()->sole();
        $this->assertSame(3, $working->version);
        $this->assertTrue($working->isEditable());
        $this->assertNotNull($working->edited_at);
        $this->assertSame($original, $this->texts($working));
        $this->assertSame('minute_version_restored', Activity::query()->latest('id')->first()?->event);
    }

    public function test_restore_without_working_edits_replaces_the_working_copy(): void
    {
        $meeting = $this->editedMeeting();
        $versions = new MinuteVersions;
        $versions->save($meeting, $meeting->secretary);
        $meeting->refresh();
        $v1 = Minute::query()->where('meeting_id', $meeting->id)->where('version', 1)->sole();

        $working = $versions->restore($meeting, $v1, $meeting->secretary);

        $this->assertSame(3, $working->version);
        $this->assertSame(3, Minute::query()->where('meeting_id', $meeting->id)->count());
        $this->assertSame($this->texts($v1), $this->texts($working));
    }

    public function test_chair_reads_the_comparison_without_restore(): void
    {
        $meeting = $this->editedMeeting();
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting->update(['chair_user_id' => $chair->id]);

        $this->actingAs($chair)->get(route('meetings.versions', $meeting))
            ->assertOk()
            ->assertDontSee('data-test="pulihkan-versi"', false);

        Livewire::actingAs($chair)->test(VersionCompare::class, ['meeting' => $meeting])
            ->call('restore')
            ->assertForbidden();
    }

    public function test_no_restore_once_submitted_for_signature(): void
    {
        $meeting = $this->editedMeeting();
        $meeting->currentMinute()->sole()->update(['status' => MinuteStatus::AwaitingSignature]);

        $this->actingAs($meeting->secretary)->get(route('meetings.versions', $meeting))
            ->assertOk()
            ->assertDontSee('data-test="pulihkan-versi"', false);
    }

    public function test_other_notulis_cannot_open_the_comparison(): void
    {
        $meeting = $this->editedMeeting();
        $other = User::factory()->role(UserRole::Notulis)->create();

        $this->actingAs($other)->get(route('meetings.versions', $meeting))->assertForbidden();
    }

    public function test_editor_history_links_to_the_comparison(): void
    {
        $meeting = $this->editedMeeting();

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee(e(route('meetings.versions', ['meeting' => $meeting, 'dari' => 1, 'ke' => 2])), false)
            ->assertSee('Bandingkan atau pulihkan');
    }
}
