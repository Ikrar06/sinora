"""Penanda kata yang kurang yakin dari ASR (`segments[].low_confidence`, kontrak 2.2).

ASR memberi probabilitas per kata; kata dengan probabilitas di bawah ambang dicari berurutan di
teks segmen dan dikembalikan sebagai rentang karakter `(start, end, score)` pada `text_raw`:
indeks code point Unicode, `start` inklusif dan `end` eksklusif, urut naik dan tidak bertumpuk.
Tanda baca di tepi kata tidak ikut disorot. Kata yang tidak ditemukan di teks (misalnya teks
potongan sudah disaring) dilewati, jadi rentang selalu menunjuk teks yang ada. Tanpa model.
"""

from __future__ import annotations

import re
from collections.abc import Iterable
from dataclasses import dataclass

Span = tuple[int, int, float]

_EDGE = " \t\n\r.,;:!?\"'()[]{}«»\u201c\u201d\u2018\u2019\u2026-\u2013\u2014"


@dataclass(frozen=True)
class WordScore:
    text: str
    probability: float


def low_confidence_spans(
    text: str, words: Iterable[WordScore], threshold: float, digits: int = 3
) -> tuple[Span, ...]:
    """Rentang kata di `text` dengan probabilitas < `threshold`, dicari berurutan dari kiri."""
    spans: list[Span] = []
    cursor = 0
    for word in words:
        token = word.text.strip(_EDGE)
        if not token:
            continue
        # Cari di teks asli (bukan salinan huruf kecil) agar indeks tetap indeks `text`.
        match = re.compile(re.escape(token), re.IGNORECASE).search(text, cursor)
        if match is None:
            continue
        found, end = match.span()
        cursor = end
        if word.probability < threshold:
            score = min(1.0, max(0.0, round(word.probability, digits)))
            spans.append((found, end, score))
    return tuple(spans)


def spans_to_json(spans: Iterable[Span]) -> list[dict[str, int | float]]:
    return [{"start": s, "end": e, "score": p} for s, e, p in spans]


def spans_from_json(items: Iterable[dict[str, int | float]]) -> tuple[Span, ...]:
    return tuple((int(i["start"]), int(i["end"]), float(i["score"])) for i in items)
