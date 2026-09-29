<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Enums\MinuteStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Versi notula (KF-12, A6.4). Notula aktif draf yang belum disimpan adalah
 * versi kerja: penyuntingan dan simpan otomatis (KNF-17) mengubahnya langsung.
 * "Simpan versi" membekukan versi kerja (`saved_at`) lalu menyalin seluruh
 * paragraf dan butirnya, termasuk konfirmasi dan `lineage_id`, ke versi
 * berikutnya yang menjadi versi kerja baru. Versi yang sudah disimpan tidak
 * berubah lagi, termasuk versi 1 berisi draf asli dari AI.
 */
final class MinuteVersions
{
    /** Butir disisipkan per potongan saat menyalin versi. */
    private const ITEM_CHUNK = 500;

    /**
     * Membekukan versi kerja dan membuka versi kerja berikutnya. Mengembalikan
     * null tanpa mengubah apa pun bila versi kerja belum berubah sejak disalin.
     *
     * @throws MinuteNotEditable
     */
    public function save(Meeting $meeting, User $by, ?string $note = null): ?Minute
    {
        $next = DB::transaction(function () use ($meeting, $by, $note): ?Minute {
            // Dua tab bisa menekan Simpan versi bersamaan.
            $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());
            $working = $locked->currentMinute()->firstOrFail();

            if (! $working->isEditable()) {
                throw new MinuteNotEditable($working->id);
            }
            if ($working->edited_at === null) {
                return null;
            }

            $working->update([
                'saved_at' => now(),
                'created_by' => $by->id,
                'revision_note' => $note,
            ]);
            $next = $this->openWorkingCopy($working, $by);

            activity()
                ->performedOn($locked)
                ->event('minute_version_saved')
                ->withProperties([
                    'minute_id' => $working->id,
                    'version' => $working->version,
                    'revision_note' => $note,
                    'working_minute_id' => $next->id,
                ])
                ->log('Versi notula disimpan');

            return $next;
        });

        $meeting->refresh();

        return $next;
    }

    /**
     * Menyalin isi `$from` ke versi berikutnya dan menjadikannya notula aktif.
     * Dipanggil di dalam transaksi pemanggil; `$from` sudah dibekukan.
     */
    public function openWorkingCopy(Minute $from, ?User $by = null): Minute
    {
        $next = Minute::query()->create([
            'meeting_id' => $from->meeting_id,
            'version' => $from->version + 1,
            'status' => MinuteStatus::Draft,
            'created_by' => $by?->id,
        ]);

        $now = now();
        $rows = DB::table('minute_items')
            ->where('minute_id', $from->id)
            ->orderBy('id')
            ->get()
            ->map(function (object $row) use ($next, $now): array {
                $copy = (array) $row;
                unset($copy['id']);

                return ['minute_id' => $next->id, 'created_at' => $now, 'updated_at' => $now] + $copy;
            })
            ->all();

        foreach (array_chunk($rows, self::ITEM_CHUNK) as $chunk) {
            DB::table('minute_items')->insert($chunk);
        }

        Meeting::query()->whereKey($from->meeting_id)->update(['current_minute_id' => $next->id]);

        return $next;
    }
}
