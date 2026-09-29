<?php

namespace Tests\Feature\Console;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\ContractSchema;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

class ImportAiResultFileTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/impor-hasil-ai');
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_imports_a_file_and_replaces_the_meeting_id(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $path = $this->write((string) file_get_contents(ContractSchema::path('fixtures/ai_result.example.json')));

        $this->artisan('sinora:impor-hasil-ai', ['rapat' => $meeting->id, 'berkas' => $path, '--ganti-meeting-id' => true])
            ->expectsOutputToContain(route('meetings.editor', $meeting))
            ->assertSuccessful();

        $this->assertSame(2, $meeting->minutes()->count());
        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);
    }

    public function test_a_file_with_a_utf8_bom_is_imported(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $path = $this->write("\xEF\xBB\xBF".file_get_contents(ContractSchema::path('fixtures/ai_result.example.json')));

        $this->artisan('sinora:impor-hasil-ai', ['rapat' => $meeting->id, 'berkas' => $path, '--ganti-meeting-id' => true])
            ->assertSuccessful();

        $this->assertSame(2, $meeting->minutes()->count());
    }

    public function test_a_missing_file_fails(): void
    {
        $meeting = Meeting::factory()->create();

        $this->artisan('sinora:impor-hasil-ai', ['rapat' => $meeting->id, 'berkas' => $this->dir.'/tidak-ada.json'])
            ->expectsOutputToContain('tidak ada')
            ->assertFailed();
    }

    public function test_a_meeting_that_already_has_minutes_fails(): void
    {
        $meeting = $this->importedMeeting();
        $path = $this->write((string) file_get_contents(ContractSchema::path('fixtures/ai_result.example.json')));

        $this->artisan('sinora:impor-hasil-ai', ['rapat' => $meeting->id, 'berkas' => $path, '--ganti-meeting-id' => true])
            ->expectsOutputToContain('sudah punya notula')
            ->assertFailed();
    }

    public function test_rejected_file_reports_problems_and_fails(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $object = json_decode((string) file_get_contents(ContractSchema::path('fixtures/ai_result.example.json')), flags: JSON_THROW_ON_ERROR);
        unset($object->narrative);
        $path = $this->write(json_encode($object, JSON_THROW_ON_ERROR));

        $this->artisan('sinora:impor-hasil-ai', ['rapat' => $meeting->id, 'berkas' => $path, '--ganti-meeting-id' => true])
            ->expectsOutputToContain('Hasil AI ditolak')
            ->assertFailed();

        $this->assertSame(0, $meeting->minutes()->count());
    }

    public function test_unknown_meeting_fails(): void
    {
        $path = $this->write('{}');

        $this->artisan('sinora:impor-hasil-ai', ['rapat' => '01J8Z6Q4X1ZZZZZZZZZZZZZZZZ', 'berkas' => $path])
            ->assertFailed();
    }

    private function write(string $contents): string
    {
        $path = $this->dir.'/hasil.json';
        File::put($path, $contents);

        return $path;
    }
}
