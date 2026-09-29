<?php

namespace Tests\Feature\Domain;

use App\Domain\Notulensi\Exceptions\MinuteItemChanged;
use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Services\MinuteEditing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\MinuteItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Penyuntingan versi kerja (UC-07 langkah 3 dan 4, KF-12, KNF-17).
 */
class MinuteEditingTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_text_is_updated_logged_and_marks_the_working_copy_edited(): void
    {
        $meeting = $this->importedMeeting();
        $paragraph = $this->part($meeting, '1');
        $old = $paragraph->text;

        $this->assertTrue((new MinuteEditing)->updateText($paragraph, 'Rapat dibuka oleh Kepala Bidang.', $old));

        $this->assertSame('Rapat dibuka oleh Kepala Bidang.', $paragraph->fresh()->text);
        $this->assertNotNull($meeting->currentMinute->fresh()->edited_at);
        $log = Activity::query()->where('event', 'minute_item_updated')->sole();
        $this->assertTrue($log->subject->is($meeting));
        $this->assertSame($old, $log->getExtraProperty('old_text'));
        $this->assertSame('Rapat dibuka oleh Kepala Bidang.', $log->getExtraProperty('new_text'));
        $this->assertSame($paragraph->lineage_id, $log->getExtraProperty('lineage_id'));
    }

    public function test_editing_keeps_the_flag_and_its_confirmation(): void
    {
        $meeting = $this->importedMeeting();
        $flagged = $this->part($meeting, '7');
        $editing = new MinuteEditing;

        $editing->updateText($flagged, 'Teks tulisan notulis.', $flagged->text);
        $this->assertTrue($flagged->fresh()->isUnresolvedFlag());

        (new MinuteReview)->confirm($flagged->fresh(), $meeting->secretary);
        $editing->updateText($flagged->fresh(), 'Teks tulisan notulis, diperbaiki.', 'Teks tulisan notulis.');

        $this->assertTrue($flagged->fresh()->flagged);
        $this->assertNotNull($flagged->fresh()->confirmed_at);
    }

    public function test_text_changed_elsewhere_is_not_overwritten(): void
    {
        $meeting = $this->importedMeeting();
        $paragraph = $this->part($meeting, '1');
        $original = $paragraph->text;
        (new MinuteEditing)->updateText($paragraph, 'Dari tab lain.', $original);

        try {
            (new MinuteEditing)->updateText($paragraph->fresh(), 'Dari tab ini.', $original);
            $this->fail('MinuteItemChanged tidak dilempar.');
        } catch (MinuteItemChanged $e) {
            $this->assertSame($paragraph->id, $e->itemId);
        }

        $this->assertSame('Dari tab lain.', $paragraph->fresh()->text);
    }

    public function test_unchanged_text_is_not_saved_again(): void
    {
        $meeting = $this->importedMeeting();
        $paragraph = $this->part($meeting, '1');

        $this->assertFalse((new MinuteEditing)->updateText($paragraph, $paragraph->text, $paragraph->text));

        $this->assertNull($meeting->currentMinute->fresh()->edited_at);
        $this->assertSame(0, Activity::query()->where('event', 'minute_item_updated')->count());
    }

    public function test_paragraphs_are_added_at_the_requested_place_without_source(): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;
        $editing = new MinuteEditing;

        $top = $editing->add($minute, MinuteSection::JalannyaRapat, 'Paling atas.', 0);
        $middle = $editing->add($minute, MinuteSection::JalannyaRapat, 'Setelah paragraf 3.', 3);
        $end = $editing->add($minute, MinuteSection::JalannyaRapat, 'Paling bawah.');

        $this->assertSame(range(1, 11), $minute->narrative()->pluck('position')->all());
        $this->assertSame(1, $top->fresh()->position);
        $this->assertSame(4, $middle->fresh()->position);
        $this->assertSame(11, $end->fresh()->position);
        $this->assertFalse($end->flagged);
        $this->assertNull($end->origin_key);
        $this->assertNull($end->evidence);
        $this->assertNotEmpty($end->lineage_id);
        // Bagian lain tidak bergeser.
        $this->assertSame([1, 2, 3], $this->positions($minute, MinuteSection::PokokPembahasan));
        $this->assertSame(3, Activity::query()->where('event', 'minute_item_added')->count());
    }

    public function test_deleting_a_flagged_part_unlocks_it_and_renumbers(): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;
        $review = new MinuteReview;
        $flagged = $this->part($meeting, '7');

        (new MinuteEditing)->delete($flagged);

        $this->assertSame(1, $review->unresolvedCount($minute));
        $this->assertSame(range(1, 7), $minute->narrative()->pluck('position')->all());
        $this->assertNotContains('7', $minute->narrative()->pluck('origin_key')->all());
        // Versi 1 (draf AI) tetap memuatnya.
        $this->assertSame(1, $meeting->minutes()->where('version', 1)->sole()->items()->where('origin_key', '7')->count());

        $log = Activity::query()->where('event', 'minute_item_deleted')->sole();
        $this->assertSame($flagged->text, $log->getExtraProperty('text'));
        $this->assertTrue($log->getExtraProperty('flagged'));
        $this->assertFalse($log->getExtraProperty('was_confirmed'));
    }

    public function test_parts_are_moved_within_their_section(): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;
        $editing = new MinuteEditing;

        $this->assertTrue($editing->move($this->part($meeting, '8'), 0));
        $this->assertSame(['8', '1', '2', '3', '4', '5', '6', '7'], $minute->narrative()->pluck('origin_key')->all());

        $this->assertTrue($editing->move($this->part($meeting, '8'), 99));
        $this->assertSame(['1', '2', '3', '4', '5', '6', '7', '8'], $minute->narrative()->pluck('origin_key')->all());

        $this->assertFalse($editing->move($this->part($meeting, '8'), 7));
        $this->assertSame(2, Activity::query()->where('event', 'minute_item_moved')->count());

        $editing->move($this->part($meeting, 'I4'), 0);
        $this->assertSame(['I4', 'I2', 'I3'], $minute->items()->where('section', MinuteSection::PokokPembahasan)->pluck('origin_key')->all());
        $this->assertSame(range(1, 8), $minute->narrative()->pluck('position')->all());
    }

    public function test_follow_up_assignee_and_due_date_are_completed(): void
    {
        $meeting = $this->importedMeeting();
        $item = $this->part($meeting, 'I9');
        $editing = new MinuteEditing;

        $this->assertTrue($editing->updateFollowUp($item, 'Sekretariat', Carbon::parse('2026-10-09')));
        $this->assertFalse($editing->updateFollowUp($item->fresh(), 'Sekretariat', Carbon::parse('2026-10-09')));

        $item->refresh();
        $this->assertSame('Sekretariat', $item->assignee);
        $this->assertSame('2026-10-09', $item->due_date?->toDateString());
        $log = Activity::query()->where('event', 'minute_item_follow_up_updated')->sole();
        $this->assertSame(['assignee' => 'Staf Verifikasi', 'due_date' => null], $log->getExtraProperty('old'));
        $this->assertSame(['assignee' => 'Sekretariat', 'due_date' => '2026-10-09'], $log->getExtraProperty('new'));
    }

    public function test_follow_up_fields_belong_to_follow_up_items_only(): void
    {
        $meeting = $this->importedMeeting();

        $this->expectException(InvalidArgumentException::class);

        (new MinuteEditing)->updateFollowUp($this->part($meeting, '1'), 'Sekretariat', null);
    }

    /**
     * @param  callable(MinuteEditing, Meeting, Minute): mixed  $change
     */
    #[DataProvider('changes')]
    public function test_only_the_working_copy_changes(callable $change): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;
        $minute->update(['status' => MinuteStatus::AwaitingSignature]);

        $this->expectException(MinuteNotEditable::class);

        $change(new MinuteEditing, $meeting, $minute);
    }

    /**
     * @return array<string, array{callable(MinuteEditing, Meeting, Minute): mixed}>
     */
    public static function changes(): array
    {
        return [
            'sunting' => [fn (MinuteEditing $e, Meeting $m) => $e->updateText(self::item($m, '1'), 'x', self::item($m, '1')->text)],
            'tindak lanjut' => [fn (MinuteEditing $e, Meeting $m) => $e->updateFollowUp(self::item($m, 'I9'), 'x', null)],
            'tambah' => [fn (MinuteEditing $e, Meeting $m, Minute $minute) => $e->add($minute, MinuteSection::JalannyaRapat, 'x')],
            'hapus' => [fn (MinuteEditing $e, Meeting $m) => $e->delete(self::item($m, '1'))],
            'pindah' => [fn (MinuteEditing $e, Meeting $m) => $e->move(self::item($m, '1'), 3)],
        ];
    }

    private static function item(Meeting $meeting, string $originKey): MinuteItem
    {
        return $meeting->currentMinute()->sole()->items()->where('origin_key', $originKey)->sole();
    }

    /**
     * @return list<int>
     */
    private function positions(Minute $minute, MinuteSection $section): array
    {
        return $minute->items()->where('section', $section)->pluck('position')->all();
    }
}
