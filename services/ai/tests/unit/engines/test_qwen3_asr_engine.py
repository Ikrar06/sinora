"""Penantang `qwen3_asr` (ADR-002) dengan pustaka palsu: argumen model, bahasa dipaksa, tanpa
konteks, pemuat di factory, live, doctor, dan pesan bila paket belum terpasang. Model asli diuji di
`tests/integration/test_engines_gpu.py` (`@pytest.mark.gpu`)."""

from __future__ import annotations

import sys
import types
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

import pytest

from sinora_ai import cli
from sinora_ai.api.routes_live import build_live_runtime
from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.engines.factory import build_engines, parse_real_engines
from sinora_ai.engines.qwen3_asr_engine import (
    Qwen3AsrEngine,
    Qwen3AsrStreaming,
    Qwen3AsrUnavailable,
)
from sinora_ai.pipeline.config import load_pipeline_config
from tests.conftest import make_settings


class _Array:
    def __init__(self, samples: int) -> None:
        self.size = samples

    def astype(self, _dtype: Any) -> _Array:
        return self

    def __truediv__(self, _other: float) -> _Array:
        return self


@dataclass
class _Transcription:
    text: str
    language: str = "Indonesian"


@dataclass
class _Calls:
    load: list[dict[str, Any]] = field(default_factory=list)
    transcribe: list[dict[str, Any]] = field(default_factory=list)


def install_fakes(monkeypatch: pytest.MonkeyPatch, text: str = " Rapat  dibuka. ") -> _Calls:
    calls = _Calls()

    class Qwen3ASRModel:
        @classmethod
        def from_pretrained(cls, model: str, **kwargs: Any) -> Qwen3ASRModel:
            calls.load.append({"model": model, **kwargs})
            return cls()

        def transcribe(self, audio: Any, **kwargs: Any) -> list[_Transcription]:
            calls.transcribe.append({"sr": audio[1], "samples": audio[0].size, **kwargs})
            return [_Transcription(text)]

    qwen = types.ModuleType("qwen_asr")
    qwen.Qwen3ASRModel = Qwen3ASRModel  # type: ignore[attr-defined]
    torch = types.ModuleType("torch")
    torch.bfloat16 = "bf16"  # type: ignore[attr-defined]
    torch.float16 = "f16"  # type: ignore[attr-defined]
    np = types.ModuleType("numpy")
    np.int16, np.float32 = "int16", "float32"  # type: ignore[attr-defined]
    np.frombuffer = lambda buf, dtype: _Array(len(buf) // 2)  # type: ignore[attr-defined]
    for name, module in (("qwen_asr", qwen), ("torch", torch), ("numpy", np)):
        monkeypatch.setitem(sys.modules, name, module)
    return calls


def test_argumen_model_dan_transkripsi_tanpa_konteks(monkeypatch: pytest.MonkeyPatch) -> None:
    calls = install_fakes(monkeypatch)
    engine = Qwen3AsrEngine("Qwen/Qwen3-ASR-1.7B", compute_type="bfloat16", batch_size=4)
    assert engine.name == "qwen3-asr/Qwen3-ASR-1.7B"
    assert calls.load == [
        {
            "model": "Qwen/Qwen3-ASR-1.7B",
            "dtype": "bf16",
            "device_map": "cuda:0",
            "max_inference_batch_size": 4,
            "max_new_tokens": 512,
        }
    ]
    out = engine.transcribe(b"\x00\x00" * 32_000)  # 2 detik
    assert [(p.start_ms, p.end_ms, p.text) for p in out.pieces] == [(0, 2000, "Rapat dibuka.")]
    # bahasa dipaksa, tanpa context (ADR-002: tanpa konteks antar-potongan)
    assert calls.transcribe == [{"sr": 16_000, "samples": 32_000, "language": "Indonesian"}]
    assert out.no_speech_prob is None


def test_audio_pendek_dan_teks_kosong(monkeypatch: pytest.MonkeyPatch) -> None:
    calls = install_fakes(monkeypatch, text="   ")
    engine = Qwen3AsrEngine("Qwen/Qwen3-ASR-1.7B", device="cpu")
    assert calls.load[0]["device_map"] == "cpu"
    assert engine.transcribe(b"\x00\x00" * 100).pieces == ()
    assert calls.transcribe == []
    assert engine.transcribe(b"\x00\x00" * 16_000).pieces == ()


def test_konfigurasi_tidak_didukung_dan_paket_tidak_ada(monkeypatch: pytest.MonkeyPatch) -> None:
    install_fakes(monkeypatch)
    with pytest.raises(Qwen3AsrUnavailable, match="compute_type int8"):
        Qwen3AsrEngine("m", compute_type="int8")
    monkeypatch.setitem(sys.modules, "qwen_asr", None)  # impor gagal (ImportError)
    with pytest.raises(Qwen3AsrUnavailable, match="uv pip install qwen-asr"):
        Qwen3AsrEngine("m")


def test_live_streaming_mengembalikan_teks(monkeypatch: pytest.MonkeyPatch) -> None:
    calls = install_fakes(monkeypatch, text="halo semua")
    live = Qwen3AsrStreaming("Qwen/Qwen3-ASR-0.6B", device="cuda", compute_type="float16")
    assert live.transcribe(b"\x00\x00" * 8000) == "halo semua"
    assert calls.load[0]["dtype"] == "f16"


def _qwen_config() -> Any:
    candidate = DEFAULT_CONFIG_DIR / "candidates" / "asr_qwen3.yaml"
    return load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, environ={})


