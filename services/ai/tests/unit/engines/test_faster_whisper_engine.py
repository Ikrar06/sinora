"""`FasterWhisperEngine` dengan pustaka palsu: argumen ASR (tanpa konteks, hotwords,
word_timestamps) dan pemetaan probabilitas kata. Model asli diuji di `tests/integration` (gpu)."""

from __future__ import annotations

import sys
from typing import Any

import pytest

from sinora_ai.engines.faster_whisper_engine import FasterWhisperEngine
from tests.fake_libs import (
    FakeSegment,
    FakeWord,
    WhisperCalls,
    fake_faster_whisper,
    fake_numpy,
)

SEGMENTS = [
    FakeSegment(
        0.0,
        1.5,
        " Sistem di Kemendagri,",
        words=[FakeWord(" Sistem", 0.9), FakeWord(" di", 0.97), FakeWord(" Kemendagri,", 0.4)],
    ),
    FakeSegment(1.5, 2.0, " ditutup.", words=[FakeWord(" ditutup.", 0.88)]),
]


def _engine(
    monkeypatch: pytest.MonkeyPatch, **kwargs: Any
) -> tuple[FasterWhisperEngine, WhisperCalls]:
    fw, calls = fake_faster_whisper(SEGMENTS)
    monkeypatch.setitem(sys.modules, "faster_whisper", fw)
    monkeypatch.setitem(sys.modules, "numpy", fake_numpy())
    return FasterWhisperEngine("large-v3-turbo", device="cpu", **kwargs), calls


def test_tanpa_konteks_dan_tanpa_kata_bila_fitur_mati(monkeypatch: pytest.MonkeyPatch) -> None:
    engine, calls = _engine(monkeypatch, batch_size=8)
    out = engine.transcribe(b"\x00\x00" * 16_000)
    call = calls.transcribe[0]
    assert call["batched"] is True and call["batch_size"] == 8
    assert call["condition_on_previous_text"] is False
    assert call["initial_prompt"] is None
    assert call["word_timestamps"] is False
    assert call["hotwords"] is None
    assert [p.text for p in out.pieces] == [" Sistem di Kemendagri,", " ditutup."]
    assert all(p.words == () for p in out.pieces)
    assert out.pieces[0].end_ms == 1500


def test_probabilitas_kata_dan_hotwords(monkeypatch: pytest.MonkeyPatch) -> None:
    engine, calls = _engine(
        monkeypatch, batch_size=1, word_probabilities=True, hotwords="Brida SIGAP"
    )
    out = engine.transcribe(b"\x00\x00" * 16_000)
    call = calls.transcribe[0]
    assert call["batched"] is False and call["vad_filter"] is False
    assert call["word_timestamps"] is True
    assert call["hotwords"] == "Brida SIGAP"
    first = out.pieces[0].words
    assert [(w.text, w.probability) for w in first] == [
        (" Sistem", 0.9),
        (" di", 0.97),
        (" Kemendagri,", 0.4),
    ]


def test_audio_terlalu_pendek_tidak_dikirim_ke_model(monkeypatch: pytest.MonkeyPatch) -> None:
    engine, calls = _engine(monkeypatch)
    assert engine.transcribe(b"\x00\x00" * 100).pieces == ()
    assert calls.transcribe == []
