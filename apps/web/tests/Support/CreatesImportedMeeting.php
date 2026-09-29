<?php

namespace Tests\Support;

use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MinuteItem;

/**
 * Rapat berisi hasil impor fixture kontrak `ai_result.example.json`: 8 paragraf
 * dan 11 butir Rincian; paragraf 7 (`new_fact_in_text`) dan butir I4
 * (`evidence_not_found`) bertanda.
 */
trait CreatesImportedMeeting
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function importedMeeting(array $attributes = []): Meeting
    {
        $meeting = Meeting::factory()->status(MeetingStatus::Processing)->create($attributes);
        $result = ContractSchema::fixture('ai_result.example.json');
        $result['meeting_id'] = $meeting->id;

        (new AiResultImporter)->import($meeting, $result);

        return $meeting->refresh();
    }

    /**
     * Paragraf (`origin_key` nomor) atau butir (`origin_key` I-n) dari notula aktif.
     */
    protected function part(Meeting $meeting, string $originKey): MinuteItem
    {
        return $meeting->currentMinute()->sole()->items()->where('origin_key', $originKey)->sole();
    }
}
