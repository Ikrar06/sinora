<?php

namespace App\Enums;

/**
 * Peran penanda tangan notula (B6.7): notulis wajib, pimpinan opsional.
 */
enum SignerRole: string
{
    case Notulis = 'notulis';
    case Pimpinan = 'pimpinan';

    public function label(): string
    {
        return match ($this) {
            self::Notulis => 'notulis',
            self::Pimpinan => 'pimpinan rapat',
        };
    }

    /**
     * Label di bawah tanda tangan pada notula (kontrak `tanda_tangan[].label`).
     */
    public function documentLabel(): string
    {
        return match ($this) {
            self::Notulis => 'Notulis Kegiatan,',
            self::Pimpinan => 'Pimpinan Rapat,',
        };
    }
}
