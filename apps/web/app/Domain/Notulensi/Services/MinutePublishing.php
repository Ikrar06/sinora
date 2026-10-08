<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Exceptions\CannotPublishMinute;
use App\Domain\Notulensi\Pdf\NotulaPdfDataFactory;
use App\Domain\Notulensi\Pdf\PdfRenderer;
use App\Domain\Notulensi\Pdf\VerificationCode;
use App\Domain\Notulensi\Schema\ContractSchemas;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\PublishedDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Throwable;

/**
 * Penerbitan PDF notula final (UC-09, KF-15, KF-16, A6.8): nomor dokumen,
 * kode verifikasi bila QR aktif, data PDF yang divalidasi terhadap kontrak,
 * render, SHA-256 berkas, `published_documents`, lalu status Final (KNF-06).
 * Aman dijalankan ulang: notula yang sudah terbit mengembalikan dokumennya.
 */
final class MinutePublishing
{
    public const DISK = 'local';

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly ContractSchemas $schemas,
        private readonly MinuteSigning $signing,
    ) {}

    /**
     * @throws CannotPublishMinute
     */
    public function publish(Minute $minute): PublishedDocument
    {
        $existing = $minute->publishedDocument()->first();
        if ($existing !== null) {
            return $existing;
        }

        $this->assertPublishable($minute, $minute->meeting);

        $documentNo = self::nextDocumentNo();
        $code = config('sinora.verifikasi_qr') ? VerificationCode::unique() : null;
        $publishedAt = now();

        $data = NotulaPdfDataFactory::fromMinute($minute, $documentNo, $code, $publishedAt);
        $errors = $this->schemas->errors('notula_pdf_data.schema.json', json_decode((string) json_encode($data, JSON_THROW_ON_ERROR)));
        if ($errors !== []) {
            throw new CannotPublishMinute('Data PDF tidak sesuai kontrak notula_pdf_data: '.implode('; ', array_slice($errors, 0, 5)));
        }

        $bytes = $this->renderer->render($data);
        $path = 'pdf/'.$minute->meeting_id.'/v'.$minute->version.'.pdf';
        Storage::disk(self::DISK)->put($path, $bytes);

        try {
            return DB::transaction(function () use ($minute, $documentNo, $code, $publishedAt, $path, $bytes): PublishedDocument {
                $meeting = Meeting::query()->lockForUpdate()->findOrFail($minute->meeting_id);
                $locked = Minute::query()->lockForUpdate()->findOrFail($minute->id);

                // Tab atau job lain mungkin sudah menerbitkannya.
                $existing = $locked->publishedDocument()->first();
                if ($existing !== null) {
                    return $existing;
                }
                $this->assertPublishable($locked, $meeting);

                $document = PublishedDocument::query()->create([
                    'minute_id' => $locked->id,
                    'meeting_id' => $meeting->id,
                    'document_no' => $documentNo,
                    'pdf_path' => $path,
                    'sha256' => hash('sha256', $bytes),
                    'verification_code' => $code,
                    'published_at' => $publishedAt,
                ]);
                $locked->update(['status' => MinuteStatus::Final]);
                $meeting->update(['status' => MeetingStatus::Final]);

                activity()->performedOn($meeting)->event('minute_published')
                    ->withProperties([
                        'minute_id' => $locked->id,
                        'version' => $locked->version,
                        'document_no' => $documentNo,
                        'sha256' => $document->sha256,
                        'verification' => $code !== null,
                    ])
                    ->log('Notula final diterbitkan');

                return $document;
            });
        } catch (Throwable $e) {
            // Berkas hanya dibiarkan bila sudah tercatat sebagai dokumen terbit.
            if (! PublishedDocument::query()->where('pdf_path', $path)->exists()) {
                Storage::disk(self::DISK)->delete($path);
            }

            throw $e;
        }
    }

    /**
     * Kegagalan terakhir penerbitan untuk versi yang menunggu terbit, untuk
     * ditampilkan bersama tombol Terbitkan ulang.
     */
    public static function lastFailure(Meeting $meeting): ?string
    {
        $minute = $meeting->currentMinute;
        if ($minute === null || $minute->status !== MinuteStatus::AwaitingSignature) {
            return null;
        }

        $activity = Activity::query()
            ->where('subject_type', $meeting->getMorphClass())
            ->where('subject_id', $meeting->getKey())
            ->whereIn('event', ['minute_publish_failed', 'minute_publish_requested'])
            ->latest('id')
            ->first();

        if ($activity === null || $activity->event !== 'minute_publish_failed' || $activity->getExtraProperty('minute_id') !== $minute->id) {
            return null;
        }

        return (string) $activity->getExtraProperty('message');
    }

    /**
     * @throws CannotPublishMinute
     */
    private function assertPublishable(Minute $minute, Meeting $meeting): void
    {
        if ($minute->status !== MinuteStatus::AwaitingSignature || $meeting->current_minute_id !== $minute->id) {
            throw new CannotPublishMinute('Notula ini tidak sedang menunggu penerbitan.');
        }
        if (! $this->signing->isComplete($minute, $meeting)) {
            throw new CannotPublishMinute('Tanda tangan notula belum lengkap.');
        }
    }

    /**
     * Nomor dokumen berurutan "NTL-000001". Bentrok antara dua penerbitan
     * bersamaan ditolak indeks unik `document_no` dan dicoba ulang oleh job.
     */
    private static function nextDocumentNo(): string
    {
        $last = PublishedDocument::query()->where('document_no', 'like', 'NTL-%')->max('document_no');
        $next = is_string($last) ? ((int) substr($last, 4)) + 1 : 1;

        return 'NTL-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
