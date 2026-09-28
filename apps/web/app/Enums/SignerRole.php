<?php

namespace App\Enums;

/**
 * Peran penanda tangan notula (B6.7): notulis wajib, pimpinan opsional.
 */
enum SignerRole: string
{
    case Notulis = 'notulis';
    case Pimpinan = 'pimpinan';
}
