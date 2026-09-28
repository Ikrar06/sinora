<?php

namespace App\Enums;

/**
 * Status rapat (ROLE_A_WEB.md B6.7). Nilai string sama dengan enum kolom
 * `meetings.status`.
 */
enum MeetingStatus: string
{
    case Scheduled = 'scheduled';
    case Recording = 'recording';
    case Processing = 'processing';
    case Failed = 'failed';
    case DraftReady = 'draft_ready';
    case AwaitingSignature = 'awaiting_signature';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Terjadwal',
            self::Recording => 'Merekam',
            self::Processing => 'Diproses',
            self::Failed => 'Gagal',
            self::DraftReady => 'Draf siap',
            self::AwaitingSignature => 'Menunggu tanda tangan',
            self::Final => 'Final',
        };
    }
}
