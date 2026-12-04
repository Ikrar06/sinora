<?php

namespace App\Livewire\Dashboard;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Dasbor: daftar rapat sesuai peran (UC-01 langkah 4, KNF-03), dengan kolom
 * mengikuti daftar dokumen SIGAP Notulensi. Isi daftar memakai aturan yang
 * sama dengan `MeetingPolicy::view()` lewat `Meeting::visibleTo()`.
 */
class MeetingList extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    /** Kartu ringkasan: klik sekali untuk menyaring, klik lagi untuk menghapus saringan. */
    public function saring(string $status): void
    {
        $this->status = $this->status === $status ? '' : $status;
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();

        $meetings = Meeting::query()
            ->visibleTo($user)
            ->with(['secretary:id,name', 'creator:id,name'])
            // Penanda revisi: rapat yang pernah terbit tetapi belum final kembali (KNF-06).
            ->withExists('publishedDocuments')
            ->when($this->search !== '', function (Builder $query): void {
                $term = '%'.$this->search.'%';
                $query->where(fn (Builder $q) => $q->where('title', 'like', $term)
                    ->orWhere('location', 'like', $term)
                    ->orWhere('chair_name', 'like', $term));
            })
            ->when(MeetingStatus::tryFrom($this->status) !== null, fn (Builder $q) => $q->where('status', $this->status))
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->orderByDesc('created_at')
            ->paginate(15);

        /** @var array<string, int> $counts */
        $counts = Meeting::query()->visibleTo($user)
            ->selectRaw('status, count(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status')
            ->map(fn ($n): int => (int) $n)
            ->all();

        return view('livewire.dashboard.meeting-list', [
            'meetings' => $meetings,
            'ringkasan' => [
                ['status' => MeetingStatus::Processing, 'label' => 'Diproses AI', 'icon' => 'cpu-chip', 'warna' => 'sky'],
                ['status' => MeetingStatus::DraftReady, 'label' => 'Draf siap ditinjau', 'icon' => 'document-text', 'warna' => 'amber'],
                ['status' => MeetingStatus::AwaitingSignature, 'label' => 'Menunggu tanda tangan', 'icon' => 'pencil-square', 'warna' => 'violet'],
                ['status' => MeetingStatus::Final, 'label' => 'Final', 'icon' => 'check-badge', 'warna' => 'emerald'],
            ],
            'counts' => $counts,
            'statuses' => MeetingStatus::cases(),
            'subtitle' => match ($user->role) {
                UserRole::Admin => 'Semua rapat di SINORA.',
                UserRole::Notulis => 'Rapat yang Anda catat atau buat.',
                UserRole::Pimpinan => 'Rapat yang Anda pimpin.',
            },
            'emptyMessage' => match (true) {
                $this->search !== '' || $this->status !== '' => 'Tidak ada rapat yang cocok.',
                $user->can('create', Meeting::class) => 'Belum ada rapat. Pilih Buat Notula Baru untuk memulai.',
                default => 'Belum ada rapat untuk Anda.',
            },
        ])->title('Dasbor');
    }
}
