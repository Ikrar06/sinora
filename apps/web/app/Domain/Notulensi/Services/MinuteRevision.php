<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\CannotReviseMinute;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\PublishedDocument;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Versi revisi setelah notula final (SRS siklus hidup notula, KNF-06):
 * notula final dan PDF-nya tidak diubah; isinya disalin ke versi kerja baru
 * yang kembali melewati penyuntingan, tanda tangan ulang oleh semua penanda
 * tangan, dan penerbitan dengan nomor dokumen baru. Dokumen lama tetap
 * tersimpan dan dapat diunduh. Alasan revisi disimpan di activity log
 * (`minute_revision_started`), seperti catatan permintaan revisi pimpinan.
 */
final class MinuteRevision
{
    public const REASON_MAX = 2000;

    public function __construct(
        private readonly MinuteVersions $versions,
    ) {}

    /**
     * @throws CannotReviseMinute
     */
    public function start(Meeting $meeting, User $by, string $reason): Minute
    {
        $reason = trim($reason);

        $next = DB::transaction(function () use ($meeting, $by, $reason): Minute {
            // Dua tab bisa menekan Buat versi revisi bersamaan.
            $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());
            $final = $locked->currentMinute()->first();
            $document = $final?->publishedDocument()->first();

            if ($locked->status !== MeetingStatus::Final || $final === null || ! $final->isFinal() || $document === null) {
                throw new CannotReviseMinute('Versi revisi hanya dapat dibuat dari notula final yang sudah terbit. Muat ulang halaman.');
            }

            $next = $this->versions->openWorkingCopy($final, $by);
            $locked->update(['status' => MeetingStatus::DraftReady]);

            activity()->performedOn($locked)->causedBy($by)->event('minute_revision_started')
                ->withProperties([
                    'minute_id' => $final->id,
                    'version' => $final->version,
                    'document_id' => $document->id,
                    'document_no' => $document->document_no,
                    'working_minute_id' => $next->id,
                    'note' => $reason,
                ])
                ->log('Versi revisi notula final dibuat');

            return $next;
        });

        $meeting->refresh();

        return $next;
    }

    /**
     * Revisi yang sedang berjalan: rapat belum final kembali dan pernah punya
     * dokumen terbit. Untuk penanda di halaman rapat, editor, dan dasbor.
     *
     * @return array{document_no: string, note: string, by: string, at: CarbonInterface}|null
     */
    public function active(Meeting $meeting): ?array
    {
        if ($meeting->status->isFinal() || ! $meeting->publishedDocuments()->exists()) {
            return null;
        }

        $activity = Activity::query()
            ->where('subject_type', $meeting->getMorphClass())
            ->where('subject_id', $meeting->getKey())
            ->where('event', 'minute_revision_started')
            ->latest('id')
            ->first();

        $latest = $meeting->publishedDocuments()->latest('id')->first();
        if ($activity === null || ! $latest instanceof PublishedDocument || $activity->getExtraProperty('document_id') !== $latest->id) {
            return null;
        }

        return [
            'document_no' => $latest->document_no,
            'note' => (string) $activity->getExtraProperty('note'),
            'by' => (string) ($activity->causer?->getAttribute('name') ?? '-'),
            'at' => $activity->created_at ?? now(),
        ];
    }
}
