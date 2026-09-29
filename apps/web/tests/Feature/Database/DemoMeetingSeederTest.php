<?php

namespace Tests\Feature\Database;

use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\TranscriptSegment;
use App\Models\User;
use Database\Seeders\DemoMeetingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rapat demo dari fixture AiResult 2.0 (ROLE_A_WEB.md A4).
 */
class DemoMeetingSeederTest extends TestCase
{
    use RefreshDatabase;

    /** `meeting_id` di fixture kontrak. */
    private const MEETING_ID = '01J8Z6Q4X1ABCDEF1234567890';

    public function test_database_seeder_creates_a_demo_meeting_ready_for_editing(): void
    {
        $this->seed();

        $meeting = Meeting::query()->findOrFail(self::MEETING_ID);
        $this->assertSame(MeetingStatus::DraftReady, $meeting->status);
        $this->assertSame('2026-09-21', $meeting->date->toDateString());
        $this->assertSame('notulis@sinora.test', $meeting->secretary->email);
        $this->assertSame('pimpinan@sinora.test', $meeting->chair->email);

        $minute = $meeting->currentMinute;
        $this->assertSame(8, $minute->narrative()->count());
        $this->assertSame(19, $minute->items()->count());
        $this->assertSame(28, $meeting->transcriptSegments()->count());

        $job = $meeting->aiJobs()->sole();
        $this->assertSame(AiJobStatus::Succeeded, $job->status);
        $this->assertSame('job_demo_001', $job->external_job_id);
        $this->assertNotNull($job->result_imported_at);
        $this->assertTrue($job->recordings()->sole()->is($meeting->recordings()->sole()));
    }

    public function test_it_is_idempotent(): void
    {
        $this->seed(DemoMeetingSeeder::class);
        $this->seed(DemoMeetingSeeder::class);

        $this->assertSame(1, Meeting::query()->count());
        // Versi 1 (draf AI) dan versi kerja 2.
        $this->assertSame(2, Minute::query()->count());
        $this->assertSame(28, TranscriptSegment::query()->count());
        $this->assertSame(3, User::query()->count());
    }

    public function test_it_does_nothing_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        // Langsung, bukan lewat db:seed yang meminta konfirmasi di production.
        (new DemoMeetingSeeder)->run(new AiResultImporter);

        $this->assertSame(0, Meeting::query()->count());
        $this->assertSame(0, User::query()->count());
    }
}
