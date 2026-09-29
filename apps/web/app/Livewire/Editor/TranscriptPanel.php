<?php

namespace App\Livewire\Editor;

use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Models\Meeting;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Panel transkrip editor. Komponen terpisah agar transkrip yang panjang tidak
 * dirender ulang setiap kali editor menjalankan aksi. Sorotan segmen bukti
 * dijalankan di peramban lewat peristiwa `sorot-segmen`.
 */
class TranscriptPanel extends Component
{
    public Meeting $meeting;

    public function mount(Meeting $meeting): void
    {
        $this->authorize('view', $meeting);
        $this->meeting = $meeting;
    }

    public function render(): View
    {
        return view('livewire.editor.transcript-panel', [
            'segments' => $this->meeting->transcriptSegments()->with('speaker:id,label')
                ->get(['id', 'seq', 'start_ms', 'speaker_id', 'text_clean']),
            'speakers' => SpeakerNames::fromSpeakers($this->meeting->speakers),
        ]);
    }
}
