<?php

namespace Tests\Feature\Editor;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Exceptions\TopicChangeRejected;
use App\Domain\Notulensi\Services\MinuteVersions;
use App\Domain\Notulensi\Services\TopicEditing;
use App\Enums\TopicSource;
use App\Enums\UserRole;
use App\Livewire\Editor\TopicManager;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Kelola topik (KF-23): ubah nama, gabungkan, pisahkan. Fixture: T1 dipakai
 * I2, I3, I5, I6, I9; T2 dipakai I4, I7, I8, I10.
 */
class TopicEditingTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    private function topic(Meeting $meeting, string $key): Topic
    {
        return $meeting->topics()->where('key', $key)->sole();
    }

    /**
     * @return list<string|null> kunci topik butir pada versi `$version`
     */
    private function topicKeys(Meeting $meeting, int $version, string ...$originKeys): array
    {
        $minute = Minute::query()->where('meeting_id', $meeting->id)->where('version', $version)->sole();

        return array_map(
            fn (string $key) => $minute->items()->where('origin_key', $key)->sole()->topic?->key,
            $originKeys,
        );
    }

    public function test_editor_shows_topic_manager_to_the_secretary_only(): void
    {
        $meeting = $this->importedMeeting();

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('2 topik hasil deteksi pada versi kerja ini.')
            ->assertSee('data-test="buka-kelola-topik"', false);

        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting->update(['chair_user_id' => $chair->id]);
        $this->actingAs($chair)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertDontSee('data-test="buka-kelola-topik"', false);
    }

    public function test_secretary_renames_a_topic(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');

        Livewire::actingAs($meeting->secretary)->test(TopicManager::class, ['meeting' => $meeting])
            ->call('open', 'rename', $t1->id)
            ->assertSet('title', 'Verifikasi berkas inovasi')
            ->set('title', '  Verifikasi   berkas lomba inovasi ')
            ->call('rename')
            ->assertHasNoErrors()
            ->assertDispatched('topik-diubah')
            ->assertSee('Verifikasi berkas lomba inovasi');

        $this->assertSame('Verifikasi berkas lomba inovasi', $t1->fresh()?->title);
        $this->assertNotNull($meeting->currentMinute()->sole()->edited_at);
        $this->assertSame('topic_renamed', Activity::query()->latest('id')->first()?->event);
    }

    public function test_empty_title_is_rejected(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');

        Livewire::actingAs($meeting->secretary)->test(TopicManager::class, ['meeting' => $meeting])
            ->call('open', 'rename', $t1->id)
            ->set('title', '   ')
            ->call('rename')
            ->assertHasErrors('title');

        $this->assertSame('Verifikasi berkas inovasi', $t1->fresh()?->title);
    }

    public function test_merge_moves_working_items_and_keeps_saved_versions(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');
        $t2 = $this->topic($meeting, 'T2');

        Livewire::actingAs($meeting->secretary)->test(TopicManager::class, ['meeting' => $meeting])
            ->call('open', 'merge', $t2->id)
            ->call('merge')
            ->assertHasErrors('targetId')
            ->set('targetId', $t1->id)
            ->call('merge')
            ->assertHasNoErrors()
            ->assertDispatched('topik-diubah');

        $this->assertSame(['T1', 'T1', 'T1', 'T1'], $this->topicKeys($meeting, 2, 'I4', 'I7', 'I8', 'I10'));
        // Versi 1 (draf AI) tidak berubah, jadi T2 tetap ada untuknya.
        $this->assertSame(['T2', 'T2'], $this->topicKeys($meeting, 1, 'I4', 'I8'));
        $this->assertNotNull($t2->fresh());
        $this->assertSame('topics_merged', Activity::query()->latest('id')->first()?->event);
    }

    public function test_split_creates_a_manual_topic_after_the_source(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');
        $i2 = $this->part($meeting, 'I2');
        $i5 = $this->part($meeting, 'I5');

        Livewire::actingAs($meeting->secretary)->test(TopicManager::class, ['meeting' => $meeting])
            ->call('open', 'split', $t1->id)
            ->set('title', 'Jadwal verifikasi')
            ->set('splitItems', [$i2->id, $i5->id])
            ->call('split')
            ->assertHasNoErrors();

        $new = $meeting->topics()->where('title', 'Jadwal verifikasi')->sole();
        $this->assertSame('M1', $new->key);
        $this->assertSame(TopicSource::Manual, $new->source);
        $this->assertSame(['T1', 'M1', 'T2'], $meeting->topics()->orderBy('position')->pluck('key')->all());
        $this->assertSame(['M1', 'M1', 'T1'], $this->topicKeys($meeting, 2, 'I2', 'I5', 'I3'));
        $this->assertSame(['T1', 'T1'], $this->topicKeys($meeting, 1, 'I2', 'I5'));
    }

    public function test_split_must_leave_at_least_one_item_and_move_at_least_one(): void
    {
        $meeting = $this->importedMeeting();
        $t2 = $this->topic($meeting, 'T2');
        $all = $meeting->currentMinute()->sole()->items()->where('topic_id', $t2->id)->pluck('id')->all();
        $editing = new TopicEditing;

        try {
            $editing->split($t2, $all, 'Semua', $meeting->secretary);
            $this->fail('Pemisahan semua butir harus ditolak.');
        } catch (TopicChangeRejected) {
        }

        $this->expectException(TopicChangeRejected::class);
        $editing->split($t2, [], 'Kosong', $meeting->secretary);
    }

    public function test_topic_created_by_split_is_deleted_when_merged_back(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');
        $editing = new TopicEditing;

        $new = $editing->split($t1, [$this->part($meeting, 'I2')->id], 'Sementara', $meeting->secretary);
        $editing->merge($new, $t1, $meeting->secretary);

        $this->assertNull($new->fresh());
        $this->assertSame(['T1'], $this->topicKeys($meeting, 2, 'I2'));
    }

    public function test_topics_cannot_change_after_the_working_version_is_frozen(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');
        $working = $meeting->currentMinute()->sole();
        $working->update(['saved_at' => now()]);

        $this->expectException(MinuteNotEditable::class);
        (new TopicEditing)->rename($t1, 'Baru', $meeting->secretary);
    }

    public function test_other_users_cannot_edit_topics(): void
    {
        $meeting = $this->importedMeeting();
        $t1 = $this->topic($meeting, 'T1');
        $other = User::factory()->role(UserRole::Notulis)->create();

        Livewire::actingAs($other)->test(TopicManager::class, ['meeting' => $meeting])
            ->call('open', 'rename', $t1->id)
            ->assertForbidden();
    }

    public function test_saving_a_version_carries_topic_assignments(): void
    {
        $meeting = $this->importedMeeting();
        $editing = new TopicEditing;
        $editing->merge($this->topic($meeting, 'T2'), $this->topic($meeting, 'T1'), $meeting->secretary);

        app(MinuteVersions::class)->save($meeting, $meeting->secretary);

        $this->assertSame(['T1', 'T1'], $this->topicKeys($meeting->refresh(), 3, 'I4', 'I8'));
    }
}
