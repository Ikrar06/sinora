<?php

namespace App\Livewire\Editor;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\MinuteSection;
use App\Models\Meeting;
use App\Models\MinuteItem;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Editor Jalannya Rapat v0 (UC-07, ROLE_A_WEB.md A6.4): paragraf bernomor dan
 * tab Rincian di kiri, transkrip di kanan (`TranscriptPanel`). Klik paragraf
 * atau butir menyorot segmen buktinya di peramban. Bagian bertanda dikonfirmasi
 * di sini (KF-11), dan Salin Teks (KF-24) terkunci sampai semuanya dikonfirmasi
 * (KNF-21). Penyuntingan, versi, dan pemutar audio menyusul.
 */
class NarrativeEditor extends Component
{
    public Meeting $meeting;

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }

    public function confirm(int $itemId, MinuteReview $review): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->whileDraft(fn () => $review->confirm($this->currentItem($itemId), $this->user()));
    }

    public function unconfirm(int $itemId, MinuteReview $review): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->whileDraft(fn () => $review->unconfirm($this->currentItem($itemId)));
    }

    /**
     * Dipanggil peramban setelah teks tersalin, untuk log audit (A6.11).
     */
    public function recordCopy(MinuteReview $review): void
    {
        $this->authorize('view', $this->meeting);

        $minute = $this->meeting->currentMinute;
        abort_if($minute === null || $review->unresolvedCount($minute) > 0, 403);

        activity()->performedOn($this->meeting)->event('minute_text_copied')
            ->withProperties(['minute_id' => $minute->id, 'version' => $minute->version])
            ->log('Teks jalannya rapat disalin');
    }

    public function render(MinuteReview $review): View
    {
        $minute = $this->meeting->currentMinute;
        $items = $minute?->items()->with(['topic:id,title', 'confirmer:id,name'])->get() ?? new Collection;
        [$paragraphs, $details] = $items->partition(fn (MinuteItem $item): bool => $item->section === MinuteSection::JalannyaRapat);

        return view('livewire.editor.narrative-editor', [
            'minute' => $minute,
            'paragraphs' => $paragraphs->values(),
            'sections' => $this->bySection($details),
            'itemsByKey' => $details->keyBy('origin_key'),
            'speakers' => SpeakerNames::fromSpeakers($this->meeting->speakers),
            'segmentStarts' => $this->meeting->transcriptSegments()->pluck('start_ms', 'seq'),
            'unresolved' => $items->filter(fn (MinuteItem $item): bool => $item->isUnresolvedFlag())->count(),
            'sigapText' => $minute !== null ? $review->sigapText($minute) : null,
            'canEdit' => Gate::allows('editMinute', $this->meeting),
        ])->title('Editor Notula');
    }

    /**
     * Butir Rincian per bagian, dengan urutan bagian seperti notula.
     *
     * @param  Collection<int, MinuteItem>  $items
     * @return list<array{section: MinuteSection, items: Collection<int, MinuteItem>}>
     */
    private function bySection(Collection $items): array
    {
        $groups = [];

        foreach (MinuteSection::cases() as $section) {
            $inSection = $items->filter(fn (MinuteItem $item): bool => $item->section === $section)->values();

            if ($inSection->isNotEmpty()) {
                $groups[] = ['section' => $section, 'items' => $inSection];
            }
        }

        return $groups;
    }

    private function currentItem(int $itemId): MinuteItem
    {
        $item = $this->meeting->currentMinute?->items()->find($itemId);

        if (! $item instanceof MinuteItem) {
            abort(404);
        }

        return $item;
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * Notula bisa diajukan untuk tanda tangan di antara pemeriksaan hak dan
     * perubahan; tampilkan pesan alih-alih galat server.
     */
    private function whileDraft(callable $change): void
    {
        try {
            $change();
        } catch (MinuteNotEditable) {
            Flux::toast(variant: 'danger', text: 'Notula ini tidak lagi berstatus draf, jadi tidak dapat diubah.');
        }
    }
}
