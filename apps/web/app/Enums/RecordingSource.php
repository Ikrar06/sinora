<?php

namespace App\Enums;

/**
 * Asal rekaman: perekaman di peramban atau unggah berkas.
 */
enum RecordingSource: string
{
    case Live = 'live';
    case Upload = 'upload';
}
