"""Baca potongan `normalized.wav` (PCM 16-bit mono 16 kHz dari tahap `normalize`) tanpa ffmpeg.

Dibaca per rentang dengan `wave.setpos`, jadi rekaman 4 jam tidak perlu dimuat utuh ke memori.
"""

from __future__ import annotations

import wave
from collections.abc import Sequence
from pathlib import Path

from sinora_ai.engines.base import SAMPLE_RATE
from sinora_ai.textproc.turns import Span

BYTES_PER_MS = SAMPLE_RATE * 2 // 1000


class AudioFormatError(ValueError):
    pass


class WavReader:
    def __init__(self, path: Path) -> None:
        self.path = path
        try:
            with wave.open(str(path), "rb") as w:
                params = (w.getnchannels(), w.getsampwidth(), w.getframerate())
                self.frames = w.getnframes()
        except (wave.Error, EOFError) as exc:
            raise AudioFormatError(f"{path.name}: bukan berkas WAV yang valid ({exc})") from exc
        if params != (1, 2, SAMPLE_RATE):
            raise AudioFormatError(
                f"{path.name}: harus PCM 16-bit mono {SAMPLE_RATE} Hz, didapat {params[0]} kanal, "
                f"{params[1] * 8} bit, {params[2]} Hz"
            )

    @property
    def duration_ms(self) -> int:
        return self.frames * 1000 // SAMPLE_RATE

    def read(self, start_ms: int, end_ms: int) -> bytes:
        start = max(0, min(self.frames, start_ms * SAMPLE_RATE // 1000))
        end = max(start, min(self.frames, end_ms * SAMPLE_RATE // 1000))
        with wave.open(str(self.path), "rb") as w:
            w.setpos(start)
            return w.readframes(end - start)

    def read_parts(self, parts: Sequence[Span]) -> bytes:
        return b"".join(self.read(p.start_ms, p.end_ms) for p in parts)


def to_absolute_ms(offset_ms: int, parts: Sequence[Span]) -> int:
    """Waktu pada audio gabungan `parts` (berurutan) → waktu pada rekaman asli."""
    remaining = max(0, offset_ms)
    for p in parts:
        if remaining <= p.duration_ms:
            return p.start_ms + remaining
        remaining -= p.duration_ms
    return parts[-1].end_ms if parts else 0
