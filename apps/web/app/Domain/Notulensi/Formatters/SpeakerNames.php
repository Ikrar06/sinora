<?php

namespace App\Domain\Notulensi\Formatters;

use App\Models\Speaker;

/**
 * Nama tampilan untuk label pembicara `SPK_n` (A6.4, KF-09). Di narasi dan
 * Salin Teks, pembicara yang dipetakan disebut dengan jabatannya bila diisi,
 * selain itu dengan namanya (gaya notula dinas); di transkrip ditampilkan
 * "Nama (Jabatan)". Label yang belum dipetakan menjadi "Pembicara n", dan
 * label yang digabungkan ke pembicara lain mengikuti pembicara tujuan. Teks
 * tersimpan tetap memuat label; penggantian hanya untuk tampilan.
 */
final class SpeakerNames
{
    /**
     * @param  array<string, string>  $names  label → sebutan di narasi
     * @param  array<string, string>  $fullNames  label → "Nama (Jabatan)"
     * @param  array<string, string>  $aliases  label yang digabung → label tujuan
     */
    public function __construct(
        private readonly array $names = [],
        private readonly array $fullNames = [],
        private readonly array $aliases = [],
    ) {}

    /**
     * @param  iterable<Speaker>  $speakers  semua pembicara satu rapat
     */
    public static function fromSpeakers(iterable $speakers): self
    {
        $names = [];
        $fullNames = [];
        $labelsById = [];
        $mergedInto = [];

        foreach ($speakers as $speaker) {
            $labelsById[$speaker->id] = $speaker->label;

            if ($speaker->merged_into_id !== null) {
                $mergedInto[$speaker->label] = $speaker->merged_into_id;
            }

            $name = trim((string) $speaker->name);
            $title = trim((string) $speaker->title);

            if ($name !== '') {
                $names[$speaker->label] = $title !== '' ? $title : $name;
                $fullNames[$speaker->label] = $title !== '' ? $name.' ('.$title.')' : $name;
            }
        }

        $aliases = [];
        foreach ($mergedInto as $label => $targetId) {
            if (isset($labelsById[$targetId])) {
                $aliases[$label] = $labelsById[$targetId];
            }
        }

        return new self($names, $fullNames, $aliases);
    }

    /**
     * Sebutan pembicara di narasi: jabatan, nama, atau "Pembicara n".
     */
    public function nameFor(?string $label): string
    {
        if ($label === null) {
            return 'Pembicara tidak dikenali';
        }

        $label = $this->resolve($label);

        return $this->names[$label] ?? self::fallback($label);
    }

    /**
     * Nama lengkap untuk transkrip dan halaman pemetaan: "Nama (Jabatan)".
     */
    public function fullNameFor(?string $label): string
    {
        if ($label === null) {
            return 'Pembicara tidak dikenali';
        }

        $label = $this->resolve($label);

        return $this->fullNames[$label] ?? self::fallback($label);
    }

    /**
     * Mengganti setiap label utuh; `SPK_1` tidak mengenai bagian dari `SPK_10`.
     */
    public function replaceIn(string $text): string
    {
        return preg_replace_callback('/\bSPK_\d+\b/', fn (array $match): string => $this->nameFor($match[0]), $text) ?? $text;
    }

    /**
     * Mengikuti rantai penggabungan; berhenti bila menemukan putaran.
     */
    private function resolve(string $label): string
    {
        $seen = [];

        while (isset($this->aliases[$label]) && ! isset($seen[$label])) {
            $seen[$label] = true;
            $label = $this->aliases[$label];
        }

        return $label;
    }

    private static function fallback(string $label): string
    {
        return preg_match('/^SPK_(\d+)$/', $label, $match) === 1 ? 'Pembicara '.$match[1] : $label;
    }
}
