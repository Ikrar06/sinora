<?php

namespace Tests\Feature\Editor;

use App\Enums\AiJobStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Livewire\Editor\SpeakerMapping;
use App\Models\Meeting;
use App\Models\Speaker;
use App\Models\TranscriptSegment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Pemetaan pembicara (UC-06, KF-09, A6.6). Fixture: SPK_1 (15 segmen, saran
 * "Kepala Bidang"), SPK_2 (7 segmen), SPK_3 (6 segmen); paragraf 1 dimulai
 * "Rapat dibuka oleh SPK_1".
 */
class SpeakerMappingTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_page_lists_labels_with_talk_time_suggestion_and_sample(): void
    {
        $meeting = $this->importedMeeting();
        config(['sinora.ai_jwt_secret' => 'rahasia-uji-jwt-hs256-panjang-dan-kuat-12345', 'sinora.ai_public_url' => 'http://ai-publik.test']);
        $meeting->aiJobs()->create(['external_job_id' => 'job_pembicara_01', 'status' => AiJobStatus::Succeeded]);

        $this->actingAs($meeting->secretary)->get(route('meetings.speakers', $meeting))
            ->assertOk()
            ->assertSeeInOrder(['Pembicara 1', 'SPK_1', 'Waktu bicara 02:14', '15 segmen', 'Saran dari AI', 'Kepala Bidang', 'Pakai saran'])
            ->assertSee('Pembicara 3')
            ->assertSee('/v1/jobs/job_pembicara_01/playback?token=', escape: false)
            ->assertSee('#t=160,175', escape: false);
    }

    public function test_pages_render_without_audio_when_the_jwt_secret_is_missing(): void
    {
        $meeting = $this->importedMeeting();
        config(['sinora.ai_jwt_secret' => null, 'sinora.ai_public_url' => 'http://ai-publik.test']);
        $meeting->aiJobs()->create(['external_job_id' => 'job_pembicara_02', 'status' => AiJobStatus::Succeeded]);

        $this->actingAs($meeting->secretary)->get(route('meetings.speakers', $meeting))
            ->assertOk()
            ->assertSee('Cuplikan audio belum tersedia untuk rapat ini.');

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('Pemutar audio belum tersedia untuk rapat ini.');
    }

    public function test_mapping_shows_the_title_in_the_narrative_and_the_full_name_in_the_transcript(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('edit', $this->label($meeting, 'SPK_1')->id)
            ->assertSet('name', 'Kepala Bidang')
            ->set('name', '  Andi   Saputra ')
            ->set('title', 'Kepala Bidang Inovasi')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editingId', null);

        $speaker = $this->label($meeting, 'SPK_1');
        $this->assertSame('Andi Saputra', $speaker->name);
        $this->assertSame('Kepala Bidang Inovasi', $speaker->title);

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('Rapat dibuka oleh Kepala Bidang Inovasi yang menyampaikan dua agenda')
            ->assertSee('Andi Saputra · Kepala Bidang Inovasi');

        $this->assertSame('speaker_mapped', Activity::query()->latest('id')->value('event'));
    }

    public function test_choosing_a_registered_user_fills_name_and_title(): void
    {
        $meeting = $this->importedMeeting();
        $kabid = User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Rina Wulandari', 'jabatan' => 'Kepala Brida']);
        $inactive = User::factory()->create(['is_active' => false]);

        $component = Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('edit', $this->label($meeting, 'SPK_2')->id)
            ->set('userId', (string) $kabid->id)
            ->assertSet('name', 'Rina Wulandari')
            ->assertSet('title', 'Kepala Brida')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($kabid->id, $this->label($meeting, 'SPK_2')->user_id);

        $component->call('edit', $this->label($meeting, 'SPK_3')->id)
            ->set('userId', (string) $inactive->id)
            ->call('save')
            ->assertHasErrors(['userId']);
    }

    public function test_name_is_required_with_an_indonesian_message(): void
    {
        $meeting = $this->importedMeeting();

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('edit', $this->label($meeting, 'SPK_2')->id)
            ->set('name', '   ')
            ->call('save')
            ->assertHasErrors(['name' => 'required'])
            ->assertSee('nama wajib diisi');

        $this->assertNull($this->label($meeting, 'SPK_2')->name);
    }

    public function test_suggestion_is_accepted_with_one_click_and_mapping_can_be_cleared(): void
    {
        $meeting = $this->importedMeeting();
        $speaker = $this->label($meeting, 'SPK_1');

        $component = Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('useSuggestion', $speaker->id);

        $this->assertSame('Kepala Bidang', $speaker->refresh()->name);

        $component->call('clear', $speaker->id);

        $speaker->refresh();
        $this->assertNull($speaker->name);
        $this->assertNull($speaker->title);
    }

    public function test_merge_moves_segments_renames_the_label_in_the_narrative_and_can_be_undone(): void
    {
        $meeting = $this->importedMeeting();
        $spk1 = $this->label($meeting, 'SPK_1');
        $spk3 = $this->label($meeting, 'SPK_3');
        $spk1->update(['name' => 'Andi Saputra', 'title' => 'Kepala Bidang']);

        $component = Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('merge', $spk3->id, $spk1->id);

        $this->assertSame($spk1->id, $spk3->refresh()->merged_into_id);
        $this->assertSame(0, $spk3->segments()->count());
        $this->assertSame(21, $spk1->segments()->count());
        $this->assertSame(0, $spk3->talk_time_ms);
        $this->assertSame($this->talkTime($spk1), $spk1->refresh()->talk_time_ms);

        // SPK_3 di narasi ikut tampil dengan sebutan SPK_1; label yang digabung tidak bisa dipetakan sendiri.
        $narrative = $meeting->currentMinute->items()->where('text', 'like', '%SPK_3%')->value('text');
        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertSee(str_replace(['SPK_1', 'SPK_2', 'SPK_3'], ['Kepala Bidang', 'Pembicara 2', 'Kepala Bidang'], (string) $narrative));

        $component->call('merge', $this->label($meeting, 'SPK_2')->id, $spk3->id)
            ->call('edit', $spk3->id)->set('name', 'Siapa')->call('save');
        $this->assertNull($spk3->refresh()->name);
        $this->assertSame(7, $this->label($meeting, 'SPK_2')->segments()->count());

        $component->call('unmerge', $spk3->id);

        $this->assertNull($spk3->refresh()->merged_into_id);
        $this->assertSame(6, $spk3->segments()->count());
        $this->assertSame(15, $spk1->segments()->count());
        $this->assertSame($this->talkTime($spk3), $spk3->talk_time_ms);
        $this->assertSame(['speakers_merged', 'speakers_unmerged'], Activity::query()->whereIn('event', ['speakers_merged', 'speakers_unmerged'])->orderBy('id')->pluck('event')->all());
    }

    public function test_merge_rejects_itself_and_speakers_of_another_meeting(): void
    {
        $meeting = $this->importedMeeting();
        $other = Speaker::factory()->create();
        $spk1 = $this->label($meeting, 'SPK_1');

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('merge', $spk1->id, $spk1->id)
            ->assertDispatched('toast-show');
        $this->assertNull($spk1->refresh()->merged_into_id);

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('merge', $spk1->id, $other->id)
            ->assertNotFound();
    }

    public function test_moving_one_segment_recalculates_talk_time_of_both_speakers(): void
    {
        $meeting = $this->importedMeeting();
        $spk1 = $this->label($meeting, 'SPK_1');
        $spk2 = $this->label($meeting, 'SPK_2');
        $segment = $spk1->segments()->firstOrFail();

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('toggleSegments', $spk1->id)
            ->assertSee($segment->text_clean)
            ->call('moveSegment', $segment->id, $spk2->id);

        $this->assertSame($spk2->id, $segment->refresh()->speaker_id);
        $this->assertSame($spk1->id, $segment->original_speaker_id);
        $this->assertSame(14, $spk1->segments()->count());
        $this->assertSame($this->talkTime($spk1), $spk1->refresh()->talk_time_ms);
        $this->assertSame($this->talkTime($spk2), $spk2->refresh()->talk_time_ms);
        $this->assertSame('segment_speaker_changed', Activity::query()->latest('id')->value('event'));

        $foreign = TranscriptSegment::factory()->create();
        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('moveSegment', $foreign->id, $spk2->id)
            ->assertNotFound();
    }

    public function test_chair_and_locked_minutes_read_only(): void
    {
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->importedMeeting(['chair_user_id' => $pimpinan->id]);
        $spk1 = $this->label($meeting, 'SPK_1');

        $this->actingAs($pimpinan)->get(route('meetings.speakers', $meeting))
            ->assertOk()
            ->assertSee('Pemetaan hanya dapat dibaca')
            ->assertDontSee('wire:click="edit(', escape: false);

        foreach ([['edit', $spk1->id], ['useSuggestion', $spk1->id], ['clear', $spk1->id], ['merge', $spk1->id, $this->label($meeting, 'SPK_2')->id], ['unmerge', $spk1->id]] as $call) {
            Livewire::actingAs($pimpinan)->test(SpeakerMapping::class, ['meeting' => $meeting])
                ->call(...$call)
                ->assertForbidden();
        }

        $meeting->currentMinute->update(['status' => MinuteStatus::AwaitingSignature]);

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('useSuggestion', $spk1->id)
            ->assertForbidden();
        $this->assertNull($spk1->refresh()->name);

        $this->actingAs(User::factory()->create())->get(route('meetings.speakers', $meeting))->assertForbidden();
    }

    public function test_imported_segments_remember_their_original_speaker(): void
    {
        $meeting = $this->importedMeeting();

        $this->assertSame(0, $meeting->transcriptSegments()->whereColumn('original_speaker_id', '!=', 'speaker_id')->count());
        $this->assertSame(0, $meeting->transcriptSegments()->whereNull('original_speaker_id')->count());
    }

    private function label(Meeting $meeting, string $label): Speaker
    {
        return $meeting->speakers()->where('label', $label)->sole();
    }

    private function talkTime(Speaker $speaker): int
    {
        return (int) $speaker->segments()->get()->sum(fn (TranscriptSegment $s): int => $s->end_ms - $s->start_ms);
    }
}
