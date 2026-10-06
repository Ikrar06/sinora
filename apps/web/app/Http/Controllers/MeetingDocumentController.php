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
 * (KNF-04) untuk pengguna yang boleh melihat rapatnya.
 */
class MeetingDocumentController extends Controller
{
    public const TTL_MINUTES = 15;

    public static function urlFor(Meeting $meeting): string
    {
        return URL::temporarySignedRoute('meetings.document', now()->addMinutes(self::TTL_MINUTES), ['meeting' => $meeting->id]);
    }

    public static function documentFor(Meeting $meeting): ?PublishedDocument
    {
        $minute = $meeting->currentMinute;

        return $minute?->isFinal() ? $minute->publishedDocument : null;
    }

    public function __invoke(Meeting $meeting): StreamedResponse
    {
        Gate::authorize('view', $meeting);

        $document = self::documentFor($meeting);
        $disk = Storage::disk(MinutePublishing::DISK);
        abort_unless($document !== null && $disk->exists($document->pdf_path), 404);

        return $disk->download($document->pdf_path, 'Notula-'.$document->document_no.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
