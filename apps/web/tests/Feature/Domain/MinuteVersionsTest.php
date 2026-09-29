<?php

namespace Tests\Feature\Domain;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Services\AiResultImporter;
use App\Domain\Notulensi\Services\MinuteEditing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Domain\Notulensi\Services\MinuteVersions;
use App\Enums\MinuteStatus;
use App\Models\Minute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Versi kerja dan Simpan versi (KF-12, A6.4).
 */
class MinuteVersionsTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_import_keeps_the_ai_draft_as_saved_version_1_and_opens_version_2(): void
    {
        $meeting = $this->importedMeeting();

        [$v1, $v2] = $meeting->minutes()->orderBy('version')->get()->all();
        $this->assertSame(1, $v1->version);
        $this->assertNotNull($v1->saved_at);
        $this->assertSame(AiResultImporter::AI_DRAFT_NOTE, $v1->revision_note);
        $this->assertNull($v1->created_by);
        $this->assertFalse($v1->isEditable());

        $this->assertTrue($meeting->currentMinute->is($v2));
        $this->assertSame(2, $v2->version);
        $this->assertTrue($v2->isWorkingCopy());
        $this->assertNull($v2->edited_at);
        $this->assertSame($this->contents($v1), $this->contents($v2));
    }

    public function test_save_freezes_the_working_copy_and_opens_the_next_version(): void
    {
        $meeting = $this->importedMeeting();
        $notulis = $meeting->secretary;
        (new MinuteReview)->confirm($this->part($meeting, '7'), $notulis);
        $working = $meeting->currentMinute;

        $next = (new MinuteVersions)->save($meeting, $notulis, 'Setelah dicek dengan rekaman');

        $this->assertNotNull($next);
        $working->refresh();
        $this->assertNotNull($working->saved_at);
        $this->assertSame('Setelah dicek dengan rekaman', $working->revision_note);
        $this->assertTrue($working->creator->is($notulis));
        $this->assertFalse($working->isEditable());

        $this->assertSame(3, $next->version);
        $this->assertTrue($meeting->currentMinute->is($next));
        $this->assertTrue($next->isWorkingCopy());
        $this->assertSame($this->contents($working), $this->contents($next));
        // Konfirmasi ikut tersalin, jadi kunci tidak kembali.
        $this->assertSame(1, (new MinuteReview)->unresolvedCount($next));

        $log = Activity::query()->where('event', 'minute_version_saved')->sole();
        $this->assertTrue($log->subject->is($meeting));
        $this->assertSame(2, $log->getExtraProperty('version'));
        $this->assertSame('Setelah dicek dengan rekaman', $log->getExtraProperty('revision_note'));
    }

    public function test_saving_without_changes_does_nothing(): void
    {
        $meeting = $this->importedMeeting();

        $this->assertNull((new MinuteVersions)->save($meeting, $meeting->secretary));

        $this->assertSame(2, $meeting->minutes()->count());
        $this->assertNull($meeting->currentMinute->saved_at);
        $this->assertSame(0, Activity::query()->where('event', 'minute_version_saved')->count());
    }

    public function test_saved_versions_no_longer_change(): void
    {
        $meeting = $this->importedMeeting();
        $old = $this->part($meeting, '1');
        (new MinuteEditing)->updateText($old, 'Teks baru.', $old->text);
        (new MinuteVersions)->save($meeting, $meeting->secretary);

        $this->expectException(MinuteNotEditable::class);

        (new MinuteEditing)->updateText($old->fresh(), 'Teks lain.', 'Teks baru.');
    }

    public function test_confirmation_on_a_saved_version_is_rejected(): void
    {
        $meeting = $this->importedMeeting();
        $old = $this->part($meeting, '7');
        (new MinuteReview)->confirm($this->part($meeting, 'I4'), $meeting->secretary);
        (new MinuteVersions)->save($meeting, $meeting->secretary);

        $this->expectException(MinuteNotEditable::class);

        (new MinuteReview)->confirm($old->fresh(), $meeting->secretary);
    }

    public function test_minutes_awaiting_signature_are_not_saved_as_new_versions(): void
    {
        $meeting = $this->importedMeeting();
        $meeting->currentMinute->update(['status' => MinuteStatus::AwaitingSignature, 'edited_at' => now()]);

        $this->expectException(MinuteNotEditable::class);

        (new MinuteVersions)->save($meeting, $meeting->secretary);
    }

    /**
     * Isi versi tanpa id, notula, dan stempel waktu, urut per bagian.
     *
     * @return list<array<string, mixed>>
     */
    private function contents(Minute $minute): array
    {
        return $minute->items()->reorder()->orderBy('section')->orderBy('position')->get()
            ->map(fn ($item): array => [
                'lineage_id' => $item->lineage_id,
                'section' => $item->section->value,
                'topic_id' => $item->topic_id,
                'position' => $item->position,
                'text' => $item->text,
                'speaker_labels' => $item->speaker_labels,
                'evidence' => $item->evidence === null ? null : json_encode(array_map(fn (array $quote): array => ['segment_seq' => $quote['segment_seq'], 'quote' => $quote['quote']], $item->evidence)),
                'item_keys' => $item->item_keys,
                'assignee' => $item->assignee,
                'due_date' => $item->due_date?->toDateString(),
                'flagged' => $item->flagged,
                'flag_reason' => $item->flag_reason,
                'confirmed_by' => $item->confirmed_by,
                'confirmed_at' => $item->confirmed_at?->toIso8601String(),
                'origin_key' => $item->origin_key,
            ])
            ->all();
    }
}
