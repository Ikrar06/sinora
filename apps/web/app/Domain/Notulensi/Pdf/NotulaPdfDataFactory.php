<?php

namespace App\Domain\Notulensi\Pdf;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\MinuteSigning;
use App\Domain\Notulensi\Signing\SignatureImage;
use App\Enums\MinuteSection;
use App\Models\Minute;
use App\Models\MinuteItem;
use App\Models\Signature;
use App\Support\Settings;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Data PDF notula dari versi yang ditandatangani (A6.8 langkah 2, kontrak
 * `notula_pdf_data`): kop dan logo dari pengaturan admin, bagian A dari data
 * rapat, jalannya rapat tanpa nomor dengan label `SPK_n` diganti sebutan
 * pembicara, tindak lanjut, tanda tangan sebagai data URI, dan QR bila
 * verifikasi aktif.
 */
final class NotulaPdfDataFactory
{
    /**
     * @param  string|null  $verificationCode  null bila verifikasi QR tidak aktif
     */
    public static function fromMinute(Minute $minute, string $documentNo, ?string $verificationCode, DateTimeInterface $printedAt): NotulaPdfData
    {
        $meeting = $minute->meeting;
        $speakers = SpeakerNames::fromSpeakers($meeting->speakers);
        $items = $minute->items()->get();

        $paragraphs = $items
            ->filter(fn (MinuteItem $item): bool => $item->section === MinuteSection::JalannyaRapat)
            ->map(fn (MinuteItem $item): string => self::clean($speakers->replaceIn($item->text)))
            ->filter(fn (string $text): bool => $text !== '')
            ->values()
            ->all();

        $followUps = $items
            ->filter(fn (MinuteItem $item): bool => $item->section === MinuteSection::TindakLanjut)
            ->map(fn (MinuteItem $item): array => [
                'teks' => self::clean($speakers->replaceIn($item->text)),
                'penanggung_jawab' => $item->assignee !== null ? $speakers->replaceIn($item->assignee) : null,
                'tenggat' => $item->due_date !== null ? self::tanggal($item->due_date) : null,
            ])
            ->values()
            ->all();

        $signatures = $minute->signatures()->with('user')->get()->keyBy(fn (Signature $s): string => $s->role->value);
        $signatureBlocks = [];
        foreach (MinuteSigning::requiredRoles($meeting) as $role) {
            $signature = $signatures->get($role->value);
            if ($signature === null) {
                throw new RuntimeException("Tanda tangan {$role->value} untuk notula {$minute->id} belum ada.");
            }

            $signatureBlocks[] = [
                'peran' => $role->value,
                'label' => $role->documentLabel(),
                'nama' => $signature->user->name,
                'jabatan' => self::nullIfBlank($signature->user->jabatan),
                'nip' => self::nullIfBlank($signature->user->nip),
                'gambar_data_uri' => SignatureImage::fromBytes((string) Storage::disk(MinuteSigning::DISK)->get($signature->image_path))->dataUri(),
                'waktu' => MeetingTimeFormatter::stempel($signature->signed_at),
            ];
        }

        $verification = null;
        if ($verificationCode !== null) {
            $url = rtrim((string) config('app.url'), '/').'/v/'.$verificationCode;
            $verification = [
                'kode' => $verificationCode,
                'url' => $url,
                'qr_png_data_uri' => QrCode::pngDataUri($url),
            ];
        }

        $printed = Carbon::instance($printedAt)->setTimezone(MeetingTimeFormatter::TIMEZONE);

        return new NotulaPdfData(
            instansi: [
                'nama' => (string) Settings::get('instansi.nama', ''),
                'alamat' => (string) Settings::get('instansi.alamat', ''),
                'kop_baris' => array_values(array_map('strval', (array) Settings::get('instansi.kop_baris', []))),
                'logo_kiri_data_uri' => self::logo(Settings::get('instansi.logo_kiri_path')),
                'logo_kanan_data_uri' => self::logo(Settings::get('instansi.logo_kanan_path')),
            ],
            rapat: [
                'judul' => $meeting->title,
                'hari_tanggal' => MeetingTimeFormatter::hariTanggal($meeting->date),
                'waktu' => MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label),
                'tempat' => $meeting->location,
                'pimpinan' => self::nullIfBlank($meeting->chair_name),
                'peserta' => self::nullIfBlank($meeting->participants_summary),
                'notulis' => $meeting->secretary->name,
            ],
            jalannya_rapat: $paragraphs,
            tindak_lanjut: $followUps === [] ? null : $followUps,
            tanda_tangan: $signatureBlocks,
            tempat_tanggal_ttd: config('sinora.kota_ttd').', '.self::tanggal($printed),
            verifikasi: $verification,
            meta: [
                'id_dokumen' => $documentNo,
                'versi' => $minute->version,
                'dicetak_pada' => $printed->format('d/m/Y H.i').' '.MeetingTimeFormatter::ZONE,
                'halaman_total' => null,
            ],
        );
    }

    /**
     * "25 September 2026" (tanpa nama hari, seperti contoh kontrak).
     */
    private static function tanggal(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->locale('id')->translatedFormat('j F Y');
    }

    private static function logo(mixed $path): ?string
    {
        $disk = Storage::disk('local');
        if (! is_string($path) || $path === '' || ! $disk->exists($path)) {
            return null;
        }

        $mime = $disk->mimeType($path);
        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) $disk->get($path));
    }

    private static function clean(string $text): string
    {
        return trim((string) preg_replace('/[ \t]+/u', ' ', $text));
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
