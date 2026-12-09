<?php

namespace App\Domain\Notulensi\Formatters;

use App\Enums\MinuteSection;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\MinuteItem;
use App\Models\PublishedDocument;

/**
 * Isi respons API baca-saja KF-17 (ROLE_A_WEB.md A6.10): metadata rapat
 * dengan nama field formulir SIGAP dan Jalannya Rapat sebagai teks bernomor
 * (sama persis dengan Salin Teks, KF-24) serta larik paragraf, ditambah
 * rincian (pokok pembahasan, keputusan, tindak lanjut, dan lainnya) dan data
 * verifikasi dokumen terbit. Kolom baru hanya ditambahkan, tidak diubah.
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
            'rincian' => self::details($minute, $speakers),
            'verifikasi' => $document?->verification_code !== null ? [
                'kode' => $document->verification_code,
                'url' => route('verify.show', ['code' => $document->verification_code]),
                'sha256' => $document->sha256,
            ] : null,
        ];
    }

    /**
     * Butir rincian per bagian, urut seperti di notula. Bagian tanpa butir tidak dikirim.
     *
     * @return list<array{bagian: string, judul: string, butir: list<array{teks: string, topik: string|null, penanggung_jawab: string|null, tenggat: string|null}>}>
     */
    private static function details(Minute $minute, SpeakerNames $speakers): array
    {
        $items = $minute->items()
            ->where('section', '!=', MinuteSection::JalannyaRapat->value)
            ->with('topic:id,title')
            ->orderBy('position')
            ->get()
            ->groupBy(fn (MinuteItem $item): string => $item->section->value);

        $sections = [];
        foreach (MinuteSection::cases() as $section) {
            $group = $items->get($section->value);
            if ($section === MinuteSection::JalannyaRapat || $group === null) {
                continue;
            }
            $butir = [];
            foreach ($group as $item) {
                $text = SigapTextFormatter::format([$item->text], $speakers, numbered: false);
                if ($text === '') {
                    continue;
                }
                $butir[] = [
                    'teks' => $text,
                    'topik' => $item->topic?->title,
                    'penanggung_jawab' => $item->assignee,
                    'tenggat' => $item->due_date?->toDateString(),
                ];
            }
            if ($butir !== []) {
                $sections[] = ['bagian' => $section->value, 'judul' => $section->label(), 'butir' => $butir];
            }
        }

        return $sections;
    }
}
