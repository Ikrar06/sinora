<?php

namespace Tests\Feature\Database;

use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use App\Enums\SignerRole;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\MinuteItem;
use App\Models\PublishedDocument;
use App\Models\Recording;
use App\Models\Signature;
use App\Models\Speaker;
use App\Models\Topic;
use App\Models\TranscriptSegment;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Skema rapat dan notula (ROLE_A_WEB.md A4, B6.7): relasi, cast, constraint
 * unik, dan perilaku penghapusan.
 */
class MeetingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_meeting_uses_ulid_and_casts_its_fields(): void
    {
        $meeting = Meeting::factory()->create([
            'date' => '2026-09-21',
            'participants' => ['Kepala Bidang', 'Sekretaris'],
            'status' => MeetingStatus::DraftReady,
        ])->fresh();

        $this->assertTrue(Str::isUlid($meeting->id));
        $this->assertSame('2026-09-21', $meeting->date->toDateString());
        $this->assertSame(['Kepala Bidang', 'Sekretaris'], $meeting->participants);
        $this->assertSame(MeetingStatus::DraftReady, $meeting->status);
        $this->assertFalse($meeting->require_chair_signature);
    }

    public function test_meeting_relations_follow_a4(): void
    {
        $secretary = User::factory()->create();
        $chair = User::factory()->create();
        $meeting = Meeting::factory()->create([
            'secretary_user_id' => $secretary->id,
            'chair_user_id' => $chair->id,
            'created_by' => $secretary->id,
        ]);

        Recording::factory()->for($meeting)->create();
        AiJob::factory()->for($meeting)->create();
        Speaker::factory()->for($meeting)->create(['label' => 'SPK_1']);
        TranscriptSegment::factory()->for($meeting)->create(['seq' => 2]);
        TranscriptSegment::factory()->for($meeting)->create(['seq' => 1]);
        Topic::factory()->for($meeting)->create(['key' => 'T2', 'position' => 2]);
        Topic::factory()->for($meeting)->create(['key' => 'T1', 'position' => 1]);
        $v2 = Minute::factory()->for($meeting)->create(['version' => 2]);
        Minute::factory()->for($meeting)->create(['version' => 1]);
        $meeting->update(['current_minute_id' => $v2->id]);

        $meeting = $meeting->fresh();

        $this->assertTrue($meeting->secretary->is($secretary));
        $this->assertTrue($meeting->chair->is($chair));
        $this->assertTrue($meeting->creator->is($secretary));
        $this->assertTrue($meeting->currentMinute->is($v2));
        $this->assertCount(1, $meeting->recordings);
        $this->assertCount(1, $meeting->aiJobs);
        $this->assertCount(1, $meeting->speakers);
        $this->assertSame([1, 2], $meeting->transcriptSegments->pluck('seq')->all());
        $this->assertSame(['T1', 'T2'], $meeting->topics->pluck('key')->all());
        $this->assertSame([1, 2], $meeting->minutes->pluck('version')->all());
    }

    public function test_ai_job_keeps_recordings_in_upload_order(): void
    {
        $meeting = Meeting::factory()->create();
        [$first, $second] = Recording::factory()->for($meeting)->count(2)->create();
        $job = AiJob::factory()->for($meeting)->create(['status' => AiJobStatus::Pending]);

        $job->recordings()->attach([$second->id => ['position' => 2], $first->id => ['position' => 1]]);

        $this->assertSame([$first->id, $second->id], $job->fresh()->recordings->pluck('id')->all());
        $this->assertSame(AiJobStatus::Pending, $job->fresh()->status);
        $this->assertTrue($first->aiJobs->first()->is($job));
    }

    public function test_minute_items_cast_json_fields_and_expose_the_narrative(): void
    {
        $minute = Minute::factory()->create();
        $topic = Topic::factory()->for($minute->meeting)->create();
        $item = MinuteItem::factory()->for($minute)->flagged()->create([
            'section' => MinuteSection::Keputusan,
            'topic_id' => $topic->id,
            'position' => 2,
            'speaker_labels' => ['SPK_1', 'SPK_2'],
            'evidence' => [['segment_seq' => 13, 'quote' => 'berkas yang masuk']],
            'item_keys' => null,
            'due_date' => '2026-10-02',
            'origin_key' => 'I5',
        ]);
        MinuteItem::factory()->for($minute)->create(['section' => MinuteSection::JalannyaRapat, 'position' => 1, 'origin_key' => '1']);

        $item = $item->fresh();

        $this->assertSame(MinuteSection::Keputusan, $item->section);
        $this->assertSame(['SPK_1', 'SPK_2'], $item->speaker_labels);
        // assertEquals: kolom JSON MySQL tidak menjaga urutan kunci objek.
        $this->assertEquals([['segment_seq' => 13, 'quote' => 'berkas yang masuk']], $item->evidence);
        $this->assertSame('2026-10-02', $item->due_date?->toDateString());
        $this->assertTrue($item->isUnresolvedFlag());
        $this->assertTrue($item->topic->is($topic));
        $this->assertSame(['1'], $minute->narrative->pluck('origin_key')->all());
        $this->assertSame(['1', 'I5'], $minute->items->pluck('origin_key')->all());
        $this->assertSame(MinuteStatus::Draft, $minute->status);
    }

    public function test_signature_and_published_document_belong_to_a_minute(): void
    {
        $document = PublishedDocument::factory()->create();
        $minute = $document->minute;
        $signature = Signature::factory()->for($minute)->create(['role' => SignerRole::Pimpinan]);

        $this->assertTrue($minute->isFinal());
        $this->assertTrue($minute->publishedDocument->is($document));
        $this->assertTrue($document->meeting->is($minute->meeting));
        $this->assertSame(SignerRole::Pimpinan, $signature->fresh()->role);
    }

    /**
     * @return array<string, array{Closure(): void}>
     */
    public static function duplicates(): array
    {
        return [
            'versi notula per rapat' => [function (): void {
                $minute = Minute::factory()->create();
                Minute::factory()->create(['meeting_id' => $minute->meeting_id, 'version' => $minute->version]);
            }],
            'lineage_id per versi notula' => [function (): void {
                $item = MinuteItem::factory()->create();
                MinuteItem::factory()->create(['minute_id' => $item->minute_id, 'lineage_id' => $item->lineage_id]);
            }],
            'ai_upload_id' => [function (): void {
                $recording = Recording::factory()->create();
                Recording::factory()->create(['ai_upload_id' => $recording->ai_upload_id]);
            }],
            'label pembicara per rapat' => [function (): void {
                $speaker = Speaker::factory()->create();
                Speaker::factory()->create(['meeting_id' => $speaker->meeting_id, 'label' => $speaker->label]);
            }],
            'seq segmen per rapat' => [function (): void {
                $segment = TranscriptSegment::factory()->create();
                TranscriptSegment::factory()->create(['meeting_id' => $segment->meeting_id, 'seq' => $segment->seq]);
            }],
            'peran penanda tangan per notula' => [function (): void {
                $signature = Signature::factory()->create();
                Signature::factory()->create(['minute_id' => $signature->minute_id, 'role' => $signature->role]);
            }],
            'nomor dokumen' => [function (): void {
                $document = PublishedDocument::factory()->create();
                PublishedDocument::factory()->create(['document_no' => $document->document_no]);
            }],
            'kode verifikasi' => [function (): void {
                $document = PublishedDocument::factory()->create();
                PublishedDocument::factory()->create(['verification_code' => $document->verification_code]);
            }],
        ];
    }

    /**
     * @param  Closure(): void  $insertDuplicate
     */
    #[DataProvider('duplicates')]
    public function test_unique_constraints_reject_duplicates(Closure $insertDuplicate): void
    {
        $this->expectException(QueryException::class);

        $insertDuplicate();
    }

    public function test_deleting_an_unpublished_meeting_removes_its_children(): void
    {
        $meeting = Meeting::factory()->create();
        $recording = Recording::factory()->for($meeting)->create();
        $job = AiJob::factory()->for($meeting)->create();
        $job->recordings()->attach($recording->id, ['position' => 1]);
        $speaker = Speaker::factory()->for($meeting)->create();
        TranscriptSegment::factory()->for($meeting)->create(['speaker_id' => $speaker->id]);
        $minute = Minute::factory()->for($meeting)->create();
        MinuteItem::factory()->for($minute)->create();
        Signature::factory()->for($minute)->create();
        $meeting->update(['current_minute_id' => $minute->id]);

        $meeting->delete();

        foreach (['recordings', 'ai_jobs', 'ai_job_recordings', 'speakers', 'transcript_segments', 'minutes', 'minute_items', 'signatures'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_published_meetings_cannot_be_deleted(): void
    {
        $document = PublishedDocument::factory()->create();

        $this->expectException(QueryException::class);

        $document->meeting->delete();
    }

    public function test_users_referenced_by_meetings_cannot_be_deleted(): void
    {
        $meeting = Meeting::factory()->create();

        $this->expectException(QueryException::class);

        $meeting->secretary->delete();
    }

    public function test_deleting_a_minute_clears_the_current_minute_pointer(): void
    {
        $minute = Minute::factory()->create();
        $minute->meeting->update(['current_minute_id' => $minute->id]);

        $minute->delete();

        $this->assertNull($minute->meeting->fresh()->current_minute_id);
    }
}
