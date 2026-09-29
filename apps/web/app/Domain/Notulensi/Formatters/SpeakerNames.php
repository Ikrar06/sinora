<?php

namespace App\Domain\Notulensi\Formatters;

use App\Models\Speaker;

/**
 * Nama tampilan untuk label pembicara `SPK_n` (A6.4): nama hasil pemetaan
 * notulis (KF-09) atau "Pembicara n" bila belum dipetakan. Teks tersimpan
 * tetap memuat label; penggantian hanya untuk tampilan dan Salin Teks.
 */
final class SpeakerNames
{
    /**
     * @param  array<string, string>  $names  label `SPK_n` → nama
     */
    public function __construct(private readonly array $names = []) {}

    /**
     * @param  iterable<Speaker>  $speakers
     */
    public static function fromSpeakers(iterable $speakers): self
    {
        $names = [];

        foreach ($speakers as $speaker) {
            $name = trim((string) $speaker->name);

            if ($name !== '') {
                $names[$speaker->label] = $name;
            }
        }

        return new self($names);
    }

    public function nameFor(?string $label): string
    {
        if ($label === null) {
            return 'Pembicara tidak dikenali';
        }

        return $this->names[$label]
            ?? (preg_match('/^SPK_(\d+)$/', $label, $match) === 1 ? 'Pembicara '.$match[1] : $label);
    }

    /**
     * Mengganti setiap label utuh; `SPK_1` tidak mengenai bagian dari `SPK_10`.
     */
    public function replaceIn(string $text): string
    {
        return preg_replace_callback('/\bSPK_\d+\b/', fn (array $match): string => $this->nameFor($match[0]), $text) ?? $text;
    }
}
