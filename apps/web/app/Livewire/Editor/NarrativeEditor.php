<?php

namespace App\Livewire\Editor;

use App\Domain\Notulensi\Ai\AiTokenIssuer;
use App\Domain\Notulensi\Exceptions\MinuteItemChanged;
use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\MinuteEditing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Domain\Notulensi\Services\MinuteVersions;
use App\Enums\AiJobStatus;
use App\Enums\MinuteSection;
use App\Enums\UploadStatus;
use App\Models\Meeting;
use App\Models\MinuteItem;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * Editor Jalannya Rapat (UC-07, ROLE_A_WEB.md A6.4): paragraf bernomor dan
 * tab Rincian di kiri, transkrip di kanan (`TranscriptPanel`). Klik paragraf
 * atau butir menyorot segmen buktinya di peramban. Bagian bertanda dikonfirmasi
 * di sini (KF-11), dan Salin Teks (KF-24) terkunci sampai semuanya dikonfirmasi
 * atau dihapus (KNF-21).
 *
 * Penyuntingan (KF-12) mengubah versi kerja: satu bagian disunting pada satu
 * waktu, disimpan otomatis oleh peramban paling lama tiap 30 detik dan saat
 * isian ditinggalkan (KNF-17), dan "Simpan versi" membekukan versi kerja.
 * Pemutar audio menyusul.
 */
class NarrativeEditor extends Component
{
    public Meeting $meeting;

    /** Bagian yang sedang disunting. */
    #[Locked]
    public ?int $editingId = null;

    /** Bagian baru yang belum tersimpan: nilai `MinuteSection`. */
    #[Locked]
    public ?string $newSection = null;

    /** Posisi bagian baru: setelah posisi ini (0 = paling atas). */
    #[Locked]
    public ?int $newAfter = null;

    /** Teks tersimpan saat penyuntingan dimulai atau terakhir disimpan. */
    #[Locked]
    public string $draftOriginal = '';

    public string $draft = '';

    public string $draftAssignee = '';

    public string $draftDueDate = '';

