<?php

namespace App\Enums;

/**
 * Status unggahan di layanan AI, cermin `UploadStatus.status` di kontrak
 * (`contracts/schemas/upload_status.schema.json`, B6.7).
 */
enum UploadStatus: string
{
    case Receiving = 'receiving';
    case Ready = 'ready';
    case Failed = 'failed';
    case Deleted = 'deleted';
}
