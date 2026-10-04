<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\InvalidAiResult;
use App\Domain\Notulensi\Exceptions\MinutesAlreadyExist;
use App\Domain\Notulensi\Schema\ContractSchemas;
use App\Enums\MeetingStatus;
use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use App\Enums\TopicSource;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\TranscriptSegment;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Menyimpan AiResult 2.0 (`contracts/schemas/ai_result.schema.json`) sebagai
 * pembicara, transkrip, topik, dan notula draf (ROLE_A_WEB.md A6.3 langkah 2).
 * Versi 1 menyimpan draf asli dari AI dan langsung dibekukan; salinannya,
 * versi 2, menjadi versi kerja yang disunting notulis (`MinuteVersions`).
 *
 * - `narrative[]` → `minute_items` bagian `jalannya_rapat`: `position` dan
 *   `origin_key` = `no`, `item_keys` = `item_ids`. Kontrak tidak memberi topik
 *   dan pembicara per paragraf, jadi `topic_id` dan `speaker_labels` kosong.
 * - `items[]` → `minute_items` bagian masing-masing (Rincian): `position` per
 *   bagian menurut urutan `items[]`, `origin_key` = id butir (`I1`).
 * - Bukti menjadi `[{segment_seq, quote}]` dengan `segment_seq` = `segments[].id`.
 *   Kutipan, `assignee`, `due_date`, dan tanda (`flagged`, `flag_reason`)
 *   disalin apa adanya; nilai null tetap null.
 * - Nama pembicara tidak diisi dari `suggested_name`; pemetaan nama dilakukan
 *   notulis (KF-09).
 *
 * Jalur produksi memakai `importJson()`, yang memvalidasi JSON mentah terhadap
 * skema lebih dulu. Masukan `import()` dianggap sudah lolos skema (tes dan
 * pemanggil internal). Kelas ini juga memeriksa yang tidak bisa diungkapkan
 * skema: hasil milik rapat dan job ini, id segmen dan nomor
 * paragraf berurutan mulai 1, tanpa id ganda, dan setiap rujukan menunjuk data
 * yang ada. Pelanggaran menolak seluruh hasil tanpa menyimpan apa pun.
 */
final class AiResultImporter
{
    /** Segmen disisipkan per potongan; rapat 4 jam bisa berisi ribuan segmen. */
    private const SEGMENT_CHUNK = 500;

    public const AI_DRAFT_NOTE = 'Draf dari AI';

    public function __construct(
        private readonly MinuteVersions $versions = new MinuteVersions,
        private readonly ContractSchemas $schemas = new ContractSchemas,
    ) {}

    /**
     * Memvalidasi JSON mentah terhadap `ai_result.schema.json`, lalu mengimpornya.
     * Validasi memakai objek (bukan array) agar `{}` seperti `timings_ms` tidak
     * berubah menjadi `[]`. BOM UTF-8 di awal string dibuang.
     *
     * @throws InvalidAiResult
     * @throws MinutesAlreadyExist
     */
    public function importJson(Meeting $meeting, string $json, ?AiJob $job = null): Minute
    {
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }

        try {
            $data = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidAiResult(['JSON tidak valid: '.$e->getMessage()]);
        }

        $errors = $this->schemas->errors('ai_result.schema.json', $data);
        if ($errors !== []) {
            throw new InvalidAiResult(array_map(fn (string $e): string => "skema: {$e}", $errors));
        }