    public string $versionNote = '';

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'draft' => ['required', 'string', 'max:'.MinuteEditing::MAX_TEXT],
            'draftAssignee' => ['nullable', 'string', 'max:255'],
            'draftDueDate' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'draft' => 'isi',
            'draftAssignee' => 'penanggung jawab',
            'draftDueDate' => 'tenggat',
            'versionNote' => 'catatan versi',
        ];
    }

    public function confirm(int $itemId, MinuteReview $review): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->whileDraft(fn () => $review->confirm($this->currentItem($itemId), $this->user()));
    }

    public function confirmAll(MinuteReview $review): void
    {
        $this->authorize('editMinute', $this->meeting);

        $minute = $this->meeting->currentMinute;
        if ($minute === null) {
            return;
        }

        $this->whileDraft(fn () => $review->confirmAll($minute, $this->user()));
    }

    public function unconfirm(int $itemId, MinuteReview $review): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->whileDraft(fn () => $review->unconfirm($this->currentItem($itemId)));
    }

    /**
     * Membuka penyuntingan satu bagian; bagian yang sedang disunting disimpan
     * dulu dan tetap terbuka bila gagal disimpan.
     */
    public function edit(int $itemId): void
    {
        $this->authorize('editMinute', $this->meeting);

        if (! $this->saveOpenDraft()) {
            return;
        }

        $item = $this->currentItem($itemId);
        $this->closeEditor();
        $this->editingId = $item->id;
        $this->draftOriginal = $item->text;
        $this->draft = $this->speakers()->replaceIn($item->text);
        $this->draftAssignee = (string) $item->assignee;
        $this->draftDueDate = (string) $item->due_date?->toDateString();
    }

    /**
     * Membuka isian bagian baru di `$section` setelah posisi `$after`
     * (null = paling bawah). Bagian baru tersimpan begitu isinya tidak kosong.
     */
    public function startNew(string $section, ?int $after = null): void
    {
        $this->authorize('editMinute', $this->meeting);

        if (! $this->saveOpenDraft()) {
            return;
        }

        $this->closeEditor();
        $this->newSection = MinuteSection::from($section)->value;
        $this->newAfter = $after;
    }

    /**
     * Simpan otomatis dari peramban (tiap 30 detik bila berubah, dan saat
     * isian ditinggalkan). Pesan galat tampil di isian bila gagal.
     */
    public function saveDraft(): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->saveOpenDraft();
    }

    /**
     * Menyimpan lalu menutup isian.
     */
    public function finishEdit(): void
    {
        $this->authorize('editMinute', $this->meeting);

        if ($this->saveOpenDraft()) {
            $this->closeEditor();
        }
    }

    /**
     * Menutup isian bagian baru tanpa menyimpan. Bagian yang sudah ada
     * tersimpan otomatis, jadi ditutup lewat `finishEdit()`.
     */
    public function cancelNew(): void
    {
        if ($this->newSection !== null) {
            $this->closeEditor();
        }
    }

    public function delete(int $itemId, MinuteEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);

        $item = $this->currentItem($itemId);
        $this->whileDraft(fn () => $editing->delete($item));

        if ($this->editingId === $item->id) {
            $this->closeEditor();
        }
    }

    /**
     * `wire:sort`: `$position` mulai 0 di dalam bagiannya.
     */
    public function sortItem(int $itemId, int $position, MinuteEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);

        $item = $this->currentItem($itemId);
        $this->whileDraft(fn () => $editing->move($item, $position));
    }

    public function moveUp(int $itemId, MinuteEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);

        $item = $this->currentItem($itemId);
        $this->whileDraft(fn () => $editing->move($item, $item->position - 2));
    }

    public function moveDown(int $itemId, MinuteEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);

        $item = $this->currentItem($itemId);
        $this->whileDraft(fn () => $editing->move($item, $item->position));
    }

    /**
     * Simpan versi (KF-12): membekukan versi kerja setelah isian yang terbuka
     * disimpan. Isian ditutup karena bagian versi kerja baru punya id baru.
     */
    public function saveVersion(MinuteVersions $versions): void
    {
        $this->authorize('editMinute', $this->meeting);

        if (! $this->saveOpenDraft()) {
            return;
        }
        $this->closeEditor();

        $this->validateOnly('versionNote', ['versionNote' => ['nullable', 'string', 'max:255']]);
        $note = trim($this->versionNote);

        $this->whileDraft(function () use ($versions, $note): void {
            $next = $versions->save($this->meeting, $this->user(), $note === '' ? null : $note);

            if ($next === null) {
                Flux::toast(text: 'Belum ada perubahan sejak versi terakhir disimpan.');

                return;
            }

            $this->versionNote = '';
            Flux::toast(variant: 'success', text: 'Versi '.($next->version - 1).' disimpan. Penyuntingan berlanjut di versi kerja '.$next->version.'.');
        });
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
        // Aksi di request ini mengubah notula lewat instance lain (baris
        // dikunci di service), jadi relasi yang dimuat saat hidrasi basi.
        $minute = $this->meeting->load('currentMinute')->currentMinute;
        $items = $minute?->items()->with(['topic:id,title', 'confirmer:id,name'])->get() ?? new Collection;
        [$paragraphs, $details] = $items->partition(fn (MinuteItem $item): bool => $item->section === MinuteSection::JalannyaRapat);

        return view('livewire.editor.narrative-editor', [
            'minute' => $minute,
            'paragraphs' => $paragraphs->values(),
            'sections' => $this->bySection($details),
            'itemsByKey' => $details->keyBy('origin_key'),
            'speakers' => $this->speakers(),
            'segmentStarts' => $this->meeting->transcriptSegments()->pluck('start_ms', 'seq'),
            'unresolved' => $items->filter(fn (MinuteItem $item): bool => $item->isUnresolvedFlag())->count(),
            'sigapText' => $minute !== null ? $review->sigapText($minute) : null,
            'canEdit' => Gate::allows('editMinute', $this->meeting),
            // reorder(): relasi minutes() sudah mengurutkan naik.
            'savedVersions' => $this->meeting->minutes()->whereNotNull('saved_at')->with('creator:id,name')->reorder('version', 'desc')->get(),
            'playbackUrl' => $this->playbackUrl(),
        ])->title('Editor Notula');
    }

    private function playbackUrl(): ?string
    {
        try {
            $tokenIssuer = app(AiTokenIssuer::class);
            $baseUrl = rtrim((string) config('sinora.ai_public_url'), '/');
            $host = request()->getHost();
            if (in_array($host, ['localhost', '127.0.0.1', '::1'], true) && str_contains($baseUrl, 'ts.net')) {
                $baseUrl = 'http://localhost:8100';
            } elseif (str_starts_with($host, '100.') && str_contains($baseUrl, 'ts.net')) {
                $baseUrl = 'http://100.100.104.44:8100';
            }

            // 1. Pekerjaan AI yang selesai dan memiliki external_job_id
            $aiJob = $this->meeting->aiJobs()
                ->where('status', AiJobStatus::Succeeded)
                ->whereNotNull('external_job_id')
                ->latest()
                ->first();

            if ($aiJob !== null && is_string($aiJob->external_job_id) && $aiJob->external_job_id !== '') {
                $token = $tokenIssuer->issue($this->meeting->id, 'playback');

                return "{$baseUrl}/v1/jobs/".rawurlencode($aiJob->external_job_id)."/playback?token={$token}";
            }

            // 2. Rekaman yang siap diputar
            $recording = $this->meeting->recordings()
                ->where('upload_status', UploadStatus::Ready)
                ->where('playback_ready', true)
                ->first();

            if ($recording !== null && $recording->ai_upload_id !== '') {
                $token = $tokenIssuer->issue($this->meeting->id, 'playback');

                return "{$baseUrl}/v1/uploads/".rawurlencode($recording->ai_upload_id)."/playback?token={$token}";
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Menyimpan isian yang terbuka, bila ada.
     *
     * @return bool false bila isian tidak dapat disimpan (pesan galat tampil)
     */
    private function saveOpenDraft(): bool
    {
        if ($this->editingId === null && $this->newSection === null) {
            return true;
        }

        $text = self::normalize($this->draft);

        // Bagian baru yang masih kosong belum disimpan.
        if ($this->newSection !== null && $text === '') {
            return true;
        }

        // `draft` sengaja tidak ditulis ulang dengan teks yang dirapikan, agar
        // ketikan yang berlanjut selama simpan otomatis tidak tertimpa.
        $this->validate();

        $minute = $this->meeting->currentMinute()->first();
        $editing = app(MinuteEditing::class);

        return $this->whileDraft(function () use ($minute, $editing, $text): void {
            if ($this->newSection !== null) {
                abort_if($minute === null, 404);
                $item = $editing->add($minute, MinuteSection::from($this->newSection), $text, $this->newAfter);
                $this->newSection = null;
                $this->newAfter = null;
                $this->editingId = $item->id;
                $this->draftOriginal = $item->text;
            } else {
                $item = $this->currentItem((int) $this->editingId);

                // Label SPK_n diganti nama saat mulai disunting; teks tanpa
                // perubahan lain tidak disimpan ulang.
                if ($text !== $this->speakers()->replaceIn($this->draftOriginal)) {
                    $editing->updateText($item, $text, $this->draftOriginal);
                    $this->draftOriginal = $text;
                }
            }

            if ($item->section === MinuteSection::TindakLanjut) {
                $assignee = self::normalize($this->draftAssignee);
                $editing->updateFollowUp(
                    $item,
                    $assignee === '' ? null : $assignee,
                    $this->draftDueDate === '' ? null : Carbon::createFromFormat('Y-m-d', $this->draftDueDate)?->startOfDay(),
                );
            }
        });
    }

    private function closeEditor(): void
    {
        $this->reset('editingId', 'newSection', 'newAfter', 'draftOriginal', 'draft', 'draftAssignee', 'draftDueDate');
        $this->resetValidation(['draft', 'draftAssignee', 'draftDueDate']);
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[ \t]+/u', ' ', str_replace("\r\n", "\n", $text)));
    }

    private function speakers(): SpeakerNames
    {
        return SpeakerNames::fromSpeakers($this->meeting->speakers);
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
            if ($section === MinuteSection::JalannyaRapat) {
                continue;
            }

            $groups[] = [
                'section' => $section,
                'items' => $items->filter(fn (MinuteItem $item): bool => $item->section === $section)->values(),
            ];
        }

        return $groups;
    }

    private function currentItem(int $itemId): MinuteItem
    {
        $item = $this->meeting->currentMinute()->first()?->items()->find($itemId);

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
     * Versi kerja bisa disimpan atau diajukan dari tab lain di antara
     * pemeriksaan hak dan perubahan, dan teks bisa diubah dari tab lain;
     * tampilkan pesan alih-alih galat server.
     *
     * @return bool false bila perubahan ditolak
     */
    private function whileDraft(callable $change): bool
    {
        try {
            $change();

            return true;
        } catch (MinuteNotEditable) {
            Flux::toast(variant: 'danger', text: 'Versi notula ini sudah disimpan atau diajukan, jadi tidak dapat diubah. Muat ulang halaman untuk membuka versi kerja terbaru.');
        } catch (MinuteItemChanged) {
            $this->addError('draft', 'Bagian ini sudah diubah di tab atau perangkat lain. Salin tulisan Anda, lalu muat ulang halaman.');
        }

        return false;
    }
}
