"""Antarmuka kecil untuk skor kemiripan string (0 sampai 100).

Implementasi bawaan memakai `difflib` (pustaka standar). Semua pemanggil di `textproc` menerima
parameter `scorer: Scorer | None`, sehingga nanti cukup menyediakan implementasi berbasis
rapidfuzz tanpa mengubah pemanggil:

    from rapidfuzz import fuzz

    class RapidfuzzScorer:
        def ratio(self, a: str, b: str) -> float:
            return fuzz.ratio(a, b)

        def partial_ratio(self, a: str, b: str) -> float:
            return fuzz.partial_ratio(a, b)

Catatan: `difflib.SequenceMatcher.ratio` memakai Ratcliff/Obershelp, sedikit berbeda dari jarak
Indel rapidfuzz. Skornya sama untuk string identik atau tanpa kesamaan dan berdekatan untuk salah
ketik kecil, tetapi ambang perlu dicek ulang saat mengganti implementasi.
"""

from __future__ import annotations

from difflib import SequenceMatcher
from typing import Protocol


class Scorer(Protocol):
    def ratio(self, a: str, b: str) -> float:
        """Kemiripan dua string utuh, 0 sampai 100."""
        ...

    def partial_ratio(self, a: str, b: str) -> float:
        """Kemiripan terbaik string terpendek terhadap potongan string yang lebih panjang."""
        ...


class DifflibScorer:
    """Implementasi `Scorer` dengan `difflib`, meniru semantik `rapidfuzz.fuzz`."""

    def ratio(self, a: str, b: str) -> float:
        if not a and not b:
            return 100.0
        if not a or not b:
            return 0.0
        return SequenceMatcher(None, a, b, autojunk=False).ratio() * 100.0

    def partial_ratio(self, a: str, b: str) -> float:
        short, long = (a, b) if len(a) <= len(b) else (b, a)
        if not short:
            return 100.0 if not long else 0.0
        if short in long:
            return 100.0
        n = len(short)
        # SequenceMatcher menyimpan cache untuk seq2, jadi `short` dipasang sekali sebagai seq2.
        matcher = SequenceMatcher(None, autojunk=False)
        matcher.set_seq2(short)
        best = 0.0
        # Jendela selebar `short` di setiap posisi, ditambah jendela yang terpotong di kedua tepi
        # (seperti rapidfuzz) agar kutipan yang menempel di awal atau akhir teks tetap tercakup.
        windows = [long[i : i + n] for i in range(len(long) - n + 1)]
        windows += [long[:k] for k in range(1, n)] + [long[-k:] for k in range(1, n)]
        for window in windows:
            matcher.set_seq1(window)
            if matcher.real_quick_ratio() * 100.0 <= best:
                continue
            if matcher.quick_ratio() * 100.0 <= best:
                continue
            best = max(best, matcher.ratio() * 100.0)
        return best


DEFAULT_SCORER: Scorer = DifflibScorer()


def resolve_scorer(scorer: Scorer | None) -> Scorer:
    return DEFAULT_SCORER if scorer is None else scorer
