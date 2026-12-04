<?php

namespace App\Domain\Notulensi\Formatters;

/**
 * Perbedaan dua teks per kata (KF-12, pembanding versi). Spasi ikut menjadi
 * token agar teks tersusun kembali persis. Memakai LCS; untuk teks yang sangat
 * panjang perbandingan jatuh ke "seluruh teks lama dihapus, teks baru
 * ditambah" supaya tetap ringan di shared hosting.
 */
final class WordDiff
{
    /** Batas sel tabel LCS (sekitar 1.200 × 1.200 token). */
    private const MAX_CELLS = 1_500_000;

    /**
     * @return list<array{op: 'same'|'del'|'ins', text: string}>
     */
    public static function between(string $old, string $new): array
    {
        if ($old === $new) {
            return $old === '' ? [] : [['op' => 'same', 'text' => $old]];
        }

        $a = self::tokens($old);
        $b = self::tokens($new);
        $n = count($a);
        $m = count($b);

        if ($n * $m > self::MAX_CELLS) {
            return self::merge([['op' => 'del', 'text' => $old], ['op' => 'ins', 'text' => $new]]);
        }

        // Panjang LCS dari akhir: $len[$i][$j] untuk a[i..] dan b[j..].
        $len = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $len[$i][$j] = $a[$i] === $b[$j]
                    ? $len[$i + 1][$j + 1] + 1
                    : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }

        $out = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['op' => 'same', 'text' => $a[$i]];
                $i++;
                $j++;
            } elseif ($len[$i + 1][$j] >= $len[$i][$j + 1]) {
                $out[] = ['op' => 'del', 'text' => $a[$i++]];
            } else {
                $out[] = ['op' => 'ins', 'text' => $b[$j++]];
            }
        }
        while ($i < $n) {
            $out[] = ['op' => 'del', 'text' => $a[$i++]];
        }
        while ($j < $m) {
            $out[] = ['op' => 'ins', 'text' => $b[$j++]];
        }

        return self::merge($out);
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $text): array
    {
        return preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Menggabungkan potongan berurutan dengan operasi sama. Spasi tunggal di
     * antara dua perubahan sejenis ikut perubahan agar sorotan tidak terputus.
     *
     * @param  list<array{op: 'same'|'del'|'ins', text: string}>  $parts
     * @return list<array{op: 'same'|'del'|'ins', text: string}>
     */
    private static function merge(array $parts): array
    {
        $out = [];
        foreach ($parts as $part) {
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['op'] === $part['op']) {
                $out[$last]['text'] .= $part['text'];
            } else {
                $out[] = $part;
            }
        }

        return array_values(array_filter($out, fn (array $p): bool => $p['text'] !== ''));
    }
}
