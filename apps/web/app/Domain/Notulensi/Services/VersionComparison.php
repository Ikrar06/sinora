<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Formatters\WordDiff;
use App\Enums\MinuteSection;
use App\Models\Minute;
use App\Models\MinuteItem;

/**
 * Membandingkan dua versi notula (KF-12). Paragraf dan butir dipasangkan
 * lewat `lineage_id`, yang tetap sama ketika versi disalin. Urutan mengikuti
 * versi baru; bagian yang dihapus disisipkan di dekat posisi lamanya.
 */
final class VersionComparison
{
    /**
     * @return array{
     *     sections: list<array{section: MinuteSection, rows: list<array{status: 'same'|'changed'|'added'|'removed', no: int|null, parts: list<array{op: 'same'|'del'|'ins', text: string}>, details: list<string>}>}>,
     *     counts: array{changed: int, added: int, removed: int}
     * }
     */
    public function compare(Minute $old, Minute $new, SpeakerNames $speakers): array
    {
        $before = $old->items()->with('topic:id,title')->get()->keyBy('lineage_id');
        $after = $new->items()->with('topic:id,title')->get();
        $counts = ['changed' => 0, 'added' => 0, 'removed' => 0];
        $sections = [];

        foreach (MinuteSection::cases() as $section) {
            $oldItems = $before->filter(fn (MinuteItem $i): bool => $i->section === $section)->sortBy('position')->values();
            $newItems = $after->filter(fn (MinuteItem $i): bool => $i->section === $section)->sortBy('position')->values();
            $seen = [];
            $rows = [];

            foreach ($newItems as $item) {
                $prev = $before->get($item->lineage_id);
                if ($prev !== null && $prev->section !== $section) {
                    $prev = null;
                }

                // Bagian lama yang hilang dan letaknya sebelum butir ini.
                foreach ($oldItems as $o) {
                    if (! isset($seen[$o->lineage_id]) && ! $newItems->contains('lineage_id', $o->lineage_id)
                        && $prev !== null && $o->position < $prev->position) {
                        $rows[] = $this->removed($o, $speakers);
                        $seen[$o->lineage_id] = true;
                        $counts['removed']++;
                    }
                }

                $text = $speakers->replaceIn($item->text);
                if ($prev === null) {
                    $rows[] = ['status' => 'added', 'no' => $item->position, 'parts' => [['op' => 'ins', 'text' => $text]], 'details' => $this->details($item)];
                    $counts['added']++;

                    continue;
                }

                $seen[$prev->lineage_id] = true;
                $oldText = $speakers->replaceIn($prev->text);
                $details = $this->details($item);
                $oldDetails = $this->details($prev);
                $changed = $oldText !== $text || $details !== $oldDetails;
                $rows[] = [
                    'status' => $changed ? 'changed' : 'same',
                    'no' => $item->position,
                    'parts' => WordDiff::between($oldText, $text),
                    'details' => $details === $oldDetails ? $details : $this->detailChanges($oldDetails, $details),
                ];
                $counts['changed'] += $changed ? 1 : 0;
            }

            foreach ($oldItems as $o) {
                if (! isset($seen[$o->lineage_id]) && ! $newItems->contains('lineage_id', $o->lineage_id)) {
                    $rows[] = $this->removed($o, $speakers);
                    $counts['removed']++;
                }
            }

            if ($rows !== []) {
                $sections[] = ['section' => $section, 'rows' => $rows];
            }
        }

        return ['sections' => $sections, 'counts' => $counts];
    }

    /**
     * @return array{status: 'removed', no: int, parts: list<array{op: 'del', text: string}>, details: list<string>}
     */
    private function removed(MinuteItem $item, SpeakerNames $speakers): array
    {
        return ['status' => 'removed', 'no' => $item->position, 'parts' => [['op' => 'del', 'text' => $speakers->replaceIn($item->text)]], 'details' => $this->details($item)];
    }

    /**
     * @return list<string>
     */
    private function details(MinuteItem $item): array
    {
        $out = [];
        if ($item->topic !== null) {
            $out[] = 'Topik: '.$item->topic->title;
        }
        if ($item->assignee !== null) {
            $out[] = 'Penanggung jawab: '.$item->assignee;
        }
        if ($item->due_date !== null) {
            $out[] = 'Tenggat: '.MeetingTimeFormatter::hariTanggal($item->due_date);
        }
        if ($item->flagged) {
            $out[] = $item->confirmed_at !== null ? 'Tanda sudah dikonfirmasi' : 'Bertanda, belum dikonfirmasi';
        }

        return $out;
    }

    /**
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<string>
     */
    private function detailChanges(array $old, array $new): array
    {
        $out = [];
        foreach (array_diff($old, $new) as $line) {
            $out[] = 'Sebelumnya '.lcfirst($line);
        }
        foreach (array_diff($new, $old) as $line) {
            $out[] = 'Sekarang '.lcfirst($line);
        }

        return $out;
    }
}
