<?php

namespace Tests\Feature\Meetings;

use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Akses rapat per peran (KF-02, KNF-03, A6.11) dan kesamaan aturan antara
 * `MeetingPolicy::view()` dan `Meeting::visibleTo()`.
 */
class MeetingPolicyTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_view_and_update_follow_role_and_ownership(): void
    {
        $secretary = User::factory()->create();
        $creator = User::factory()->create();
        $otherNotulis = User::factory()->create();
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $otherChair = User::factory()->role(UserRole::Pimpinan)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        // Dibuat satu notulis, lalu notulisnya dialihkan administrator ke notulis lain.
        $meeting = Meeting::factory()->create([
            'secretary_user_id' => $secretary->id,
            'created_by' => $creator->id,
            'chair_user_id' => $chair->id,
        ]);

        $cases = [
            'notulis rapat' => [$secretary, true, true],
            'pembuat rapat' => [$creator, true, true],
            'notulis lain' => [$otherNotulis, false, false],
            'pimpinan rapat' => [$chair, true, false],
            'pimpinan lain' => [$otherChair, false, false],
            'administrator' => [$admin, true, true],
        ];

        foreach ($cases as $who => [$user, $canView, $canUpdate]) {
            $this->assertSame($canView, $user->can('view', $meeting), "lihat: {$who}");
            $this->assertSame($canUpdate, $user->can('update', $meeting), "ubah: {$who}");
        }
    }

    public function test_final_meeting_can_be_viewed_but_not_updated(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Final)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();

        $this->assertTrue($meeting->secretary->can('view', $meeting));
        $this->assertFalse($meeting->secretary->can('update', $meeting));
        $this->assertTrue($admin->can('view', $meeting));
        $this->assertFalse($admin->can('update', $meeting));
    }

    public function test_minute_content_changes_only_while_the_current_minute_is_a_draft(): void
    {
        $meeting = $this->importedMeeting();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting->update(['chair_user_id' => $pimpinan->id]);

        $this->assertTrue($meeting->secretary->can('editMinute', $meeting));
        $this->assertTrue($admin->can('editMinute', $meeting));
        $this->assertFalse($pimpinan->can('editMinute', $meeting));
        $this->assertFalse(User::factory()->create()->can('editMinute', $meeting));

        $meeting->currentMinute->update(['saved_at' => now()]);
        $this->assertFalse($meeting->fresh()->secretary->can('editMinute', $meeting->fresh()));

        $meeting->currentMinute->update(['saved_at' => null, 'status' => MinuteStatus::AwaitingSignature]);
        $this->assertFalse($meeting->fresh()->secretary->can('editMinute', $meeting->fresh()));

        $withoutMinute = Meeting::factory()->create();
        $this->assertFalse($withoutMinute->secretary->can('editMinute', $withoutMinute));
    }

    public function test_recordings_are_managed_by_editors_before_minutes_exist_and_while_no_job_runs(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();
        $meeting = Meeting::factory()->create(['chair_user_id' => $chair->id]);

        $this->assertTrue($meeting->secretary->can('manageRecordings', $meeting));
        $this->assertTrue($admin->can('manageRecordings', $meeting));
        $this->assertFalse($chair->can('manageRecordings', $meeting));
        $this->assertFalse(User::factory()->create()->can('manageRecordings', $meeting));

        $job = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Running]);
        $this->assertFalse($meeting->secretary->can('manageRecordings', $meeting));

        $job->update(['status' => AiJobStatus::Failed]);
        $this->assertTrue($meeting->secretary->can('manageRecordings', $meeting));

        $imported = $this->importedMeeting();
        $this->assertFalse($imported->secretary->can('manageRecordings', $imported));
    }

    public function test_only_notulis_and_admin_can_create_meetings(): void
    {
        $this->assertTrue(User::factory()->create()->can('create', Meeting::class));
        $this->assertTrue(User::factory()->role(UserRole::Admin)->create()->can('create', Meeting::class));
        $this->assertFalse(User::factory()->role(UserRole::Pimpinan)->create()->can('create', Meeting::class));
    }

    public function test_visible_to_matches_the_view_policy(): void
    {
        $notulis = User::factory()->create();
        $otherNotulis = User::factory()->create();
        $pimpinan = User::factory()->role(UserRole::Pimpinan)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();

        $asSecretary = Meeting::factory()->create(['secretary_user_id' => $notulis->id, 'created_by' => $notulis->id]);
        $asCreator = Meeting::factory()->create(['secretary_user_id' => $otherNotulis->id, 'created_by' => $notulis->id]);
        $chaired = Meeting::factory()->create(['secretary_user_id' => $otherNotulis->id, 'chair_user_id' => $pimpinan->id]);
        $unrelated = Meeting::factory()->create();

        $expected = [
            [$notulis, [$asSecretary, $asCreator]],
            [$otherNotulis, [$asCreator, $chaired]],
            [$pimpinan, [$chaired]],
            [$admin, [$asSecretary, $asCreator, $chaired, $unrelated]],
        ];

        foreach ($expected as [$user, $meetings]) {
            $visible = Meeting::query()->visibleTo($user)->pluck('id')->sort()->values()->all();
            $allowed = Meeting::query()->get()->filter(fn (Meeting $meeting): bool => $user->can('view', $meeting))
                ->pluck('id')->sort()->values()->all();
            $wanted = collect($meetings)->pluck('id')->sort()->values()->all();

            $this->assertSame($wanted, $visible, "visibleTo: {$user->role->value} {$user->id}");
            $this->assertSame($wanted, $allowed, "policy view: {$user->role->value} {$user->id}");
        }
    }
}
