"""Protokol mesin yang disuntikkan ke pipeline (ADR-002, KNF-27).

Tahap pipeline tidak mengimpor torch, faster-whisper, pyannote, atau Ollama secara langsung;
semuanya lewat protokol di sini. `Engines` menyimpan *pemuat* (fungsi tanpa argumen) untuk mesin
yang memakan VRAM, sehingga tahap bisa memuat lalu melepasnya dengan `gpu.loaded(...)`. Mesin
yang bernilai `None` berarti stub: tahap memakai keluaran pengganti dan menambah peringatan.
"""

from __future__ import annotations

from collections.abc import Callable, Sequence
from dataclasses import dataclass
from pathlib import Path
from typing import Protocol, TypeVar

from pydantic import BaseModel

from sinora_ai.textproc.turns import Turn

SAMPLE_RATE = 16_000
M = TypeVar("M", bound=BaseModel)


@dataclass(frozen=True)
class AsrWord:
    """Kata dari ASR dengan probabilitasnya (0 sampai 1), untuk penanda kata kurang yakin."""

    text: str
    probability: float


@dataclass(frozen=True)
class AsrPiece:
    """Potongan teks dengan waktu relatif terhadap awal audio yang dikirim ke ASR."""

    start_ms: int
    end_ms: int
    text: str
    words: tuple[AsrWord, ...] = ()
    """Kata beserta probabilitas bila mesin memberikannya (kosong = tidak tersedia)."""


@dataclass(frozen=True)
class AsrOutput:
    pieces: tuple[AsrPiece, ...]
    no_speech_prob: float | None = None
    avg_logprob: float | None = None

    @property
    def text(self) -> str:
        return " ".join(p.text.strip() for p in self.pieces if p.text.strip())


class AsrEngine(Protocol):
    name: str

    def transcribe(self, pcm: bytes, *, hotwords: str | None = None) -> AsrOutput:
        """PCM16LE mono 16 kHz → teks bercap waktu. Tanpa konteks antar-potongan.

        `hotwords`: istilah pendorong untuk job ini (menimpa bawaan mesin); mesin yang tidak
        mendukungnya mengabaikan."""
        ...


class Diarizer(Protocol):
    name: str

    def diarize(self, wav: Path, min_speakers: int | None, max_speakers: int | None) -> list[Turn]:
        """Giliran bicara eksklusif (tanpa tumpang tindih) dengan label mentah."""
        ...


class SpeechProbe(Protocol):
    """Gerbang VAD (misalnya Silero): proporsi durasi yang berisi ucapan, 0 sampai 1."""

    def speech_ratio(self, pcm: bytes) -> float: ...


class Embedder(Protocol):
    name: str

    def embed(self, texts: Sequence[str]) -> list[list[float]]: ...


class LlmClient(Protocol):
    name: str

    async def generate(self, *, system: str, prompt: str, schema: type[M]) -> M:
        """Keluaran sesuai `schema`; melempar `LlmUnavailable` atau `LlmInvalidOutput`."""
        ...

    async def unload(self) -> None:
        """Lepas model dari VRAM (Ollama `keep_alive: 0`) di akhir tahap."""
        ...


class EngineUnavailable(RuntimeError):
    """Mesin nyata tidak bisa dimuat karena paket atau konfigurasi (bukan galat sementara)."""


class LlmError(Exception):
    def __init__(self, message: str) -> None:
        super().__init__(message)
        self.message = message


class LlmUnavailable(LlmError):
    """Server LLM tidak bisa dihubungi atau menjawab galat (LLM_UNAVAILABLE)."""


class LlmInvalidOutput(LlmError):
    """Keluaran tidak sesuai skema setelah satu kali perbaikan (LLM_INVALID_OUTPUT)."""


@dataclass(frozen=True)
class Engines:
    diarizer: Callable[[], Diarizer] | None = None
    asr: Callable[[], AsrEngine] | None = None
    speech_probe: Callable[[], SpeechProbe] | None = None
    embedder: Callable[[], Embedder] | None = None
    llm: LlmClient | None = None
    checker: LlmClient | None = None
    """LLM pemeriksa konsistensi bila modelnya berbeda dari `llm` (None = pakai `llm`)."""

    def llm_clients(self) -> list[LlmClient]:
        return [c for c in (self.llm, self.checker) if c is not None]

    def stub_names(self) -> list[str]:
        """Nama mesin yang masih stub (untuk log dan `doctor`)."""
        slots = {
            "diarization": self.diarizer,
            "asr": self.asr,
            "vad": self.speech_probe,
            "embedding": self.embedder,
            "llm": self.llm,
        }
        return [name for name, value in slots.items() if value is None]


STUB_ENGINES = Engines()
