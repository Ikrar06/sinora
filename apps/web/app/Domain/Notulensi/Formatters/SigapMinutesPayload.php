<?php

namespace App\Domain\Notulensi\Formatters;

use App\Models\Meeting;
use App\Models\Minute;
use App\Models\PublishedDocument;

/**
 * Isi respons API baca-saja KF-17 (ROLE_A_WEB.md A6.10): metadata rapat
 * dengan nama field formulir SIGAP dan Jalannya Rapat sebagai teks bernomor
 * (sama persis dengan Salin Teks, KF-24) serta larik paragraf.
 */
final class SigapMinutesPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function build(Meeting $meeting, Minute $minute, ?PublishedDocument $document): array
    {
        $speakers = SpeakerNames::fromSpeakers($meeting->speakers);
        $paragraphs = [];
        foreach ($minute->narrative()->pluck('text') as $text) {
            $line = SigapTextFormatter::format([$text], $speakers, numbered: false);
            if ($line !== '') {
                $paragraphs[] = $line;
            }
        }

        return [
            'meeting_id' => $meeting->id,
            'status' => $minute->status->value,
            'versi' => $minute->version,
            'nomor_dokumen' => $document?->document_no,
            'diterbitkan_pada' => $document?->published_at->timezone(MeetingTimeFormatter::TIMEZONE)->toIso8601String(),
            'rapat' => [
                'nama_acara' => $meeting->title,
                'hari_tanggal' => MeetingTimeFormatter::hariTanggal($meeting->date),
                'waktu_pelaksanaan' => MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label),
                'tempat' => filled($meeting->location) ? $meeting->location : null,
                'pimpinan_rapat' => $meeting->chair_name,
                'nama_notulis' => $meeting->secretary->name,
                'keterangan_ringkas_peserta' => $meeting->participants_summary,
            ],
            'jalannya_rapat' => [
                'teks' => SigapTextFormatter::format($paragraphs),
                'paragraf' => $paragraphs,
            ],
        ];
    }
}
