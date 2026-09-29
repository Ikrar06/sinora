"""Mesin nyata di PC GPU (ADR-002). Dilewati otomatis tanpa torch+CUDA; butuh model di cache
(`HF_HUB_OFFLINE=1`, `SINORA_MODEL_DIR`).

Jalankan: `uv sync --extra gpu && uv run pytest -m gpu`.
"""

from __future__ import annotations

import os
import wave
from pathlib import Path

import pytest

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.pipeline.audio import WavReader
from sinora_ai.pipeline.config import load_pipeline_config
from sinora_ai.pipeline.transcribe import transcribe_chunks
from tests.conftest import CONTRACTS

SAMPLE = CONTRACTS / "fixtures" / "sample_meeting_30s.wav"
pytestmark = pytest.mark.gpu


def _pcm(path: Path) -> bytes:
    with wave.open(str(path), "rb") as w:
        return w.readframes(w.getnframes())


def test_silero_membedakan_ucapan_dan_hening() -> None:
    from sinora_ai.engines.silero_probe import SileroProbe

    probe = SileroProbe()
    assert probe.speech_ratio(_pcm(SAMPLE)) > 0.3
    assert probe.speech_ratio(bytes(16000 * 2 * 3)) < 0.05


def test_diarisasi_lalu_transkripsi_contoh_rapat() -> None:
    from sinora_ai.engines.faster_whisper_engine import FasterWhisperEngine
    from sinora_ai.engines.pyannote_diarizer import PyannoteDiarizer
    from sinora_ai.engines.silero_probe import SileroProbe
    from sinora_ai.textproc.speakers import relabel_turns, speaker_labels

    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    raw = PyannoteDiarizer(cfg.diarization.pipeline).diarize(SAMPLE, None, None)
    assert raw, "pyannote tidak menemukan giliran bicara"
    turns = relabel_turns(raw, speaker_labels(raw))
    model_dir = os.environ.get("SINORA_MODEL_DIR")
    asr = FasterWhisperEngine(
        cfg.asr.model,
        compute_type=cfg.asr.compute_type,
        batch_size=cfg.asr.batch_size,
        download_root=Path(model_dir) if model_dir else None,
    )
    out = transcribe_chunks(WavReader(SAMPLE), turns, cfg.chunks, cfg.vad, asr, SileroProbe())
    assert out.segments
    assert [s.id for s in out.segments] == list(range(1, len(out.segments) + 1))
    assert all(s.text_raw.strip() for s in out.segments)
    starts = [s.start_ms for s in out.segments]
    assert starts == sorted(starts)


def test_qwen3_asr_penantang_contoh_rapat() -> None:
    pytest.importorskip("qwen_asr", reason="qwen-asr belum terpasang (lihat docs/model.md)")
    from sinora_ai.engines.qwen3_asr_engine import Qwen3AsrEngine

    cfg = load_pipeline_config(
        DEFAULT_CONFIG_DIR, DEFAULT_CONFIG_DIR / "candidates" / "asr_qwen3.yaml", environ={}
    )
    asr = Qwen3AsrEngine(cfg.asr.model, compute_type=cfg.asr.compute_type)
    out = asr.transcribe(_pcm(SAMPLE))
    assert out.pieces and len(out.text.split()) > 20  # ±33 detik rapat DPR RI
    # Hening murni: tahap transcribe membuangnya lewat gerbang energi sebelum ASR, jadi keluaran
    # mesin di sini hanya dicetak untuk pengamatan halusinasi (uji asap: Qwen mengarang kalimat).
    print("qwen3-asr pada hening:", repr(asr.transcribe(bytes(16000 * 2 * 3)).text))
