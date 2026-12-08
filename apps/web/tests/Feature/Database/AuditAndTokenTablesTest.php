<?php

namespace Tests\Feature\Database;

use App\Models\Meeting;
use App\Models\Minute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Tabel dari paket: `activity_log` (spatie/laravel-activitylog, KNF-08) dan
 * `personal_access_tokens` (Sanctum, dipakai halaman token API C6 / KF-17).
 */
class AuditAndTokenTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_log_accepts_ulid_and_integer_subjects(): void
    {
        // subject_id berupa string karena rapat memakai ULID, model lain bigint.
        $user = User::factory()->create();
        $meeting = Meeting::factory()->create();
        $minute = Minute::factory()->create();

        activity()->causedBy($user)->performedOn($meeting)->log('rapat dibuat');
        activity()->causedBy($user)->performedOn($minute)->log('notula dibuat');

        $logs = Activity::query()->with(['subject', 'causer'])->orderBy('id')->get();

        $this->assertCount(2, $logs);
        $this->assertTrue($logs[0]->subject->is($meeting));
        $this->assertTrue($logs[1]->subject->is($minute));
        $this->assertTrue($logs[0]->causer->is($user));
    }

    public function test_users_can_hold_api_tokens(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('SIGAP', ['minutes:read']);

        $this->assertNotEmpty($token->plainTextToken);
        $this->assertTrue($user->tokens()->first()->can('minutes:read'));
    }
}
