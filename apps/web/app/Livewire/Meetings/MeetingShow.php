<?php

namespace App\Livewire\Meetings;

use App\Domain\Notulensi\Exceptions\CannotReviseMinute;
use App\Domain\Notulensi\Services\MinuteRevision;
use App\Http\Controllers\MeetingDocumentController;
use App\Models\Meeting;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Halaman rapat (ROLE_A_WEB.md A5): informasi rapat dengan urutan bagian
 * "A. Kegiatan Rapat" di PDF SIGAP, bagian Rekaman (`RecordingPanel`: unggah
 * dan proses), tautan ke editor, dokumen yang pernah terbit, dan pembuatan
 * versi revisi dari notula final (KNF-06). Akses dijaga `MeetingPolicy::view()` di rute.
 */
class MeetingShow extends Component
{
    public Meeting $meeting;

    public string $alasanRevisi = '';

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting->load(['secretary:id,name', 'chair:id,name', 'creator:id,name']);
    }

    /**
     * Dipanggil `RecordingPanel` saat pemrosesan AI mengubah status rapat.
     */
    #[On('rapat-diperbarui')]
    public function muatUlang(): void
    {
        $this->meeting->refresh();
    }

    /**
     * Membuat versi revisi dari notula final lalu membuka editor.
     */
    public function buatRevisi(MinuteRevision $revision): void
    {
        $this->authorize('revise', $this->meeting);

        $this->resetValidation('alasanRevisi');
        $this->alasanRevisi = trim($this->alasanRevisi);
        $this->validate(
            ['alasanRevisi' => ['required', 'string', 'max:'.MinuteRevision::REASON_MAX]],
            attributes: ['alasanRevisi' => 'alasan revisi'],
        );

        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        try {
            $revision->start($this->meeting, $user, $this->alasanRevisi);
        } catch (CannotReviseMinute $e) {
            $this->addError('alasanRevisi', $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: 'Versi revisi dibuat. Dokumen lama tetap berlaku sampai revisi terbit.');
        $this->redirectRoute('meetings.editor', ['meeting' => $this->meeting], navigate: true);
    }

    public function render(MinuteRevision $revision): View
    {
        $document = MeetingDocumentController::documentFor($this->meeting);
        $documents = $this->meeting->publishedDocuments()->with('minute:id,version')->latest('id')->get();

        return view('livewire.meetings.meeting-show', [
            'document' => $document,
            'documentUrl' => $document !== null ? MeetingDocumentController::urlFor($this->meeting) : null,
            'documents' => $documents,
            'documentUrls' => $documents->mapWithKeys(fn ($doc): array => [$doc->id => MeetingDocumentController::urlFor($this->meeting, $doc)]),
            'revision' => $revision->active($this->meeting),
        ])->title($this->meeting->title);
    }
}
