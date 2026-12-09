<?php

namespace App\Domain\Notulensi\Formatters;

use App\Models\Meeting;
use App\Models\MinuteItem;
use App\Models\PublishedDocument;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Isi respons API rapat (KF-17): daftar `GET /api/v1/meetings` dan detail
 * `GET /api/v1/meetings/{id}`. Nama kolom rapat sama dengan formulir SIGAP
 * dan dengan respons notula, agar sistem pemanggil cukup memetakan sekali.
 */
final class ApiMeetingPayload
{
    /**
     * Relasi yang dibutuhkan `summary()` dan `detail()`, untuk eager loading.
     *
     * @return array<int|string, mixed>
     */
    public static function relations(): array
    {
        return [
            'secretary:id,name',
            'currentMinute:id,version',
            'publishedDocuments' => fn ($query) => $query->latest('published_at')->latest('id')->with('minute:id,version'),
        ];
    }

    /**
     * Ringkasan satu rapat untuk daftar.
     *
     * Butuh relasi `secretary` dan `publishedDocuments` (urut terbaru dulu), serta atribut
     * `minutes_max_updated_at` bila ada.
     *
     * @return array<string, mixed>
     */
    public static function summary(Meeting $meeting, bool $minutesAvailable): array
    {
        /** @var PublishedDocument|null $latest */
        $latest = $meeting->publishedDocuments->first();

        return [
            'meeting_id' => $meeting->id,
            'referensi_eksternal' => $meeting->external_ref,
            'status' => $meeting->status->value,
            'status_label' => $meeting->status->label(),
            'rapat' => self::meetingFields($meeting),
            'notula' => [
                'tersedia' => $minutesAvailable,
                'versi' => $meeting->currentMinute?->version,
                'terbit_terakhir' => $latest !== null ? self::published($latest) : null,
            ],
            'dibuat_pada' => self::iso($meeting->created_at),
            'diperbarui_pada' => self::iso(self::lastChange($meeting)),
            'tautan' => self::links($meeting, $minutesAvailable, $latest !== null),
        ];
    }

    /**
     * Detail rapat: ringkasan ditambah peserta, agenda, dan riwayat terbit.
     *
     * @return array<string, mixed>
     */
    public static function detail(Meeting $meeting, bool $minutesAvailable): array
    {
        $payload = self::summary($meeting, $minutesAvailable);
        $payload['rapat']['peserta'] = array_values($meeting->participants ?? []);
        $payload['rapat']['agenda'] = $meeting->agenda;
        $payload['notula']['riwayat_terbit'] = $meeting->publishedDocuments
            ->map(fn (PublishedDocument $document): array => self::published($document))
            ->values()
            ->all();

        return $payload;
    }

    /**
     * Kolom rapat dengan nama formulir SIGAP, ditambah tanggal dan jam yang mudah diolah mesin.
     *
     * @return array<string, mixed>
     */
    public static function meetingFields(Meeting $meeting): array
    {
        return [
            'nama_acara' => $meeting->title,
            'tanggal' => $meeting->date->toDateString(),
            'hari_tanggal' => MeetingTimeFormatter::hariTanggal($meeting->date),
            'waktu_mulai' => substr($meeting->start_time, 0, 5),
            'waktu_pelaksanaan' => MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label),
            'tempat' => filled($meeting->location) ? $meeting->location : null,
            'pimpinan_rapat' => $meeting->chair_name,
            'nama_notulis' => $meeting->secretary->name,
            'keterangan_ringkas_peserta' => $meeting->participants_summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function published(PublishedDocument $document): array
    {
        return [
            'versi' => $document->minute->version,
            'nomor_dokumen' => $document->document_no,
            'diterbitkan_pada' => self::iso($document->published_at),
            'sha256' => $document->sha256,
            'kode_verifikasi' => $document->verification_code,
            'url_verifikasi' => $document->verification_code !== null ? route('verify.show', ['code' => $document->verification_code]) : null,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public static function links(Meeting $meeting, bool $minutesAvailable, bool $published): array
    {
        return [
            'detail' => route('api.v1.meetings.show', $meeting),
            'notula' => $minutesAvailable ? route('api.v1.meetings.minutes', $meeting) : null,
            'dokumen' => $published ? route('api.v1.meetings.document', $meeting) : null,
        ];
    }

    /**
     * Perubahan terakhir pada rapat, notulanya, atau dokumen terbitnya; dipakai untuk sinkronisasi
     * berkala dengan `diperbarui_sejak`.
     */
    public static function lastChange(Meeting $meeting): ?CarbonInterface
    {
        $times = array_filter([
            $meeting->updated_at,
            self::carbon($meeting->getAttribute('minutes_max_updated_at')),
            $meeting->publishedDocuments->first()?->published_at,
        ]);

        return $times === [] ? null : max($times);
    }

    /**
     * ID rapat yang notulanya bisa diambil lewat `GET .../minutes`: sudah pernah terbit, atau notula
     * aktifnya tidak punya bagian bertanda yang belum dikonfirmasi (aturan yang sama dengan Salin Teks).
     * Satu kueri untuk seluruh daftar.
     *
     * @param  iterable<Meeting>  $meetings
     * @return array<string, true>
     */
    public static function availableMeetingIds(iterable $meetings): array
    {
        $minuteIds = [];
        foreach ($meetings as $meeting) {
            if ($meeting->current_minute_id !== null) {
                $minuteIds[$meeting->current_minute_id] = $meeting->id;
            }
        }
        $blocked = $minuteIds === [] ? [] : MinuteItem::query()
            ->whereIn('minute_id', array_keys($minuteIds))
            ->where('flagged', true)
            ->whereNull('confirmed_at')
            ->distinct()
            ->pluck('minute_id')
            ->flip()
            ->all();

        $available = [];
        foreach ($meetings as $meeting) {
            $published = $meeting->publishedDocuments->isNotEmpty();
            $readyDraft = $meeting->current_minute_id !== null && ! isset($blocked[$meeting->current_minute_id]);
            if ($published || $readyDraft) {
                $available[$meeting->id] = true;
            }
        }

        return $available;
    }

    public static function iso(?CarbonInterface $time): ?string
    {
        return $time?->copy()->timezone(MeetingTimeFormatter::TIMEZONE)->toIso8601String();
    }

    private static function carbon(mixed $value): ?CarbonInterface
    {
        return $value === null ? null : Carbon::parse((string) $value, 'UTC');
    }
}
