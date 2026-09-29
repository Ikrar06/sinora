<?php

namespace App\Domain\Notulensi\Formatters;

/**
 * Teks Jalannya Rapat untuk kolom "Catatan Notulensi / Jalannya Rapat" di
 * SIGAP (KF-24, A6.5): teks polos tanpa Markdown atau HTML, satu paragraf per
 * baris dengan nomor "1. ...", label pembicara diganti nama, dan spasi
 * dirapikan. Bentuk tanpa nomor (paragraf dipisah baris kosong) disiapkan
 * karena format akhir baru dipastikan lewat uji tempel mitra (IS-14).
 */
final class SigapTextFormatter
{
    /**
     * @param  iterable<string>  $paragraphs  paragraf sesuai urutan tampil
     */
    public static function format(iterable $paragraphs, ?SpeakerNames $speakers = null, bool $numbered = true): string
    {
        $speakers ??= new SpeakerNames;
        $lines = [];

        foreach ($paragraphs as $paragraph) {
            // \h dan \v mencakup spasi tak terputus (U+00A0) yang sering terbawa dari salin-tempel.
            $text = trim(preg_replace('/[\h\v]+/u', ' ', $speakers->replaceIn($paragraph)) ?? $paragraph);

            if ($text !== '') {
                $lines[] = $numbered ? (count($lines) + 1).'. '.$text : $text;
            }
        }

        return implode($numbered ? "\n" : "\n\n", $lines);
    }
}
