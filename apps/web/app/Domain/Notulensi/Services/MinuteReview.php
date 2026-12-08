<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Formatters\SigapTextFormatter;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Models\Minute;
use App\Models\MinuteItem;
use App\Models\User;

/**
 * Peninjauan draf notula (UC-07, A6.4): konfirmasi bagian bertanda (KF-11)
 * dan teks Salin Teks (KF-24). Selama ada bagian bertanda yang belum
 * dikonfirmasi, Salin Teks, pengajuan tanda tangan, dan ekspor PDF dikunci
 * (KNF-21). Hak akses diperiksa pemanggil lewat `MeetingPolicy::editMinute()`;
 * kelas ini menjaga bahwa hanya versi kerja yang berubah (`MinuteVersions`).
 */
final class MinuteReview
{
    public function unresolvedCount(Minute $minute): int
    {
        return $minute->items()->where('flagged', true)->whereNull('confirmed_at')->count();
    }

    /**
     * @throws MinuteNotEditable
     */
    public function confirm(MinuteItem $item, User $by): void
    {
        $this->assertWorkingCopy($item->minute);

        if (! $item->isUnresolvedFlag()) {
            return;
        }

        $item->update(['confirmed_by' => $by->id, 'confirmed_at' => now()]);
        $item->minute->markEdited();
        $this->log($item, 'minute_item_confirmed', 'Bagian bertanda dikonfirmasi');
    }

    /**
     * @throws MinuteNotEditable
     */
    public function confirmAll(Minute $minute, User $by): int
    {
        $this->assertWorkingCopy($minute);

        $unresolved = $minute->items()
            ->where('flagged', true)
            ->whereNull('confirmed_at')
            ->get();

        if ($unresolved->isEmpty()) {
            return 0;
        }

        $now = now();
        // Log per butir memakai notula dan rapatnya; pasang sekali, bukan satu kueri per butir.
        $unresolved->each->setRelation('minute', $minute);
        foreach ($unresolved as $item) {
            $item->update(['confirmed_by' => $by->id, 'confirmed_at' => $now]);
            $this->log($item, 'minute_item_confirmed', 'Bagian bertanda dikonfirmasi (massal)');
        }

        $minute->markEdited();

        return $unresolved->count();
    }

    /**
     * @throws MinuteNotEditable
     */
    public function unconfirm(MinuteItem $item): void
    {
        $this->assertWorkingCopy($item->minute);

        if ($item->confirmed_at === null) {
            return;
        }

        $item->update(['confirmed_by' => null, 'confirmed_at' => null]);
        $item->minute->markEdited();
        $this->log($item, 'minute_item_unconfirmed', 'Konfirmasi bagian bertanda dibatalkan');
    }

    /**
     * Teks siap tempel ke SIGAP dari paragraf notula ini, atau null selama
     * masih ada bagian bertanda yang belum dikonfirmasi.
     */
    public function sigapText(Minute $minute): ?string
    {
        if ($this->unresolvedCount($minute) > 0) {
            return null;
        }

        return SigapTextFormatter::format(
            $minute->narrative()->pluck('text'),
            SpeakerNames::fromSpeakers($minute->meeting->speakers),
        );
    }

    /**
     * @throws MinuteNotEditable
     */
    private function assertWorkingCopy(Minute $minute): void
    {
        if (! $minute->isWorkingCopy()) {
            throw new MinuteNotEditable($minute->id);
        }
    }

    private function log(MinuteItem $item, string $event, string $description): void
    {
        activity()
            ->performedOn($item->minute->meeting)
            ->event($event)
            ->withProperties([
                'minute_id' => $item->minute_id,
                'item_id' => $item->id,
                'section' => $item->section->value,
                'origin_key' => $item->origin_key,
            ])
            ->log($description);
    }
}
