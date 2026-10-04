<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\InvalidSpeakerChange;
use App\Models\Speaker;
use App\Models\TranscriptSegment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pemetaan pembicara (UC-06, KF-09, ROLE_A_WEB.md A6.6): memberi nama dan
 * jabatan pada label `SPK_n`, menggabungkan dua label, dan memindahkan satu
 * segmen ke pembicara lain. Teks transkrip dan narasi tidak diubah; nama
 * diterapkan saat tampil (`SpeakerNames`). Hak akses diperiksa pemanggil lewat
 * `MeetingPolicy::editMinute()`.
 */
final class SpeakerMapping
{
    public const MAX_NAME = 255;

    public function map(Speaker $speaker, string $name, ?string $title, ?User $user, User $by): void
    {
        $this->assertNotMerged($speaker);

        $speaker->update([
            'name' => $name,
            'title' => $title,
            'user_id' => $user?->id,
        ]);

        $this->log($speaker, 'speaker_mapped', 'Pembicara dipetakan', [
            'name' => $name,
            'title' => $title,
            'user_id' => $user?->id,
        ], $by);
    }

    public function clear(Speaker $speaker, User $by): void
    {
        $this->assertNotMerged($speaker);

        $speaker->update(['name' => null, 'title' => null, 'user_id' => null]);
        $this->log($speaker, 'speaker_cleared', 'Pemetaan pembicara dikosongkan', [], $by);
    }

    /**
     * Menggabungkan `$source` ke `$target`: semua segmen pindah ke `$target`,
     * dan `SPK_n` milik `$source` di narasi tampil dengan nama `$target`.
     */
    public function merge(Speaker $source, Speaker $target, User $by): void
    {
        if ($source->is($target)) {
            throw new InvalidSpeakerChange('Pilih pembicara lain sebagai tujuan penggabungan.');
        }
        if ($source->meeting_id !== $target->meeting_id) {
            throw new InvalidSpeakerChange('Pembicara tujuan bukan bagian dari rapat ini.');
        }
        $this->assertNotMerged($source);
        $this->assertNotMerged($target);

        DB::transaction(function () use ($source, $target): void {
            // Periksa ulang di bawah kunci: tab lain mungkin baru saja menggabungkan salah satunya.
            $locked = Speaker::query()->whereKey([$source->id, $target->id])->lockForUpdate()->get();
            if ($locked->contains(fn (Speaker $speaker): bool => $speaker->merged_into_id !== null)) {
                throw new InvalidSpeakerChange('Salah satu label baru saja digabungkan. Muat ulang halaman.');
            }

            TranscriptSegment::query()->where('speaker_id', $source->id)->update(['speaker_id' => $target->id]);
            // Label yang sebelumnya digabung ke `$source` ikut menunjuk tujuan baru.
            Speaker::query()->where('merged_into_id', $source->id)->update(['merged_into_id' => $target->id]);
            $source->update(['merged_into_id' => $target->id]);

            $this->recalculate($source);
            $this->recalculate($target);
        });

        $this->log($source, 'speakers_merged', 'Label pembicara digabungkan', [
            'target_id' => $target->id,
            'target_label' => $target->label,
        ], $by);
    }

    /**
     * Membatalkan penggabungan: segmen hasil diarisasi `$source` yang masih
     * berada di pembicara tujuan dikembalikan. Segmen yang sudah dipindahkan
     * lagi ke pembicara lain dibiarkan.
     */
    public function unmerge(Speaker $source, User $by): void
    {
        $target = $source->mergedInto;
        if ($target === null) {
            throw new InvalidSpeakerChange('Label ini tidak sedang digabungkan.');
        }

        DB::transaction(function () use ($source, $target): void {
            TranscriptSegment::query()
                ->where('original_speaker_id', $source->id)
                ->where('speaker_id', $target->id)
                ->update(['speaker_id' => $source->id]);
            $source->update(['merged_into_id' => null]);

            $this->recalculate($source);
            $this->recalculate($target);
        });

        $this->log($source, 'speakers_unmerged', 'Penggabungan label pembicara dibatalkan', [
            'target_id' => $target->id,
            'target_label' => $target->label,
        ], $by);
    }

    public function moveSegment(TranscriptSegment $segment, Speaker $target, User $by): void
    {
        if ($segment->meeting_id !== $target->meeting_id) {
            throw new InvalidSpeakerChange('Pembicara tujuan bukan bagian dari rapat ini.');
        }
        $this->assertNotMerged($target);

        $from = $segment->speaker;
        if ($from !== null && $from->is($target)) {
            return;
        }

        DB::transaction(function () use ($segment, $target, $from): void {
            $segment->update(['speaker_id' => $target->id]);

            if ($from !== null) {
                $this->recalculate($from);
            }
            $this->recalculate($target);
        });

        $this->log($target, 'segment_speaker_changed', 'Segmen dipindahkan ke pembicara lain', [
            'segment_seq' => $segment->seq,
            'from_label' => $from?->label,
        ], $by);
    }

    /**
     * Total waktu bicara dihitung ulang dari segmen setelah segmen berpindah.
     */
    private function recalculate(Speaker $speaker): void
    {
        $total = (int) TranscriptSegment::query()
            ->where('speaker_id', $speaker->id)
            ->sum(DB::raw('end_ms - start_ms'));

        $speaker->update(['talk_time_ms' => $total]);
    }

    private function assertNotMerged(Speaker $speaker): void
    {
        if ($speaker->merged_into_id !== null) {
            throw new InvalidSpeakerChange("Label {$speaker->label} sudah digabungkan. Batalkan penggabungan dulu.");
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Speaker $speaker, string $event, string $description, array $properties, User $by): void
    {
        activity()
            ->performedOn($speaker->meeting)
            ->causedBy($by)
            ->event($event)
            ->withProperties(['speaker_id' => $speaker->id, 'label' => $speaker->label] + $properties)
            ->log($description);
    }
}
