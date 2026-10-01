<?php

namespace Tests\Feature\Domain;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\MinuteStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Konfirmasi bagian bertanda (KF-11), kunci KNF-21, dan teks Salin Teks (KF-24).
 */
class MinuteReviewTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_flagged_parts_lock_the_sigap_text_until_confirmed(): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;
        $review = new MinuteReview;

        $this->assertSame(2, $review->unresolvedCount($minute));
        $this->assertNull($review->sigapText($minute));

        $review->confirm($this->part($meeting, '7'), $meeting->secretary);
        $review->confirm($this->part($meeting, 'I4'), $meeting->secretary);

        $this->assertSame(0, $review->unresolvedCount($minute));
        $lines = explode("\n", (string) $review->sigapText($minute));
        $this->assertCount(8, $lines);
        $this->assertSame('1. Rapat dibuka oleh Pembicara 1 yang menyampaikan dua agenda, yaitu verifikasi berkas inovasi dan pembagian tim verifikator per OPD.', $lines[0]);
        $this->assertStringStartsWith('8. Rapat ditutup oleh Pembicara 1', $lines[7]);
    }

    public function test_sigap_text_uses_mapped_speaker_names(): void
    {
        $meeting = $this->importedMeeting();
        $meeting->speakers()->where('label', 'SPK_1')->update(['name' => 'Kepala Bidang Inovasi']);
        $review = new MinuteReview;
        $review->confirm($this->part($meeting, '7'), $meeting->secretary);
        $review->confirm($this->part($meeting, 'I4'), $meeting->secretary);

        $this->assertStringStartsWith('1. Rapat dibuka oleh Kepala Bidang Inovasi yang', (string) $review->sigapText($meeting->currentMinute));
    }

    public function test_confirmation_is_recorded_once_and_can_be_undone(): void
    {
        $meeting = $this->importedMeeting();
        $flagged = $this->part($meeting, '7');
        $review = new MinuteReview;

        $review->confirm($flagged, $meeting->secretary);
        $review->confirm($flagged->fresh(), $meeting->secretary);
        $this->assertTrue($flagged->fresh()->confirmer->is($meeting->secretary));
        $this->assertSame(1, Activity::query()->where('event', 'minute_item_confirmed')->count());

        $review->unconfirm($flagged->fresh());
        $this->assertNull($flagged->fresh()->confirmed_at);
        $this->assertNull($flagged->fresh()->confirmed_by);
        $this->assertSame(1, Activity::query()->where('event', 'minute_item_unconfirmed')->count());
    }

    public function test_confirm_all_confirms_all_unresolved_flagged_items(): void
    {
        $meeting = $this->importedMeeting();
        $minute = $meeting->currentMinute;
        $review = new MinuteReview;

        $this->assertSame(2, $review->unresolvedCount($minute));

        $count = $review->confirmAll($minute, $meeting->secretary);

        $this->assertSame(2, $count);
        $this->assertSame(0, $review->unresolvedCount($minute));
        $this->assertNotNull($review->sigapText($minute));
        $this->assertSame(2, Activity::query()->where('event', 'minute_item_confirmed')->count());

        $this->assertSame(0, $review->confirmAll($minute, $meeting->secretary));
    }

    public function test_unflagged_parts_are_not_confirmed(): void
    {
        $meeting = $this->importedMeeting();
        $plain = $this->part($meeting, '1');

        (new MinuteReview)->confirm($plain, $meeting->secretary);

        $this->assertNull($plain->fresh()->confirmed_at);
        $this->assertSame(0, Activity::query()->where('event', 'minute_item_confirmed')->count());
    }

    public function test_only_draft_minutes_change(): void
    {
        $meeting = $this->importedMeeting();
        $meeting->currentMinute->update(['status' => MinuteStatus::AwaitingSignature]);

        $this->expectException(MinuteNotEditable::class);

        (new MinuteReview)->confirm($this->part($meeting, '7'), $meeting->secretary);
    }
}
