<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\MinuteItemChanged;
use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Enums\MinuteSection;
use App\Models\Minute;
use App\Models\MinuteItem;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penyuntingan versi kerja notula (UC-07 langkah 3 dan 4, KF-12, A6.4):
 * ubah teks, lengkapi penanggung jawab dan tenggat tindak lanjut, tambah,
 * hapus, dan urutkan paragraf atau butir. Posisi di setiap bagian selalu
 * 1..n. Setiap perubahan tercatat di log audit dan menandai versi kerja
 * berubah (`edited_at`, KNF-17). Hak akses diperiksa pemanggil lewat
 * `MeetingPolicy::editMinute()`; kelas ini menjaga bahwa hanya versi kerja
 * yang berubah, dengan baris notula dikunci agar tidak bersilangan dengan
 * "Simpan versi".
 *
 * Penyuntingan tidak mengubah tanda (`flagged`) atau konfirmasinya: bagian
 * bertanda tetap harus dikonfirmasi atau dihapus (UC-07 alur pengecualian).
 * Bagian yang ditambah notulis tidak bertanda dan tidak punya bukti.
 */
final class MinuteEditing
{
    public const MAX_TEXT = 5000;

    /**
     * Mengganti teks bila teks tersimpan masih `$expected`, yaitu teks saat
     * penyuntingan dimulai atau terakhir disimpan otomatis.
     *
     * @return bool false bila teks tidak berubah
     *
     * @throws MinuteNotEditable
     * @throws MinuteItemChanged
     */
    public function updateText(MinuteItem $item, string $text, string $expected): bool
    {
        return DB::transaction(function () use ($item, $text, $expected): bool {
            $minute = $this->lockWorkingCopy($item->minute_id);
            $current = $minute->items()->findOrFail($item->id);

            if ($current->text !== $expected) {
                throw new MinuteItemChanged($current->id);
            }
            if ($current->text === $text) {
                return false;
            }

            $current->update(['text' => $text]);
            $minute->markEdited();
            $this->log($minute, $current, 'minute_item_updated', 'Bagian notula disunting', [
                'old_text' => $expected,
                'new_text' => $text,
            ]);

            return true;
        });
    }

    /**
     * Penanggung jawab dan tenggat butir tindak lanjut (UC-07 langkah 4).
     *
     * @return bool false bila tidak ada yang berubah
     *
     * @throws MinuteNotEditable
     */
    public function updateFollowUp(MinuteItem $item, ?string $assignee, ?Carbon $dueDate): bool
    {
        if ($item->section !== MinuteSection::TindakLanjut) {
            throw new InvalidArgumentException('Penanggung jawab dan tenggat hanya untuk butir tindak lanjut.');
        }

        return DB::transaction(function () use ($item, $assignee, $dueDate): bool {
            $minute = $this->lockWorkingCopy($item->minute_id);
            $current = $minute->items()->findOrFail($item->id);

            $old = ['assignee' => $current->assignee, 'due_date' => $current->due_date?->toDateString()];
            $new = ['assignee' => $assignee, 'due_date' => $dueDate?->toDateString()];

            if ($old === $new) {
                return false;
            }

            $current->update($new);
            $minute->markEdited();
            $this->log($minute, $current, 'minute_item_follow_up_updated', 'Penanggung jawab atau tenggat tindak lanjut diubah', [
                'old' => $old,
                'new' => $new,
            ]);

            return true;
        });
    }

    /**
     * Menambah bagian setelah posisi `$after` (0 = paling atas, null = paling
     * bawah) di bagian `$section`.
     *
     * @throws MinuteNotEditable
     */
    public function add(Minute $minute, MinuteSection $section, string $text, ?int $after = null): MinuteItem
    {
        return DB::transaction(function () use ($minute, $section, $text, $after): MinuteItem {
            $minute = $this->lockWorkingCopy($minute->id);
            $count = $this->section($minute, $section)->count();
            $position = max(0, min($after ?? $count, $count)) + 1;

            $this->section($minute, $section)->where('position', '>=', $position)->increment('position');
            $item = $minute->items()->create([
                'section' => $section,
                'position' => $position,
                'text' => $text,
                'flagged' => false,
            ]);

            $minute->markEdited();
            $this->log($minute, $item, 'minute_item_added', 'Bagian notula ditambahkan', ['text' => $text]);

            return $item;
        });
    }

