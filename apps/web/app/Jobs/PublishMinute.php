<?php

namespace App\Jobs;

use App\Domain\Notulensi\Exceptions\CannotPublishMinute;
use App\Domain\Notulensi\Services\MinutePublishing;
use App\Enums\MinuteStatus;
use App\Models\Minute;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menerbitkan PDF notula setelah tanda tangan lengkap (UC-09). Galat dicoba
 * ulang paling banyak tiga kali; setelah itu kegagalan dicatat agar notulis
 * dapat menerbitkan ulang dari halaman tanda tangan.
 */
class PublishMinute implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $minuteId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(MinutePublishing $publishing): void
    {
        $minute = Minute::query()->find($this->minuteId);
        if (! $minute instanceof Minute || $minute->status === MinuteStatus::Final) {
            return;
        }

        try {
            $publishing->publish($minute);
        } catch (CannotPublishMinute $e) {
            // Pengajuan ditarik atau revisi diminta sebelum job berjalan: tidak ada yang diterbitkan.
            if ($minute->refresh()->status !== MinuteStatus::AwaitingSignature) {
                return;
            }

            // Data tidak sesuai kontrak tidak akan pulih dengan dicoba ulang.
            $this->fail($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        $minute = Minute::query()->find($this->minuteId);
        if (! $minute instanceof Minute || $minute->status !== MinuteStatus::AwaitingSignature) {
            return;
        }

        Log::error('Penerbitan PDF notula gagal.', ['minute_id' => $minute->id, 'exception' => $e]);

        activity()->performedOn($minute->meeting)->event('minute_publish_failed')
            ->withProperties([
                'minute_id' => $minute->id,
                'version' => $minute->version,
                'message' => $e instanceof CannotPublishMinute
                    ? $e->getMessage()
                    : 'PDF notula gagal dibentuk karena galat internal.',
            ])
            ->log('Penerbitan PDF notula gagal');
    }
}
