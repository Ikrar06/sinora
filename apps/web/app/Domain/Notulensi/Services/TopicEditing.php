<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Exceptions\TopicChangeRejected;
use App\Enums\TopicSource;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\MinuteItem;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Penyuntingan topik hasil deteksi (KF-23, UC-07): ubah nama, gabungkan, dan
 * pisahkan. Topik milik rapat, sedangkan butir milik versi; gabung dan pisah
 * hanya memindahkan butir versi kerja, jadi versi yang sudah disimpan tetap
 * menunjuk topik lamanya. Topik yang tidak lagi dipakai versi mana pun dihapus.
 * Nama topik berlaku untuk semua versi; topik hanya tampil sebagai label
 * Rincian di editor dan tidak tercetak di PDF.
 *
 * Hak akses diperiksa pemanggil lewat `MeetingPolicy::editMinute()`. Semua
 * perubahan menandai versi kerja berubah dan tercatat di log audit.
 */
final class TopicEditing
{
    public const MAX_TITLE = 255;

    /**
     * @return bool false bila nama tidak berubah
     *
     * @throws MinuteNotEditable
     */
    public function rename(Topic $topic, string $title, User $by): bool
    {
        $title = self::clean($title);

        return DB::transaction(function () use ($topic, $title, $by): bool {
            $minute = $this->lockWorkingCopy($topic->meeting);
            $current = $this->topicOf($minute, $topic->id);

            if ($current->title === $title) {
                return false;
            }

            $old = $current->title;
            $current->update(['title' => $title]);
            $minute->markEdited();
            $this->log($minute, $by, 'topic_renamed', 'Nama topik diubah', [
                'topic_id' => $current->id,
                'old_title' => $old,
                'new_title' => $title,
            ]);

            return true;
        });
    }

    /**
     * Memindahkan semua butir versi kerja dari `$from` ke `$into`. Rentang
     * waktu `$into` diperluas mencakup `$from`.
     *
     * @return int jumlah butir yang dipindahkan
     *
     * @throws MinuteNotEditable
     * @throws TopicChangeRejected
     */
    public function merge(Topic $from, Topic $into, User $by): int
    {
        if ($from->is($into)) {
            throw new TopicChangeRejected('Pilih topik lain sebagai tujuan penggabungan.');
        }

        return DB::transaction(function () use ($from, $into, $by): int {
            $minute = $this->lockWorkingCopy($from->meeting);
            $source = $this->topicOf($minute, $from->id);
            $target = $this->topicOf($minute, $into->id);

            $moved = $minute->items()->reorder()->where('topic_id', $source->id)->update(['topic_id' => $target->id]);

            $target->update([
                'start_ms' => self::min($target->start_ms, $source->start_ms),
                'end_ms' => self::max($target->end_ms, $source->end_ms),
            ]);
            $this->deleteIfUnused($source);
            $minute->markEdited();
            $this->log($minute, $by, 'topics_merged', 'Topik digabungkan', [
                'from_topic_id' => $source->id,
                'from_title' => $source->title,
                'into_topic_id' => $target->id,
                'into_title' => $target->title,
                'items_moved' => $moved,
            ]);

            return $moved;
        });
    }

    /**
     * Memindahkan butir versi kerja `$itemIds` dari `$topic` ke topik baru
     * bernama `$title`, yang diletakkan tepat setelah `$topic`.
     *
     * @param  list<int>  $itemIds
     *
     * @throws MinuteNotEditable
     * @throws TopicChangeRejected
     */
    public function split(Topic $topic, array $itemIds, string $title, User $by): Topic
    {
        $title = self::clean($title);

        return DB::transaction(function () use ($topic, $itemIds, $title, $by): Topic {
            $minute = $this->lockWorkingCopy($topic->meeting);
            $source = $this->topicOf($minute, $topic->id);

            $all = $minute->items()->reorder()->where('topic_id', $source->id)->pluck('id')->map(intval(...))->all();
            $chosen = array_values(array_intersect($all, array_map(intval(...), $itemIds)));

            if ($chosen === []) {
                throw new TopicChangeRejected('Pilih paling sedikit satu butir untuk dipindahkan ke topik baru.');
            }
            if (count($chosen) === count($all)) {
                throw new TopicChangeRejected('Sisakan paling sedikit satu butir di topik asal. Untuk memindahkan semuanya, ubah saja nama topiknya.');
            }

            $meeting = $minute->meeting;
            $meeting->topics()->where('position', '>', $source->position)->increment('position');
            $new = $meeting->topics()->create([
                'key' => $this->nextManualKey($meeting),
                'title' => $title,
                'start_ms' => null,
                'end_ms' => null,
                'source' => TopicSource::Manual,
                'position' => $source->position + 1,
            ]);

            MinuteItem::query()->whereIn('id', $chosen)->update(['topic_id' => $new->id]);
            $minute->markEdited();
            $this->log($minute, $by, 'topic_split', 'Topik dipisahkan', [
                'from_topic_id' => $source->id,
                'from_title' => $source->title,
                'new_topic_id' => $new->id,
                'new_title' => $title,
                'item_ids' => $chosen,
            ]);

            return $new;
        });
    }

    /**
     * @throws MinuteNotEditable
     */
    private function lockWorkingCopy(Meeting $meeting): Minute
    {
        $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());
        $minute = $locked->currentMinute()->lockForUpdate()->first();

        if ($minute === null || ! $minute->isEditable()) {
            throw new MinuteNotEditable($minute->id ?? 0);
        }
        $minute->setRelation('meeting', $locked);

        return $minute;
    }

    private function topicOf(Minute $minute, int $topicId): Topic
    {
        return $minute->meeting->topics()->whereKey($topicId)->firstOrFail();
    }

    private function deleteIfUnused(Topic $topic): void
    {
        if (! MinuteItem::query()->where('topic_id', $topic->id)->exists()) {
            $topic->delete();
        }
    }

    private function nextManualKey(Meeting $meeting): string
    {
        $used = $meeting->topics()->pluck('key')->all();
        $n = 1;
        while (in_array('M'.$n, $used, true)) {
            $n++;
        }

        return 'M'.$n;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(Minute $minute, User $by, string $event, string $description, array $properties): void
    {
        activity()
            ->performedOn($minute->meeting)
            ->causedBy($by)
            ->event($event)
            ->withProperties(['minute_id' => $minute->id, 'version' => $minute->version, ...$properties])
            ->log($description);
    }

    private static function clean(string $title): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        if ($title === '') {
            throw new TopicChangeRejected('Nama topik wajib diisi.');
        }
        if (mb_strlen($title) > self::MAX_TITLE) {
            throw new TopicChangeRejected('Nama topik paling banyak '.self::MAX_TITLE.' karakter.');
        }

        return $title;
    }

    private static function min(?int $a, ?int $b): ?int
    {
        return $a === null ? $b : ($b === null ? $a : min($a, $b));
    }

    private static function max(?int $a, ?int $b): ?int
    {
        return $a === null ? $b : ($b === null ? $a : max($a, $b));
    }
}
