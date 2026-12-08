<?php

namespace App\Livewire\Notifications;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pemberitahuan pengguna (A6.3): pemrosesan AI selesai atau gagal. Membuka
 * pemberitahuan menandainya dibaca lalu menuju halaman rapat.
 */
class NotificationIndex extends Component
{
    use WithPagination;

    public function open(string $id): void
    {
        $notification = $this->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $meetingId = $notification->data['meeting_id'] ?? null;
        if (is_string($meetingId)) {
            $this->redirectRoute('meetings.show', ['meeting' => $meetingId], navigate: true);
        }
    }

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        return view('livewire.notifications.notification-index', [
            'notifications' => $this->user()->notifications()->latest()->paginate(20),
            'unread' => $this->user()->unreadNotifications()->count(),
        ])->title('Pemberitahuan');
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
