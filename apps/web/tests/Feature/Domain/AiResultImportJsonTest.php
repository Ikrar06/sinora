<?php

namespace Tests\Feature\Domain;

use App\Domain\Notulensi\Exceptions\InvalidAiResult;
use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\Speaker;
use App\Models\TranscriptSegment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use stdClass;
use Tests\Support\ContractSchema;
use Tests\TestCase;

/**
 * `AiResultImporter::importJson` memvalidasi JSON mentah terhadap
 * `ai_result.schema.json` sebelum mengimpor.
 */
class AiResultImportJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixture_is_imported_as_working_version_two(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();

        $minute = (new AiResultImporter)->importJson($meeting, $this->hasilJson($meeting));

        $this->assertSame(2, $minute->version);
        $this->assertSame(MeetingStatus::DraftReady, $meeting->refresh()->status);
    }

    public function test_a_utf8_bom_at_the_start_is_ignored(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();

        $minute = (new AiResultImporter)->importJson($meeting, "\xEF\xBB\xBF".$this->hasilJson($meeting));

        $this->assertSame(2, $minute->version);
    }

    public function test_empty_timings_object_is_accepted(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $json = $this->hasilJson($meeting, function (stdClass $o): void {
            $o->timings_ms = new stdClass;
        });

        $this->assertStringContainsString('"timings_ms":{}', $json);
        (new AiResultImporter)->importJson($meeting, $json);

        $this->assertSame(2, $meeting->minutes()->count());
    }

    public function test_schema_violation_is_rejected_without_saving_anything(): void
    {
        foreach ([
            fn (stdClass $o) => $o->segments[0]->start_ms = 'x',
            function (stdClass $o): void {
                unset($o->narrative);
            },
        ] as $ubah) {
            $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();

            try {
                (new AiResultImporter)->importJson($meeting, $this->hasilJson($meeting, $ubah));
                $this->fail('InvalidAiResult seharusnya dilempar.');
            } catch (InvalidAiResult $e) {
                $this->assertNotEmpty($e->problems);
                foreach ($e->problems as $problem) {
                    $this->assertStringStartsWith('skema: ', $problem);
                }
            }
        }

        $this->assertSame(0, Minute::query()->count());
        $this->assertSame(0, Speaker::query()->count());
        $this->assertSame(0, TranscriptSegment::query()->count());
    }

    public function test_unknown_schema_version_is_rejected(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $json = $this->hasilJson($meeting, function (stdClass $o): void {
            $o->schema_version = '3.0';
        });

        try {
            (new AiResultImporter)->importJson($meeting, $json);
            $this->fail('InvalidAiResult seharusnya dilempar.');
        } catch (InvalidAiResult $e) {
            $this->assertStringContainsString('/schema_version', implode("\n", $e->problems));
        }
    }

    public function test_non_json_string_is_rejected(): void
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();

        try {
            (new AiResultImporter)->importJson($meeting, 'bukan json {');
            $this->fail('InvalidAiResult seharusnya dilempar.');
        } catch (InvalidAiResult $e) {
            $this->assertStringContainsString('JSON tidak valid', $e->problems[0]);
        }
    }

    private function hasilJson(Meeting $meeting, ?callable $ubah = null): string
    {
        $object = json_decode((string) file_get_contents(ContractSchema::path('fixtures/ai_result.example.json')), flags: JSON_THROW_ON_ERROR);
        $object->meeting_id = $meeting->id;
        if ($ubah !== null) {
            $ubah($object);
        }

        return json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }
}
