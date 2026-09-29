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
            // Istilah SRS UC-02: rapat baru "berstatus Dijadwalkan".
            self::Scheduled => 'Dijadwalkan',
            self::Recording => 'Merekam',
            self::Processing => 'Diproses',
            self::Failed => 'Gagal',
            self::DraftReady => 'Draf siap',
            self::AwaitingSignature => 'Menunggu tanda tangan',
            self::Final => 'Final',
        };
    }

    /**
     * Warna lencana status (`flux:badge`).
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::Scheduled => 'zinc',
            self::Recording, self::Failed => 'red',
            self::Processing => 'amber',
            self::DraftReady => 'sky',
            self::AwaitingSignature => 'violet',
            self::Final => 'green',
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Final;
    }
}
