<?php

namespace App\Livewire\Meetings;

use App\Domain\Notulensi\Exceptions\CannotReviseMinute;
use App\Domain\Notulensi\Services\MinuteRevision;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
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
 *
 * Rapat dari Rekam Sekarang belum punya tempat dan pimpinan. Keduanya dilengkapi lewat modal
 * di halaman ini, bukan formulir di halaman lain, agar perekaman yang sedang berjalan di panel
 * Rekaman tidak berhenti (pindah halaman membuang perekam).
 */
class MeetingShow extends Component
{
    public Meeting $meeting;

    public string $alasanRevisi = '';

    public string $tempat = '';

    public string $pimpinan = '';

    public string $akunPimpinan = '';

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting->load(['secretary:id,name', 'chair:id,name', 'creator:id,name']);
        $this->isiDataRapat();
    }

    /**
     * Mengisi nama pimpinan dari akun yang dipilih (aturan sama dengan formulir rapat).
     */
    public function updatedAkunPimpinan(string $value): void
    {
        $this->pimpinan = MeetingForm::chairNameFromAccount($this->pimpinan, $value) ?? $this->pimpinan;
    }

    /**
     * Melengkapi tempat dan pimpinan rapat dari modal (rapat Rekam Sekarang).
     * Aturan validasi sama dengan formulir rapat.
     */
    public function simpanDataRapat(): void
    {
        $this->authorize('update', $this->meeting);

        $this->resetValidation(['tempat', 'pimpinan', 'akunPimpinan']);
        $this->validate(
            [
                'tempat' => ['required', 'string', 'max:255'],
                'pimpinan' => ['required', 'string', 'max:255'],
                'akunPimpinan' => ['nullable', MeetingForm::activeUserWithRole(UserRole::Pimpinan)],
            ],
            ['akunPimpinan.exists' => 'Pilih akun pimpinan yang aktif.'],
            ['tempat' => 'tempat', 'pimpinan' => 'pimpinan rapat', 'akunPimpinan' => 'akun pimpinan'],
        );

        // Penanda tangan tidak berubah selama notula menunggu tanda tangan (UC-08).
        $signersLocked = $this->meeting->currentMinute?->status === MinuteStatus::AwaitingSignature;
        if (! $signersLocked && $this->meeting->require_chair_signature && $this->akunPimpinan === '') {
            $this->addError('akunPimpinan', 'Pilih akun pimpinan agar pimpinan dapat menandatangani notula.');

            return;
        }

        $attributes = ['location' => trim($this->tempat), 'chair_name' => trim($this->pimpinan)];
        if (! $signersLocked) {
            $attributes['chair_user_id'] = $this->akunPimpinan !== '' ? (int) $this->akunPimpinan : null;
        }

        $this->meeting->fill($attributes);
        $changed = array_keys($this->meeting->getDirty());
        $this->meeting->save();

        if ($changed !== []) {
            activity()->performedOn($this->meeting)->causedBy(Auth::user())->event('meeting_updated')
                ->withProperties(['fields' => $changed])
                ->log('Data rapat diubah');
        }

        $this->meeting->load('chair:id,name');
        $this->isiDataRapat();
        Flux::modal('lengkapi-data')->close();
        Flux::toast(variant: 'success', text: 'Data rapat disimpan.');
    }

    private function isiDataRapat(): void
    {
        $this->tempat = (string) $this->meeting->location;
        $this->pimpinan = (string) $this->meeting->chair_name;
        $this->akunPimpinan = (string) $this->meeting->chair_user_id;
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
            'chairOptions' => $this->meeting->missingDetails() !== []
                ? User::query()->where('role', UserRole::Pimpinan)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'jabatan'])
                : collect(),
        ])->title($this->meeting->title);
    }
}
