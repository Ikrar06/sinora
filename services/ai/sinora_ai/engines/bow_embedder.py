"""Embedder cadangan tanpa model: kantong kata ber-hash dengan bobot log-frekuensi.

Dipakai tahap `segment` bila embedding nyata (BGE-M3) tidak dipilih, sehingga segmentasi topik
tetap berjalan di CPU tanpa unduhan model. Kata fungsi, partikel logat Makassar, dan kata pengisi
diabaikan agar kemiripan ditentukan kata isi. Mutunya di bawah embedding semantik (sinonim tidak
dikenali); tahap mencatat peringatan saat cadangan ini dipakai.
"""

from __future__ import annotations

import math
import zlib
from collections import Counter
from collections.abc import Sequence

from sinora_ai.textproc.clean import DEFAULT_FUNCTION_WORDS
from sinora_ai.textproc.makassar import ALL_DIALECT_WORDS, FILLERS
from sinora_ai.textproc.text import normalize

STOPWORDS: frozenset[str] = (
    DEFAULT_FUNCTION_WORDS
    | ALL_DIALECT_WORDS
    | FILLERS
    | frozenset(
        {
            "adalah", "akan", "atas", "bagaimana", "bahwa", "banyak", "beberapa", "belum",
            "hanya", "hal", "itu", "kalau", "kami", "kemudian", "lagi", "lebih", "maka", "masing",
            "memang", "nanti", "oke", "para", "saja", "sampai", "sangat", "sebagai", "secara",
            "sedang", "sekali", "semua", "setelah", "sudah", "supaya", "tadi", "tentang", "tetap",
            "tidak", "untuk", "yaitu", "yang", "iya", "ya", "baik", "pak", "bu", "bapak", "ibu",
            "stub", "segmen",
        }
    )
)  # fmt: skip


def content_words(text: str) -> list[str]:
    return [
        w for w in normalize(text).split() if len(w) > 2 and not w.isdigit() and w not in STOPWORDS
    ]


class BowEmbedder:
    name = "bag-of-words"

    def __init__(self, dim: int = 1024) -> None:
        self.dim = dim

    def embed(self, texts: Sequence[str]) -> list[list[float]]:
        out = []
        for text in texts:
            vec = [0.0] * self.dim
            for word, count in Counter(content_words(text)).items():
                vec[zlib.crc32(word.encode()) % self.dim] += 1.0 + math.log(count)
            out.append(vec)
        return out


def keywords(text: str, top: int = 3) -> list[str]:
    """Kata isi paling sering (seri: kemunculan pertama), untuk judul topik tanpa LLM."""
    counts = Counter(content_words(text))
    first: dict[str, int] = {}
    for i, w in enumerate(content_words(text)):
        first.setdefault(w, i)
    return [w for w, _ in sorted(counts.items(), key=lambda kv: (-kv[1], first[kv[0]]))[:top]]
