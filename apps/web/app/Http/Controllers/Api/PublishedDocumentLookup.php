<?php

namespace App\Http\Controllers\Api;

use App\Models\Meeting;
use App\Models\PublishedDocument;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dokumen terbit rapat: terakhir, atau versi tertentu (`?versi=n` di API notula dan PDF).
 */
final class PublishedDocumentLookup
{
    public static function find(Meeting $meeting, ?int $version): ?PublishedDocument
    {
        return $meeting->publishedDocuments()
            ->with('minute')
            ->when($version !== null, fn (Builder $q) => $q->whereHas('minute', fn (Builder $m) => $m->where('version', $version)))
            ->latest('published_at')
            ->latest('id')
            ->first();
    }
}
