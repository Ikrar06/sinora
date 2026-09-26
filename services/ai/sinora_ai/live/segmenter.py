"""Buffer bergulir untuk transkrip live (R5.10, B6.3), tanpa model.

Browser mengirim frame PCM 16-bit little-endian 16 kHz mono (250 ms = 8000 byte). `LiveSegmenter`
menerima frame satu per satu dan mengembalikan pesan `partial`/`final` sesuai
`contracts/schemas/live_messages.schema.json`:

- hening sebelum ucapan dilewati (tidak dikirim ke ASR);
- selama ucapan berlangsung, `partial` dikirim paling cepat setiap `partial_interval_ms` (1000),
  hanya pada frame berisi ucapan dan hanya bila teksnya berubah;
- `final` dikirim saat hening ≥ `final_silence_ms` (700), saat ucapan mencapai
  `max_utterance_ms` (agar jeda tetap ≤ 10 detik), atau saat `stop()`;
- teks yang terdeteksi halusinasi (`textproc.hallucination`) tidak dikirim, baik `partial` maupun
  `final`.

Mesin ASR (`StreamingAsr`, misalnya faster-whisper `small`) dan pendeteksi ucapan
(`SpeechDetector`, misalnya Silero VAD) disuntikkan, sehingga modul ini tidak mengimpor torch.
`EnergyDetector` adalah pendeteksi sederhana berbasis energi untuk uji dan cadangan.
"""

from __future__ import annotations

import math
from array import array
from dataclasses import dataclass
from typing import Literal, Protocol, TypedDict

from sinora_ai.textproc.hallucination import assess_chunk

BYTES_PER_MS = 32  # 16000 sampel/detik x 2 byte / 1000


class TranscriptMessage(TypedDict):
    type: Literal["partial", "final"]
    text: str
    start_ms: int
    end_ms: int


class StreamingAsr(Protocol):
    def transcribe(self, pcm: bytes) -> str:
        """Transkripsi seluruh buffer ucapan (PCM16LE 16 kHz mono)."""
        ...


class SpeechDetector(Protocol):
    def is_speech(self, frame: bytes) -> bool: ...


def rms_dbfs(frame: bytes) -> float:
    """Energi RMS frame PCM16LE dalam dBFS (hening penuh = -inf)."""
    samples = array("h")
    samples.frombytes(frame[: len(frame) - len(frame) % 2])
    if not samples:
        return -math.inf
    mean_sq = sum(s * s for s in samples) / len(samples)
    if mean_sq == 0:
        return -math.inf
    return 20 * math.log10(math.sqrt(mean_sq) / 32768)


@dataclass(frozen=True)
class EnergyDetector:
    min_dbfs: float = -45.0

    def is_speech(self, frame: bytes) -> bool:
        return rms_dbfs(frame) >= self.min_dbfs


@dataclass(frozen=True)
class LiveConfig:
    partial_interval_ms: int = 1000
    final_silence_ms: int = 700
    max_utterance_ms: int = 10_000
    min_utterance_ms: int = 250
    filter_hallucinations: bool = True

    def __post_init__(self) -> None:
        for name in ("partial_interval_ms", "final_silence_ms", "max_utterance_ms"):
            if getattr(self, name) <= 0:
                raise ValueError(f"{name} harus positif")
        if self.min_utterance_ms < 0:
            raise ValueError("min_utterance_ms tidak boleh negatif")


class LiveSegmenter:
    def __init__(
        self,
        asr: StreamingAsr,
        detector: SpeechDetector | None = None,
        config: LiveConfig | None = None,
    ) -> None:
        self._asr = asr
        self._detector = detector or EnergyDetector()
        self._cfg = config or LiveConfig()
        self._now_ms = 0
        self._buffer = bytearray()
        self._utt_start: int | None = None
        self._silence_ms = 0
        self._last_partial_ms = 0
        self._last_partial_text = ""

    @property
    def now_ms(self) -> int:
        return self._now_ms

    def feed(self, frame: bytes) -> list[TranscriptMessage]:
        if len(frame) % 2:
            raise ValueError("frame PCM16 harus berukuran genap")
        duration = len(frame) // BYTES_PER_MS
        if duration == 0:
            return []
        start = self._now_ms
        self._now_ms += duration
        speech = self._detector.is_speech(frame)

        if self._utt_start is None:
            if not speech:
                return []
            self._utt_start = start
            self._buffer = bytearray(frame)
            self._silence_ms = 0
            self._last_partial_ms = start
            self._last_partial_text = ""
        else:
            self._buffer += frame
            self._silence_ms = 0 if speech else self._silence_ms + duration

        cfg = self._cfg
        if self._silence_ms >= cfg.final_silence_ms:
            return self._finalize(self._now_ms - self._silence_ms)
        if self._now_ms - self._utt_start >= cfg.max_utterance_ms:
            return self._finalize(self._now_ms)
        if speech and self._now_ms - self._last_partial_ms >= cfg.partial_interval_ms:
            self._last_partial_ms = self._now_ms
            text = " ".join(self._asr.transcribe(bytes(self._buffer)).split())
            duration = self._now_ms - self._utt_start
            if text and text != self._last_partial_text and not self._hallucinated(text, duration):
                self._last_partial_text = text
                return [self._message("partial", text, self._utt_start, self._now_ms)]
        return []

    def stop(self) -> list[TranscriptMessage]:
        """Kirim `final` untuk ucapan yang masih terbuka (pesan kontrol `{"type":"stop"}`)."""
        if self._utt_start is None:
            return []
        return self._finalize(self._now_ms - self._silence_ms)

    def _finalize(self, end_ms: int) -> list[TranscriptMessage]:
        assert self._utt_start is not None
        start = self._utt_start
        speech_bytes = (end_ms - start) * BYTES_PER_MS
        pcm = bytes(self._buffer[:speech_bytes])
        self._utt_start = None
        self._buffer = bytearray()
        self._silence_ms = 0
        if end_ms - start < self._cfg.min_utterance_ms:
            return []
        text = " ".join(self._asr.transcribe(pcm).split())
        if not text:
            return []
        if self._hallucinated(text, end_ms - start, standalone=True):
            return []
        return [self._message("final", text, start, end_ms)]

    def _hallucinated(self, text: str, duration_ms: int, standalone: bool = False) -> bool:
        # partial: hanya frasa halusinasi, pengulangan, dan kepadatan; final juga frasa umum pendek
        if not self._cfg.filter_hallucinations:
            return False
        return assess_chunk(text, duration_ms, standalone=standalone).drop

    @staticmethod
    def _message(
        kind: Literal["partial", "final"], text: str, start: int, end: int
    ) -> TranscriptMessage:
        return {"type": kind, "text": text, "start_ms": start, "end_ms": end}
