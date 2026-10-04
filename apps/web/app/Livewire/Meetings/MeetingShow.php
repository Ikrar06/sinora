<?php

namespace App\Livewire\Meetings;

use App\Http\Controllers\MeetingDocumentController;
use App\Models\Meeting;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Halaman rapat (ROLE_A_WEB.md A5): informasi rapat dengan urutan bagian
 * "A. Kegiatan Rapat" di PDF SIGAP, bagian Rekaman (`RecordingPanel`: unggah
 * dan proses), dan tautan ke editor. Akses dijaga `MeetingPolicy::view()` di rute.
 */
class MeetingShow extends Component
{
    public Meeting $meeting;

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

    public function render(): View
    {
        $document = MeetingDocumentController::documentFor($this->meeting);

        return view('livewire.meetings.meeting-show', [
            'document' => $document,
            'documentUrl' => $document !== null ? MeetingDocumentController::urlFor($this->meeting) : null,
        ])->title($this->meeting->title);
    }
}
