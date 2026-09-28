<?php

namespace App\Enums;

/**
 * Status versi notula (B6.7). Notula `final` tidak boleh diubah; perubahan
 * membuat versi baru (KNF-06).
 */
enum MinuteStatus: string
{
    case Draft = 'draft';
    case AwaitingSignature = 'awaiting_signature';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::AwaitingSignature => 'Menunggu tanda tangan',
            self::Final => 'Final',
        };
    }
}
