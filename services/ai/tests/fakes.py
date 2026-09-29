"""Mesin tiruan untuk tes pipeline tanpa GPU, model, atau Ollama."""

from __future__ import annotations

import json
from collections.abc import Callable
from dataclasses import dataclass, field
from typing import Any

from pydantic import BaseModel

from sinora_ai.engines.base import LlmError, M

Responder = Callable[[str, str, type[BaseModel]], Any]
"""(system, prompt, schema) → dict/BaseModel untuk dijadikan keluaran, atau LlmError dilempar."""


@dataclass
class FakeLlm:
    responder: Responder
    name: str = "fake/llm"
    calls: list[tuple[str, str, str]] = field(default_factory=list)
    unloads: int = 0

    async def generate(self, *, system: str, prompt: str, schema: type[M]) -> M:
        self.calls.append((schema.__name__, system, prompt))
        out = self.responder(system, prompt, schema)
        if isinstance(out, LlmError):
            raise out
        if isinstance(out, BaseModel):
            return schema.model_validate(out.model_dump())
        return schema.model_validate(out)

    async def unload(self) -> None:
        self.unloads += 1

    def prompts_for(self, schema_name: str) -> list[dict[str, Any]]:
        return [json.loads(p) for s, _, p in self.calls if s == schema_name]


# ---------- audio dan mesin ASR/diarisasi tiruan ----------


def tone_pcm(ms: int, amplitude: int = 8000, freq: float = 220.0) -> bytes:
    import math
    from array import array

    n = ms * 16
    return array(
        "h", (int(amplitude * math.sin(2 * math.pi * freq * i / 16000)) for i in range(n))
    ).tobytes()


def silence_pcm(ms: int) -> bytes:
    return bytes(ms * 32)


def write_wav(path: Any, pcm: bytes, rate: int = 16000, channels: int = 1) -> None:
    import wave

    with wave.open(str(path), "wb") as w:
        w.setnchannels(channels)
        w.setsampwidth(2)
        w.setframerate(rate)
        w.writeframes(pcm)


@dataclass
class FakeAsr:
    """Satu kata per 500 ms audio; `script` (urutan) menggantikan teks per panggilan bila diisi."""

    script: list[str] | None = None
    name: str = "fake/asr"
    calls: list[int] = field(default_factory=list)
    hotwords: list[str | None] = field(default_factory=list)
    no_speech_prob: float | None = 0.05
    avg_logprob: float | None = -0.2
    word_scores: dict[str, float] | None = None
    """Bila diisi, setiap potongan membawa probabilitas per kata (bawaan 0,95 untuk kata lain),
    meniru `word_timestamps` faster-whisper."""

    def transcribe(self, pcm: bytes, *, hotwords: str | None = None) -> Any:
        from sinora_ai.engines.base import AsrOutput

        self.calls.append(len(pcm))
        self.hotwords.append(hotwords)
        ms = len(pcm) // 32
        if self.script is not None:
            text = self.script[len(self.calls) - 1] if len(self.calls) <= len(self.script) else ""
            pieces = (self._piece(0, ms, text),)
        else:
            half = ms // 2
            words = max(1, ms // 500)
            first = " ".join(f"kata{i}" for i in range(1, words // 2 + 1)) or "kata1"
            second = " ".join(f"kata{i}" for i in range(words // 2 + 1, words + 1)) or "akhir"
            pieces = (self._piece(0, half, first), self._piece(half, ms, second))
        return AsrOutput(pieces, self.no_speech_prob, self.avg_logprob)

    def _piece(self, start: int, end: int, text: str) -> Any:
        from sinora_ai.engines.base import AsrPiece, AsrWord

        if self.word_scores is None:
            return AsrPiece(start, end, text)
        # Kata faster-whisper diawali spasi dan membawa tanda baca: " Kemendagri,"
        words = tuple(
            AsrWord(f" {w}", self.word_scores.get(w.strip(".,?!"), 0.95)) for w in text.split()
        )
        return AsrPiece(start, end, text, words)


@dataclass
class FakeDiarizer:
    turns: list[Any]
    name: str = "fake/diarizer"
    calls: list[tuple[Any, int | None, int | None]] = field(default_factory=list)

    def diarize(self, wav: Any, min_speakers: int | None, max_speakers: int | None) -> list[Any]:
        self.calls.append((wav, min_speakers, max_speakers))
        return list(self.turns)


@dataclass
class FakeProbe:
    ratio: float = 0.9

    def speech_ratio(self, pcm: bytes) -> float:
        return self.ratio


@dataclass
class ScriptedLlm:
    """LLM tiruan yang memutar respons terekam per nama skema, berurutan. `"INVALID"` → galat
    keluaran tidak valid (seperti Ollama yang tetap salah setelah satu perbaikan)."""

    script: dict[str, list[Any]]
    name: str = "scripted/llm"
    calls: list[str] = field(default_factory=list)
    unloads: int = 0

    async def generate(self, *, system: str, prompt: str, schema: type[M]) -> M:
        from sinora_ai.engines.base import LlmInvalidOutput

        name = schema.__name__
        self.calls.append(name)
        queue = self.script.get(name, [])
        used = self.calls.count(name)
        if used > len(queue):
            raise AssertionError(f"panggilan {name} ke-{used} tidak ada di skrip")
        out = queue[used - 1]
        if out == "INVALID":
            raise LlmInvalidOutput("keluaran tidak sesuai skema (skrip)")
        return schema.model_validate(out)

    async def unload(self) -> None:
        self.unloads += 1
