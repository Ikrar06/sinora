"""Pustaka palsu pengganti numpy, faster-whisper, dan qwen-asr untuk tes mesin tanpa GPU.

Dipasang lewat `monkeypatch.setitem(sys.modules, ...)` sehingga `importlib.import_module` di mesin
mendapat modul ini. Hanya perilaku yang dipakai mesin yang ditiru.
"""

from __future__ import annotations

import types
from dataclasses import dataclass, field
from typing import Any


class FakeArray:
    def __init__(self, samples: int) -> None:
        self.size = samples

    def astype(self, _dtype: Any) -> FakeArray:
        return self

    def __truediv__(self, _other: float) -> FakeArray:
        return self


def fake_numpy() -> types.ModuleType:
    np = types.ModuleType("numpy")
    np.int16 = "int16"  # type: ignore[attr-defined]
    np.float32 = "float32"  # type: ignore[attr-defined]
    np.frombuffer = lambda buf, dtype: FakeArray(len(buf) // 2)  # type: ignore[attr-defined]
    return np


@dataclass
class FakeWord:
    word: str
    probability: float


@dataclass
class FakeSegment:
    start: float
    end: float
    text: str
    no_speech_prob: float = 0.01
    avg_logprob: float = -0.2
    words: list[FakeWord] | None = None


@dataclass
class WhisperCalls:
    init: list[dict[str, Any]] = field(default_factory=list)
    transcribe: list[dict[str, Any]] = field(default_factory=list)


def fake_faster_whisper(segments: list[FakeSegment]) -> tuple[types.ModuleType, WhisperCalls]:
    calls = WhisperCalls()
    fw = types.ModuleType("faster_whisper")

    class WhisperModel:
        def __init__(self, model: str, **kwargs: Any) -> None:
            calls.init.append({"model": model, **kwargs})

        def transcribe(self, audio: FakeArray, **kwargs: Any) -> tuple[Any, Any]:
            calls.transcribe.append({"batched": False, **kwargs})
            with_words = kwargs.get("word_timestamps", False)
            return iter(_strip_words(segments, with_words)), None

    class BatchedInferencePipeline:
        def __init__(self, model: WhisperModel) -> None:
            self.model = model

        def transcribe(self, audio: FakeArray, **kwargs: Any) -> tuple[Any, Any]:
            calls.transcribe.append({"batched": True, **kwargs})
            with_words = kwargs.get("word_timestamps", False)
            return iter(_strip_words(segments, with_words)), None

    fw.WhisperModel = WhisperModel  # type: ignore[attr-defined]
    fw.BatchedInferencePipeline = BatchedInferencePipeline  # type: ignore[attr-defined]
    return fw, calls


def _strip_words(segments: list[FakeSegment], with_words: bool) -> list[FakeSegment]:
    """faster-whisper hanya mengisi `words` bila `word_timestamps=True`."""
    return [s if with_words else FakeSegment(**{**s.__dict__, "words": None}) for s in segments]