def test_factory_memuat_qwen_dari_kandidat(monkeypatch: pytest.MonkeyPatch, tmp_path: Path) -> None:
    config = _qwen_config()
    assert config.asr.engine == "qwen3_asr"
    assert config.models()["stt"] == "Qwen/Qwen3-ASR-1.7B"
    engines = build_engines(make_settings(tmp_path, real_engines="asr"), config)
    assert callable(engines.asr)
    calls = install_fakes(monkeypatch)
    engine = engines.asr()
    assert isinstance(engine, Qwen3AsrEngine)
    assert calls.load[0]["model"] == "Qwen/Qwen3-ASR-1.7B"
    assert calls.load[0]["max_inference_batch_size"] == 1


def test_live_runtime_memakai_kandidat_qwen(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    settings = make_settings(
        tmp_path,
        real_engines="asr",
        mode="real",
        pipeline_config=DEFAULT_CONFIG_DIR / "candidates" / "live_qwen3.yaml",
    )
    runtime = build_live_runtime(settings)
    assert runtime is not None
    calls = install_fakes(monkeypatch)
    asr = runtime._loader()
    assert isinstance(asr, Qwen3AsrStreaming)
    assert calls.load[0]["model"] == "Qwen/Qwen3-ASR-0.6B"


def test_doctor_memeriksa_paket_dan_cache_qwen(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    config = _qwen_config()
    seen: list[str] = []
    monkeypatch.setattr(cli, "_hf_cached", lambda repo, *_: seen.append(repo))
    monkeypatch.setitem(sys.modules, "qwen_asr", None)
    monkeypatch.setattr(cli.importlib.util, "find_spec", lambda name: None)
    checks = cli._model_checks(make_settings(tmp_path), config, parse_real_engines("asr"))
    by_name = {c.name: c for c in checks}
    assert by_name["paket_qwen_asr"].ok is False
    assert "Qwen/Qwen3-ASR-1.7B" in seen
    assert by_name["model_asr"].ok is True


def test_paket_qwen_tidak_ada_menggagalkan_tahap_dengan_stt_failed(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    import asyncio

    from sinora_ai.engines.base import Engines
    from sinora_ai.pipeline import stages
    from sinora_ai.pipeline.stages import StageError
    from tests.unit.test_transcribe_stage import make_ctx

    monkeypatch.setitem(sys.modules, "qwen_asr", None)
    ctx = make_ctx(tmp_path, Engines(asr=lambda: Qwen3AsrEngine("Qwen/Qwen3-ASR-1.7B")))
    ctx.outputs["diarize"] = {"turns": [{"start_ms": 0, "end_ms": 3000, "speaker": "SPK_1"}]}
    with pytest.raises(StageError) as exc:
        asyncio.run(stages.transcribe(ctx))
    assert exc.value.code == "STT_FAILED"
    assert "qwen-asr" in exc.value.message