    /**
     * Menghapus bagian dari versi kerja. Bagian bertanda yang dihapus tidak
     * lagi mengunci Salin Teks (UC-07 alur pengecualian); isinya tetap ada di
     * versi tersimpan dan log audit.
     *
     * @throws MinuteNotEditable
     */
    public function delete(MinuteItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $minute = $this->lockWorkingCopy($item->minute_id);
            $current = $minute->items()->findOrFail($item->id);

            $current->delete();
            $this->renumber($minute, $current->section, $this->sectionIds($minute, $current->section));

            $minute->markEdited();
            $this->log($minute, $current, 'minute_item_deleted', 'Bagian notula dihapus', [
                'text' => $current->text,
                'flagged' => $current->flagged,
                'flag_reason' => $current->flag_reason,
                'was_confirmed' => $current->confirmed_at !== null,
            ]);
        });
    }

    /**
     * Memindahkan bagian ke urutan `$index` (mulai 0) di bagiannya.
     *
     * @return bool false bila urutan tidak berubah
     *
     * @throws MinuteNotEditable
     */
    public function move(MinuteItem $item, int $index): bool
    {
        return DB::transaction(function () use ($item, $index): bool {
            $minute = $this->lockWorkingCopy($item->minute_id);
            $current = $minute->items()->findOrFail($item->id);
            $ids = $this->sectionIds($minute, $current->section);
            $from = array_search($current->id, $ids, true);
            $to = max(0, min($index, count($ids) - 1));

            if ($from === false || $from === $to) {
                return false;
            }

            array_splice($ids, $from, 1);
            array_splice($ids, $to, 0, [$current->id]);
            $this->renumber($minute, $current->section, $ids);

            $minute->markEdited();
            $this->log($minute, $current, 'minute_item_moved', 'Urutan bagian notula diubah', [
                'from_position' => $from + 1,
                'to_position' => $to + 1,
            ]);

            return true;
        });
    }

    /**
     * Dipanggil di dalam transaksi.
     *
     * @throws MinuteNotEditable
     */
    private function lockWorkingCopy(int $minuteId): Minute
    {
        $minute = Minute::query()->lockForUpdate()->findOrFail($minuteId);

        if (! $minute->isWorkingCopy()) {
            throw new MinuteNotEditable($minute->id);
        }

        return $minute;
    }

    /**
     * Kueri butir satu bagian tanpa urutan bawaan relasi (UPDATE di SQLite
     * tidak menerima ORDER BY).
     *
     * @return HasMany<MinuteItem, Minute>
     */
    private function section(Minute $minute, MinuteSection $section): HasMany
    {
        return $minute->items()->reorder()->where('section', $section);
    }

    /**
     * @return list<int>
     */
    private function sectionIds(Minute $minute, MinuteSection $section): array
    {
        return array_values(array_map(
            intval(...),
            $this->section($minute, $section)->orderBy('position')->orderBy('id')->pluck('id')->all(),
        ));
    }

    /**
     * Menulis ulang posisi 1..n sesuai urutan `$ids`.
     *
     * @param  list<int>  $ids
     */
    private function renumber(Minute $minute, MinuteSection $section, array $ids): void
    {
        $positions = $this->section($minute, $section)->pluck('position', 'id');

        foreach ($ids as $index => $id) {
            if ((int) $positions[$id] !== $index + 1) {
                MinuteItem::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Minute $minute, MinuteItem $item, string $event, string $description, array $properties): void
    {
        activity()
            ->performedOn($minute->meeting)
            ->event($event)
            ->withProperties([
                'minute_id' => $minute->id,
                'version' => $minute->version,
                'item_id' => $item->id,
                'lineage_id' => $item->lineage_id,
                'section' => $item->section->value,
                'origin_key' => $item->origin_key,
                ...$properties,
            ])
            ->log($description);
    }
}
