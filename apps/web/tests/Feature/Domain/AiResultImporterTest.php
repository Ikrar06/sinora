<?php

namespace Tests\Feature\Domain;

use App\Domain\Notulensi\Exceptions\InvalidAiResult;
use App\Domain\Notulensi\Exceptions\MinutesAlreadyExist;
use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\MeetingStatus;
use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use App\Enums\TopicSource;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\Speaker;
use App\Models\Topic;
use App\Models\TranscriptSegment;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ContractSchema;
use Tests\TestCase;

/**
 * Impor AiResult 2.0 (ROLE_A_WEB.md A6.3) terhadap fixture kontrak.
 */
class AiResultImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_fixture_is_a_valid_ai_result(): void
    {
        $this->assertSame([], ContractSchema::errors('ai_result.schema.json', ContractSchema::fixture('ai_result.example.json')));
    }

    public function test_it_imports_speakers_segments_and_topics(): void
    {
        [$meeting, $result] = $this->meetingWithResult();

        (new AiResultImporter)->import($meeting, $result);

        $speakers = $meeting->speakers()->orderBy('label')->get();
        $this->assertSame(['SPK_1', 'SPK_2', 'SPK_3'], $speakers->pluck('label')->all());
        $first = $speakers[0];
        $this->assertSame(134000, $first->talk_time_ms);
        $this->assertSame(160000, $first->sample_start_ms);
        $this->assertSame(175000, $first->sample_end_ms);
        $this->assertSame('Kepala Bidang', $first->suggested_name);
        // Saran nama bukan pemetaan; nama diisi notulis (KF-09).
        $this->assertNull($first->name);

        $segments = $meeting->transcriptSegments()->with('speaker')->get();
        $this->assertCount(28, $segments);
        foreach ($result['segments'] as $index => $expected) {
            $segment = $segments[$index];
            $this->assertSame($expected['id'], $segment->seq);
            $this->assertSame($expected['start_ms'], $segment->start_ms);
            $this->assertSame($expected['end_ms'], $segment->end_ms);
            $this->assertSame($expected['speaker'], $segment->speaker?->label);
            $this->assertSame($expected['text_raw'], $segment->text_raw);
            $this->assertSame($expected['text_clean'], $segment->text_clean);
        }

        $topics = $meeting->topics()->get();
        $this->assertSame(['T1', 'T2'], $topics->pluck('key')->all());
        $this->assertSame([1, 2], $topics->pluck('position')->all());
        $this->assertSame('Pembagian tim verifikator per OPD', $topics[1]->title);
        $this->assertSame(TopicSource::Agenda, $topics[1]->source);
        $this->assertSame(800000, $topics[1]->start_ms);
        $this->assertSame(999000, $topics[1]->end_ms);
    }

    public function test_narrative_becomes_numbered_jalannya_rapat_paragraphs(): void
    {
        [$meeting, $result] = $this->meetingWithResult();

        $minute = (new AiResultImporter)->import($meeting, $result);

        // Versi 1 (draf AI) dibekukan; yang dikembalikan versi kerja salinannya
        // (isi keduanya dibandingkan di MinuteVersionsTest).
        $this->assertSame(2, $minute->version);
        $this->assertSame(MinuteStatus::Draft, $minute->status);
        $this->assertNull($minute->created_by);
        $this->assertTrue($minute->isWorkingCopy());
        $this->assertNotNull($meeting->minutes()->where('version', 1)->sole()->saved_at);

        $paragraphs = $minute->narrative()->get();
        $this->assertCount(8, $paragraphs);
        foreach ($result['narrative'] as $index => $expected) {
            $paragraph = $paragraphs[$index];
            $this->assertSame($expected['no'], $paragraph->position);
            $this->assertSame((string) $expected['no'], $paragraph->origin_key);
            $this->assertSame($expected['text'], $paragraph->text);
            $this->assertSame($expected['item_ids'], $paragraph->item_keys);
            $this->assertSameJson($this->evidence($expected['evidence']), $paragraph->evidence);
            $this->assertSame($expected['flagged'], $paragraph->flagged);
            $this->assertSame($expected['flag_reason'], $paragraph->flag_reason);
            $this->assertNull($paragraph->topic_id);
            $this->assertNull($paragraph->speaker_labels);
        }

        // Paragraf 7 bertanda dan belum dikonfirmasi (KF-11, KNF-21).
        $this->assertTrue($paragraphs[6]->isUnresolvedFlag());
        $this->assertSame('new_fact_in_text', $paragraphs[6]->flag_reason);
    }

    public function test_items_become_rincian_positioned_per_section(): void
    {
        [$meeting, $result] = $this->meetingWithResult();

        $minute = (new AiResultImporter)->import($meeting, $result);

        $items = $minute->items()
            ->where('section', '!=', MinuteSection::JalannyaRapat)
            ->with('topic')
            ->get()
            ->keyBy('origin_key');
        $this->assertCount(11, $items);
        foreach ($result['items'] as $expected) {
            $item = $items[$expected['id']];
            $this->assertSame($expected['section'], $item->section->value);
            $this->assertSame($expected['topic_id'], $item->topic?->key);
            $this->assertSame($expected['text'], $item->text);
            $this->assertSame($expected['speakers'], $item->speaker_labels);
            $this->assertSameJson($this->evidence($expected['evidence']), $item->evidence);
            // Tidak pernah diisi bila tidak diucapkan: null tetap null.
            $this->assertSame($expected['assignee'], $item->assignee);
            $this->assertSame($expected['due_date'], $item->due_date?->toDateString());
            $this->assertSame($expected['flagged'], $item->flagged);
            $this->assertSame($expected['flag_reason'], $item->flag_reason);
            $this->assertNull($item->item_keys);
        }

        $this->assertSame([1, 2, 3], [$items['I2']->position, $items['I3']->position, $items['I4']->position]);
        $this->assertSame([1, 2], [$items['I5']->position, $items['I7']->position]);
        $this->assertSame([1, 2, 3], [$items['I8']->position, $items['I9']->position, $items['I10']->position]);
    }

    public function test_it_marks_the_meeting_draft_ready_and_the_job_imported(): void
    {
        [$meeting, $result] = $this->meetingWithResult();
        $job = AiJob::factory()->succeeded()->create([
            'meeting_id' => $meeting->id,
            'external_job_id' => $result['job_id'],
        ]);

        $minute = (new AiResultImporter)->import($meeting, $result, $job);

        $this->assertSame(MeetingStatus::DraftReady, $meeting->status);
        $this->assertTrue($meeting->currentMinute->is($minute));
        $this->assertNotNull($job->fresh()->result_imported_at);
    }

    public function test_it_records_the_import_in_the_audit_log(): void
    {
        [$meeting, $result] = $this->meetingWithResult();

        (new AiResultImporter)->import($meeting, $result);

        $log = Activity::query()->where('event', 'ai_result_imported')->sole();
        $this->assertTrue($log->subject->is($meeting));
        $this->assertSame('job_demo_001', $log->getExtraProperty('job_id'));
        $this->assertSameJson(
            ['speakers' => 3, 'segments' => 28, 'topics' => 2, 'paragraphs' => 8, 'items' => 11, 'flagged' => 2],
            $log->getExtraProperty('counts'),
        );
        $this->assertSameJson($result['models'], $log->getExtraProperty('models'));
        $this->assertSameJson($result['timings_ms'], $log->getExtraProperty('timings_ms'));
    }

    /**
     * @return array<string, array{Closure(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function inconsistentResults(): array
    {
        return [
            'versi skema lain' => [fn (array $r) => [...$r, 'schema_version' => '3.0'], 'schema_version bukan 2.0'],
            'rapat lain' => [fn (array $r) => [...$r, 'meeting_id' => '01J8Z6Q4X1ZZZZZZZZZZZZZZZZ'], 'meeting_id bukan milik rapat ini'],
            'id segmen tidak berurutan' => [function (array $r) {
                $r['segments'][1]['id'] = 5;

                return $r;
            }, 'segments[1].id 5 seharusnya 2'],
            'pembicara segmen tidak dikenal' => [function (array $r) {
                $r['segments'][0]['speaker'] = 'SPK_9';

                return $r;
            }, 'segmen 1: pembicara SPK_9 tidak ada di speakers'],
            'label pembicara ganda' => [function (array $r) {
                $r['speakers'][1]['label'] = 'SPK_1';

                return $r;
            }, 'label pembicara SPK_1 ganda'],
            'id topik ganda' => [function (array $r) {
                $r['topics'][1]['id'] = 'T1';

                return $r;
            }, 'id topik T1 ganda'],
            'id butir ganda' => [function (array $r) {
                $r['items'][1]['id'] = 'I1';

                return $r;
            }, 'id butir I1 ganda'],
            'topik butir tidak dikenal' => [function (array $r) {
                $r['items'][1]['topic_id'] = 'T9';

                return $r;
            }, 'butir I2: topik T9 tidak ada'],
            'bukti butir ke segmen yang tidak ada' => [function (array $r) {
                $r['items'][1]['evidence'][0]['segment_id'] = 99;

                return $r;
            }, 'butir I2: bukti merujuk segmen 99 yang tidak ada'],
            'bukti paragraf ke segmen yang tidak ada' => [function (array $r) {
                $r['narrative'][0]['evidence'][0]['segment_id'] = 0;

                return $r;
            }, 'paragraf 1: bukti merujuk segmen 0 yang tidak ada'],
            'paragraf merujuk butir yang tidak ada' => [function (array $r) {
                $r['narrative'][0]['item_ids'] = ['I99'];

                return $r;
            }, 'paragraf 1: butir I99 tidak ada'],
            'nomor paragraf tidak berurutan' => [function (array $r) {
                $r['narrative'][1]['no'] = 3;

                return $r;
            }, 'narrative[1].no 3 seharusnya 2'],
        ];
    }

    #[DataProvider('inconsistentResults')]
    public function test_it_rejects_inconsistent_results_without_writing_anything(Closure $break, string $problem): void
    {
        [$meeting, $result] = $this->meetingWithResult();

        try {
            (new AiResultImporter)->import($meeting, $break($result));
            $this->fail('InvalidAiResult tidak dilempar.');
        } catch (InvalidAiResult $e) {
            $this->assertContains($problem, $e->problems);
        }

        $this->assertNothingImported($meeting);
    }

    public function test_it_rejects_a_job_of_another_meeting_or_result(): void
    {
        [$meeting, $result] = $this->meetingWithResult();
        $cases = [
            'job bukan milik rapat ini' => AiJob::factory()->create(['external_job_id' => $result['job_id']]),
            'job_id bukan milik job ini' => AiJob::factory()->create(['meeting_id' => $meeting->id, 'external_job_id' => 'job_lain']),
        ];

        foreach ($cases as $problem => $job) {
            try {
                (new AiResultImporter)->import($meeting, $result, $job);
                $this->fail('InvalidAiResult tidak dilempar.');
            } catch (InvalidAiResult $e) {
                $this->assertContains($problem, $e->problems);
            }
        }

        $this->assertNothingImported($meeting);
    }

    public function test_a_failed_write_rolls_back_the_whole_import(): void
    {
        [$meeting, $result] = $this->meetingWithResult();
        // Segmen terakhir melanggar NOT NULL setelah pembicara tersimpan.
        $result['segments'][27]['text_raw'] = null;

        try {
            (new AiResultImporter)->import($meeting, $result);
            $this->fail('QueryException tidak dilempar.');
        } catch (QueryException) {
        }

        $this->assertNothingImported($meeting);
    }

    public function test_it_refuses_to_import_twice(): void
    {
        [$meeting, $result] = $this->meetingWithResult();
        $importer = new AiResultImporter;
        $importer->import($meeting, $result);

        try {
            $importer->import($meeting, $result);
            $this->fail('MinutesAlreadyExist tidak dilempar.');
        } catch (MinutesAlreadyExist $e) {
            $this->assertSame($meeting->id, $e->meetingId);
        }

        $this->assertSame(2, $meeting->minutes()->count());
        $this->assertSame(3, Speaker::query()->count());
        $this->assertSame(28, TranscriptSegment::query()->count());
        $this->assertSame(2, Topic::query()->count());
    }

    /**
     * @return array{Meeting, array<string, mixed>}
     */
    private function meetingWithResult(): array
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create();
        $result = ContractSchema::fixture('ai_result.example.json');
        $result['meeting_id'] = $meeting->id;

        return [$meeting, $result];
    }

    /**
     * @param  list<array{segment_id: int, quote: string}>  $evidence
     * @return list<array{segment_seq: int, quote: string}>
     */
    private function evidence(array $evidence): array
    {
        return array_map(fn (array $quote): array => ['segment_seq' => $quote['segment_id'], 'quote' => $quote['quote']], $evidence);
    }

    /**
     * assertSame yang mengabaikan urutan kunci objek: kolom JSON MySQL menyusun
     * ulang kunci (SQLite tidak). Tipe nilai dan urutan elemen daftar tetap
     * dibandingkan ketat.
     */
    private function assertSameJson(mixed $expected, mixed $actual): void
    {
        $this->assertSame($this->sortKeys($expected), $this->sortKeys($actual));
    }

    private function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => $this->sortKeys($item), $value);
    }

    private function assertNothingImported(Meeting $meeting): void
    {
        $this->assertSame(0, Speaker::query()->count());
        $this->assertSame(0, TranscriptSegment::query()->count());
        $this->assertSame(0, Topic::query()->count());
        $this->assertSame(0, $meeting->minutes()->count());
        $this->assertSame(MeetingStatus::Processing, $meeting->fresh()->status);
        $this->assertSame(0, Activity::query()->count());
    }
}