        /** @var array<string, mixed> $result */
        $result = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $this->import($meeting, $result, $job);
    }

    /**
     * Untuk data yang sudah lolos skema; jalur produksi memakai `importJson()`.
     *
     * @param  array<string, mixed>  $result  AiResult 2.0 dari `json_decode(..., true)`
     *
     * @throws InvalidAiResult
     * @throws MinutesAlreadyExist
     */
    public function import(Meeting $meeting, array $result, ?AiJob $job = null): Minute
    {
        $this->assertConsistent($meeting, $result, $job);

        $minute = DB::transaction(function () use ($meeting, $result, $job): Minute {
            // Callback dan polling bisa mengimpor hasil yang sama bersamaan.
            $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());

            if ($locked->minutes()->exists()) {
                throw new MinutesAlreadyExist($locked->id);
            }

            $speakerIds = $this->importSpeakers($locked, $result['speakers']);
            $this->importSegments($locked, $result['segments'], $speakerIds);
            $topicIds = $this->importTopics($locked, $result['topics']);

            $draft = $locked->minutes()->create([
                'version' => 1,
                'status' => MinuteStatus::Draft,
                'created_by' => null,
                'revision_note' => self::AI_DRAFT_NOTE,
                'saved_at' => now(),
            ]);
            $this->importNarrative($draft, $result['narrative']);
            $this->importItems($draft, $result['items'], $topicIds);

            $minute = $this->versions->openWorkingCopy($draft);
            $locked->update(['status' => MeetingStatus::DraftReady]);
            $job?->update(['result_imported_at' => now()]);

            activity()
                ->performedOn($locked)
                ->event('ai_result_imported')
                ->withProperties([
                    'job_id' => $result['job_id'],
                    'counts' => [
                        'speakers' => count($result['speakers']),
                        'segments' => count($result['segments']),
                        'topics' => count($result['topics']),
                        'paragraphs' => count($result['narrative']),
                        'items' => count($result['items']),
                        'flagged' => $draft->items()->where('flagged', true)->count(),
                    ],
                    'models' => $result['models'],
                    'timings_ms' => $result['timings_ms'],
                    'warnings' => $result['warnings'],
                ])
                ->log('Hasil AI diimpor');

            return $minute;
        });

        $meeting->refresh();

        return $minute;
    }

    /**
     * @param  array<mixed>  $speakers
     * @return array<string, int> label → id pembicara
     */
    private function importSpeakers(Meeting $meeting, array $speakers): array
    {
        $ids = [];

        foreach ($speakers as $speaker) {
            $ids[$speaker['label']] = $meeting->speakers()->create([
                'label' => $speaker['label'],
                'talk_time_ms' => $speaker['talk_time_ms'],
                'sample_start_ms' => $speaker['sample']['start_ms'],
                'sample_end_ms' => $speaker['sample']['end_ms'],
                'suggested_name' => $speaker['suggested_name'] ?? null,
            ])->id;
        }

        return $ids;
    }

    /**
     * @param  array<mixed>  $segments
     * @param  array<string, int>  $speakerIds
     */
    private function importSegments(Meeting $meeting, array $segments, array $speakerIds): void
    {
        $now = now();
        $rows = [];

        foreach ($segments as $segment) {
            $speakerId = $segment['speaker'] === null ? null : $speakerIds[$segment['speaker']];
            $rows[] = [
                'meeting_id' => $meeting->id,
                'seq' => $segment['id'],
                'start_ms' => $segment['start_ms'],
                'end_ms' => $segment['end_ms'],
                'speaker_id' => $speakerId,
                'original_speaker_id' => $speakerId,
                'text_raw' => $segment['text_raw'],
                'text_clean' => $segment['text_clean'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::SEGMENT_CHUNK) as $chunk) {
            TranscriptSegment::query()->insert($chunk);
        }
    }

    /**
     * @param  array<mixed>  $topics
     * @return array<string, int> kunci topik (T1) → id topik
     */
    private function importTopics(Meeting $meeting, array $topics): array
    {
        $ids = [];

        foreach (array_values($topics) as $index => $topic) {
            $ids[$topic['id']] = $meeting->topics()->create([
                'key' => $topic['id'],
                'title' => $topic['title'],
                'start_ms' => $topic['start_ms'],
                'end_ms' => $topic['end_ms'],
                'source' => TopicSource::from($topic['source']),
                'position' => $index + 1,
            ])->id;
        }

        return $ids;
    }

    /**
     * @param  array<mixed>  $narrative
     */
    private function importNarrative(Minute $minute, array $narrative): void
    {
        foreach ($narrative as $paragraph) {
            $minute->items()->create([
                'section' => MinuteSection::JalannyaRapat,
                'position' => $paragraph['no'],
                'text' => $paragraph['text'],
                'evidence' => $this->evidence($paragraph['evidence']),
                'item_keys' => $paragraph['item_ids'],
                'flagged' => $paragraph['flagged'],
                'flag_reason' => $paragraph['flag_reason'],
                'origin_key' => (string) $paragraph['no'],
            ]);
        }
    }

    /**
     * @param  array<mixed>  $items
     * @param  array<string, int>  $topicIds
     */
    private function importItems(Minute $minute, array $items, array $topicIds): void
    {
        $positions = [];

        foreach ($items as $item) {
            $section = MinuteSection::from($item['section']);
            $positions[$section->value] = ($positions[$section->value] ?? 0) + 1;

            $minute->items()->create([
                'section' => $section,
                'topic_id' => $item['topic_id'] === null ? null : $topicIds[$item['topic_id']],
                'position' => $positions[$section->value],
                'text' => $item['text'],
                'speaker_labels' => $item['speakers'],
                'evidence' => $this->evidence($item['evidence']),
                'assignee' => $item['assignee'],
                'due_date' => $item['due_date'],
                'flagged' => $item['flagged'],
                'flag_reason' => $item['flag_reason'],
                'origin_key' => $item['id'],
            ]);
        }
    }

    /**
     * @param  array<mixed>  $evidence
     * @return list<array{segment_seq: mixed, quote: mixed}>
     */
    private function evidence(array $evidence): array
    {
        return array_map(
            fn (array $quote): array => ['segment_seq' => $quote['segment_id'], 'quote' => $quote['quote']],
            array_values($evidence),
        );
    }

    /**
     * @param  array<string, mixed>  $result
     *
     * @throws InvalidAiResult
     */
    private function assertConsistent(Meeting $meeting, array $result, ?AiJob $job): void
    {
        $problems = [];

        if (($result['schema_version'] ?? null) !== '2.0') {
            $problems[] = 'schema_version bukan 2.0';
        }
        if (($result['meeting_id'] ?? null) !== $meeting->id) {
            $problems[] = 'meeting_id bukan milik rapat ini';
        }
        if ($job !== null && $job->meeting_id !== $meeting->id) {
            $problems[] = 'job bukan milik rapat ini';
        }
        if ($job !== null && $job->external_job_id !== null && $job->external_job_id !== ($result['job_id'] ?? null)) {
            $problems[] = 'job_id bukan milik job ini';
        }

        $labels = array_column($result['speakers'], 'label');
        $problems = [...$problems, ...$this->duplicates($labels, 'label pembicara')];
        $speakers = array_flip($labels);

        $segments = [];
        foreach (array_values($result['segments']) as $index => $segment) {
            if ($segment['id'] !== $index + 1) {
                $problems[] = "segments[{$index}].id {$segment['id']} seharusnya ".($index + 1);
            }
            if ($segment['speaker'] !== null && ! isset($speakers[$segment['speaker']])) {
                $problems[] = "segmen {$segment['id']}: pembicara {$segment['speaker']} tidak ada di speakers";
            }
            $segments[$segment['id']] = true;
        }

        $topicKeys = array_column($result['topics'], 'id');
        $itemIds = array_column($result['items'], 'id');
        $problems = [
            ...$problems,
            ...$this->duplicates($topicKeys, 'id topik'),
            ...$this->duplicates($itemIds, 'id butir'),
        ];
        $topics = array_flip($topicKeys);
        $items = array_flip($itemIds);

        foreach ($result['items'] as $item) {
            if ($item['topic_id'] !== null && ! isset($topics[$item['topic_id']])) {
                $problems[] = "butir {$item['id']}: topik {$item['topic_id']} tidak ada";
            }
            $problems = [...$problems, ...$this->missingSegments("butir {$item['id']}", $item['evidence'], $segments)];
        }

        foreach (array_values($result['narrative']) as $index => $paragraph) {
            $owner = "paragraf {$paragraph['no']}";
            if ($paragraph['no'] !== $index + 1) {
                $problems[] = "narrative[{$index}].no {$paragraph['no']} seharusnya ".($index + 1);
            }
            $problems = [...$problems, ...$this->missingSegments($owner, $paragraph['evidence'], $segments)];
            foreach ($paragraph['item_ids'] as $itemId) {
                if (! isset($items[$itemId])) {
                    $problems[] = "{$owner}: butir {$itemId} tidak ada";
                }
            }
        }

        if ($problems !== []) {
            throw new InvalidAiResult($problems);
        }
    }

    /**
     * @param  array<int|string>  $values
     * @return list<string>
     */
    private function duplicates(array $values, string $label): array
    {
        $repeated = array_keys(array_filter(array_count_values($values), fn (int $count): bool => $count > 1));

        return array_map(fn (int|string $value): string => "{$label} {$value} ganda", $repeated);
    }

    /**
     * @param  array<mixed>  $evidence
     * @param  array<int, true>  $segments
     * @return list<string>
     */
    private function missingSegments(string $owner, array $evidence, array $segments): array
    {
        $problems = [];

        foreach ($evidence as $quote) {
            if (! isset($segments[$quote['segment_id']])) {
                $problems[] = "{$owner}: bukti merujuk segmen {$quote['segment_id']} yang tidak ada";
            }
        }

        return $problems;
    }
}
