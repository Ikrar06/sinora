<?php

namespace App\Notifications;

use App\Models\Meeting;
use Illuminate\Notifications\Notification;

/**
 * Pemrosesan AI sebuah rapat selesai (draf notula siap) atau gagal (A6.3,
 * KF-21). Hanya kanal database: tampil di menu Pemberitahuan.
 */
class AiProcessingFinished extends Notification
{
    public function __construct(
        public readonly Meeting $meeting,
        public readonly bool $succeeded,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'meeting_id' => $this->meeting->id,
            'meeting_title' => $this->meeting->title,
            'succeeded' => $this->succeeded,
            'message' => $this->succeeded
                ? 'Draf notula siap disunting.'
                : 'Pemrosesan AI gagal'.($this->reason ? ': '.$this->reason : '.').' Rekaman tetap tersimpan; proses ulang dari halaman rapat.',
        ];
    }
}
