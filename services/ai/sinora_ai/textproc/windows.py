"""Jendela transkrip untuk tahap `extract` (R5.6).

- `build_windows`: jendela 6 menit dengan tumpang tindih 1 menit (bisa diatur). Segmen masuk ke
  setiap jendela yang beririsan dengannya, jadi segmen di daerah tumpang tindih muncul dua kali;
  deduplikasi butir dilakukan di tahap `merge`.
- `format_segments`: baris `[id] SPK_n: teks` untuk prompt LLM.
- `clip_quote`: potong kutipan ke paling banyak `max_words` kata tanpa mengubah isinya, sehingga
  tetap berupa substring persis dari segmen.
"""

from __future__ import annotations

import re
from collections.abc import Sequence
from dataclasses import dataclass
from typing import Protocol

UNKNOWN_SPEAKER = "SPK_?"


class TimedSegment(Protocol):
    @property
    def id(self) -> int: ...
    @property
    def start_ms(self) -> int: ...
    @property
    def end_ms(self) -> int: ...
    @property
    def speaker(self) -> str | None: ...
    @property
    def text_raw(self) -> str: ...
    @property
    def text_clean(self) -> str: ...


@dataclass(frozen=True)
class WindowConfig:
    window_ms: int = 6 * 60_000
    overlap_ms: int = 60_000

    def __post_init__(self) -> None:
        if self.window_ms <= 0:
            raise ValueError("window_ms harus positif")
        if not 0 <= self.overlap_ms < self.window_ms:
            raise ValueError("overlap_ms harus di antara 0 dan window_ms")


@dataclass(frozen=True)
class Window:
    index: int
    start_ms: int
    end_ms: int
    segment_ids: tuple[int, ...]


def build_windows(
    segments: Sequence[TimedSegment], config: WindowConfig | None = None
) -> list[Window]:
    cfg = config or WindowConfig()
    if not segments:
        return []
    ordered = sorted(segments, key=lambda s: (s.start_ms, s.end_ms, s.id))
    first = ordered[0].start_ms
    last = max(s.end_ms for s in ordered)
    step = cfg.window_ms - cfg.overlap_ms
    windows: list[Window] = []
    start = first
    while True:
        end = start + cfg.window_ms
        ids = tuple(
            s.id for s in ordered if s.start_ms < end and (s.end_ms > start or s.start_ms >= start)
        )
        if ids:
            windows.append(Window(len(windows), start, min(end, last), ids))
        if end >= last:
            break
        start += step
    return windows


def format_segments(segments: Sequence[TimedSegment], use_clean: bool = True) -> str:
    lines = []
    for s in segments:
        text = (s.text_clean if use_clean and s.text_clean.strip() else s.text_raw).strip()
        lines.append(f"[{s.id}] {s.speaker or UNKNOWN_SPEAKER}: {' '.join(text.split())}")
    return "\n".join(lines)


_WORD_RE = re.compile(r"\S+")


def clip_quote(quote: str, max_words: int = 20) -> str:
    """Kutipan paling banyak `max_words` kata, dipotong dari depan, isi asli tidak diubah."""
    if max_words < 1:
        raise ValueError("max_words minimal 1")
    words = list(_WORD_RE.finditer(quote.strip()))
    if len(words) <= max_words:
        return quote.strip()
    return quote.strip()[: words[max_words - 1].end()]


def quote_word_count(quote: str) -> int:
    return len(_WORD_RE.findall(quote))
