<?php

namespace App\Http\Controllers;

use App\Domain\Notulensi\Services\MinutePublishing;
use App\Models\Meeting;
use App\Models\PublishedDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduh PDF notula final (UC-09 langkah 5), hanya lewat signed URL 15 menit
 * (KNF-04) untuk pengguna yang boleh melihat rapatnya. Tanpa nomor dokumen,
 * yang diunduh dokumen terbit terakhir; dokumen dari versi sebelum revisi
 * (KNF-06) tetap bisa diunduh lewat nomornya.
 */
class MeetingDocumentController extends Controller
{
    public const TTL_MINUTES = 15;

    public static function urlFor(Meeting $meeting, ?PublishedDocument $document = null): string
    {
        return URL::temporarySignedRoute(
            'meetings.document',
            now()->addMinutes(self::TTL_MINUTES),
            ['meeting' => $meeting->id] + ($document !== null ? ['dokumen' => $document->id] : []),
        );
    }

    /**
     * Dokumen notula aktif bila notula itu final.
     */
    public static function documentFor(Meeting $meeting): ?PublishedDocument
    {
        $minute = $meeting->currentMinute;

        return $minute?->isFinal() ? $minute->publishedDocument : null;
    }

    public function __invoke(Meeting $meeting, ?string $dokumen = null): StreamedResponse
    {
        Gate::authorize('view', $meeting);

        $documents = $meeting->publishedDocuments();
        $document = $dokumen === null ? $documents->latest('id')->first() : $documents->whereKey((int) $dokumen)->first();
        $disk = Storage::disk(MinutePublishing::DISK);
        abort_unless($document !== null && $disk->exists($document->pdf_path), 404);

        return $disk->download($document->pdf_path, 'Notula-'.$document->document_no.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
