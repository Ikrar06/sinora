"""`hotwords` faster-whisper: bawaan konfigurasi, ditimpa per job, dan tanpa `initial_prompt`
(ADR-002). Pustaka palsu; model asli diuji di PC GPU lewat skrip benchmark."""

from __future__ import annotations

import sys
import types
from typing import Any

import pytest

from sinora_ai.engines.faster_whisper_engine import FasterWhisperEngine


class _Array:
    size = 16_000

    def astype(self, _dtype: Any) -> _Array:
        return self

    def __truediv__(self, _other: float) -> _Array:
        return self


def _install(monkeypatch: pytest.MonkeyPatch) -> list[dict[str, Any]]:
    calls: list[dict[str, Any]] = []

    class WhisperModel:
        def __init__(self, *_: Any, **__: Any) -> None:
            pass

        def transcribe(self, _audio: Any, **kwargs: Any) -> tuple[Any, Any]:
            calls.append(kwargs)
            return iter([]), None

    fw = types.ModuleType("faster_whisper")
    fw.WhisperModel = WhisperModel  # type: ignore[attr-defined]
    fw.BatchedInferencePipeline = lambda model: model  # type: ignore[attr-defined]
    np = types.ModuleType("numpy")
    np.int16, np.float32 = "int16", "float32"  # type: ignore[attr-defined]
    np.frombuffer = lambda buf, dtype: _Array()  # type: ignore[attr-defined]
    monkeypatch.setitem(sys.modules, "faster_whisper", fw)
    monkeypatch.setitem(sys.modules, "numpy", np)
    return calls


def test_hotwords_bawaan_dan_per_job(monkeypatch: pytest.MonkeyPatch) -> None:
    calls = _install(monkeypatch)
    engine = FasterWhisperEngine("large-v3-turbo", device="cpu", batch_size=1, hotwords="Brida")
    pcm = b"\x00\x00" * 16_000
    engine.transcribe(pcm)
    engine.transcribe(pcm, hotwords="Brida SIGAP Kemendagri")
    assert [c["hotwords"] for c in calls] == ["Brida", "Brida SIGAP Kemendagri"]
    assert all(c["initial_prompt"] is None for c in calls)
    assert all(c["condition_on_previous_text"] is False for c in calls)
