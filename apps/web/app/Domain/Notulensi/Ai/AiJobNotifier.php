<?php

namespace App\Domain\Notulensi\Ai;

use App\Models\AiJob;
use App\Models\User;
use App\Notifications\AiProcessingFinished;
use Illuminate\Support\Facades\Notification;

/**
 * Memberi tahu notulis dan pembuat rapat bahwa pemrosesan AI selesai atau
 * gagal (A6.3). Akun nonaktif dilewati.
 */
final class AiJobNotifier
{
    public function succeeded(AiJob $job): void
    {
        $this->send($job, new AiProcessingFinished($job->meeting, true));
    }

    public function failed(AiJob $job, ?string $code): void
    {
        $this->send($job, new AiProcessingFinished($job->meeting, false, AiErrorLabel::for($code)));
    }

    private function send(AiJob $job, AiProcessingFinished $notification): void
    {
        $meeting = $job->meeting;
        $recipients = User::query()
            ->whereIn('id', array_unique(array_filter([$meeting->secretary_user_id, $meeting->created_by])))
            ->where('is_active', true)
            ->get();

        Notification::send($recipients, $notification);
    }
}
