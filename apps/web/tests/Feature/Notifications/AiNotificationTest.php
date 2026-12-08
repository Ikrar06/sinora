<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notulensi\Ai\AiJobFailures;
use App\Domain\Notulensi\Ai\AiJobSync;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Livewire\Notifications\NotificationIndex;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesAiService;
use Tests\TestCase;

/**
 * Pemberitahuan pemrosesan AI selesai atau gagal (A6.3).
 */
class AiNotificationTest extends TestCase
{
    use FakesAiService;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureAi();
    }

    /**
     * @return array{Meeting, AiJob}
     */
    private function submitted(array $meeting = [], array $job = []): array
    {
        $m = Meeting::factory()->status(MeetingStatus::Processing)->create($meeting);
        $j = AiJob::factory()->for($m)->create(['external_job_id' => 'job_x', 'status' => AiJobStatus::Queued, ...$job]);

        return [$m, $j];
    }

    public function test_secretary_and_creator_are_notified_when_the_draft_is_ready(): void
    {
        $creator = User::factory()->role(UserRole::Admin)->create();
        [$meeting, $job] = $this->submitted(['created_by' => $creator->id], ['status' => AiJobStatus::Succeeded]);
        $this->fakeAi(['ai.test/v1/jobs/job_x/result' => Http::response($this->resultJson($meeting, 'job_x'), 200)]);

        app(AiJobSync::class)->refresh($job);

        foreach ([$meeting->secretary, $creator] as $user) {
            $notification = $user->unreadNotifications()->sole();
            $this->assertSame($meeting->id, $notification->data['meeting_id']);
            $this->assertTrue($notification->data['succeeded']);
            $this->assertSame('Draf notula siap disunting.', $notification->data['message']);
        }
    }

    public function test_failure_notifies_once_with_a_friendly_reason(): void
    {
        [$meeting, $job] = $this->submitted();

        app(AiJobSync::class)->apply($job, $this->jobStatus($meeting, 'job_x', [
            'status' => 'failed', 'stage' => 'transcribe',
            'error' => ['code' => 'STT_FAILED', 'message' => 'Model gagal', 'stage' => 'transcribe'], 'seq' => 2,
        ]));
        // Status yang sama dikirim ulang (callback dan polling) tidak menambah pemberitahuan.
        app(AiJobSync::class)->apply($job, $this->jobStatus($meeting, 'job_x', ['status' => 'failed', 'seq' => 2]));

        $notification = $meeting->secretary->notifications()->sole();
        $this->assertFalse($notification->data['succeeded']);
        $this->assertSame('Pemrosesan AI gagal: Transkripsi suara gagal. Rekaman tetap tersimpan; proses ulang dari halaman rapat.', $notification->data['message']);
    }

    public function test_inactive_users_are_skipped_and_a_shared_user_gets_one_notification(): void
    {
        $inactive = User::factory()->role(UserRole::Notulis)->inactive()->create();
        $creator = User::factory()->role(UserRole::Admin)->create();
        [, $job] = $this->submitted(['secretary_user_id' => $inactive->id, 'created_by' => $creator->id]);
        // Notulis yang juga pembuat rapat hanya menerima satu pemberitahuan.
        [$own, $ownJob] = $this->submitted(job: ['external_job_id' => 'job_y']);

        (new AiJobFailures)->markFailed($job, 'SUBMIT_ABANDONED', 'x');
        (new AiJobFailures)->markFailed($ownJob, 'SUBMIT_ABANDONED', 'x');

        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(1, $creator->notifications()->count());
        $this->assertSame(1, $own->secretary->notifications()->count());
    }

    public function test_page_lists_opens_and_marks_notifications_read(): void
    {
        [$meeting, $job] = $this->submitted();
        (new AiJobFailures)->markFailed($job, 'OUT_OF_MEMORY', 'x');
        $user = $meeting->secretary;

        $this->actingAs($user)->get(route('dashboard'))
            ->assertSee('data-test="menu-pemberitahuan"', false);

        $this->actingAs($user)->get(route('notifications'))
            ->assertOk()
            ->assertSee($meeting->title)
            ->assertSee('Memori GPU layanan AI tidak cukup.')
            ->assertSee('Tandai semua dibaca');

        $id = $user->notifications()->sole()->id;
        Livewire::actingAs($user)->test(NotificationIndex::class)
            ->call('open', $id)
            ->assertRedirect(route('meetings.show', $meeting));
        $this->assertNotNull($user->notifications()->sole()->read_at);
    }

    public function test_mark_all_read_and_other_users_notifications_are_private(): void
    {
        [$meeting, $job] = $this->submitted();
        (new AiJobFailures)->markFailed($job, 'OUT_OF_MEMORY', 'x');
        $owner = $meeting->secretary;
        $other = User::factory()->role(UserRole::Notulis)->create();

        Livewire::actingAs($other)->test(NotificationIndex::class)
            ->assertSee('Belum ada pemberitahuan.')
            ->call('open', $owner->notifications()->sole()->id)
            ->assertNotFound();

        Livewire::actingAs($owner)->test(NotificationIndex::class)->call('markAllRead');
        $this->assertSame(0, $owner->unreadNotifications()->count());
    }

    public function test_admin_sidebar_links_to_api_tokens(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertSee(route('admin.api-tokens'), false)
            ->assertSee('Token API');
    }
}
