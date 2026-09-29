from __future__ import annotations

import sys
from pathlib import Path

import pytest

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.engines.base import STUB_ENGINES, Engines
from sinora_ai.engines.factory import ENGINE_NAMES, build_engines, parse_real_engines
from sinora_ai.llm.ollama_client import OllamaClient
from sinora_ai.pipeline.config import load_pipeline_config
from tests.conftest import make_settings


def test_parse_real_engines() -> None:
    assert parse_real_engines("") == frozenset()
    assert parse_real_engines(" LLM , embedding ") == {"llm", "embedding"}
    assert parse_real_engines("all") == frozenset(ENGINE_NAMES)
    with pytest.raises(ValueError, match="tidak dikenal: gpt"):
        parse_real_engines("llm,gpt")


def test_default_semua_stub(tmp_path: Path) -> None:
    config = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    engines = build_engines(make_settings(tmp_path), config)
    assert engines == STUB_ENGINES
    assert engines.stub_names() == list(ENGINE_NAMES)


def test_llm_nyata_memakai_konfigurasi(tmp_path: Path) -> None:
    config = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    settings = make_settings(tmp_path, real_engines="llm", ollama_url="http://gpu:11434")
    engines = build_engines(settings, config)
    assert isinstance(engines.llm, OllamaClient)
    assert engines.llm.model == config.llm.model
    assert "llm" not in engines.stub_names()


def test_stub_names() -> None:
    assert Engines(asr=lambda: None).stub_names() == ["diarization", "vad", "embedding", "llm"]  # type: ignore[arg-type,return-value]


def test_mesin_gpu_hanya_pemuat_tanpa_impor_model(tmp_path: Path) -> None:
    # Proses terpisah: tes lain boleh sudah mengimpor torch (gpu.release setelah pipeline).
    import subprocess
    import sys

    code = f"""
import sys
from pathlib import Path
from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.engines.factory import build_engines
from sinora_ai.pipeline.config import load_pipeline_config
from tests.conftest import make_settings
config = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={{}})
tmp = Path({str(tmp_path)!r})
settings = make_settings(tmp, real_engines="asr,diarization,vad", model_dir=tmp)
engines = build_engines(settings, config)
assert callable(engines.asr) and callable(engines.diarizer) and callable(engines.speech_probe)
assert engines.stub_names() == ["embedding", "llm"], engines.stub_names()
# membuat Engines tidak memuat model atau mengimpor pustaka berat
heavy = ("faster_whisper", "pyannote.audio", "silero_vad", "torch")
loaded = [m for m in heavy if m in sys.modules]
assert not loaded, loaded
"""
    proc = subprocess.run([sys.executable, "-c", code], capture_output=True, text=True)
    assert proc.returncode == 0, proc.stderr


def test_asr_qwen3_pemuat_malas(tmp_path: Path) -> None:
    config = load_pipeline_config(
        DEFAULT_CONFIG_DIR, environ={"SINORA_AI_CFG__asr__engine": "qwen3_asr"}
    )
    engines = build_engines(make_settings(tmp_path, real_engines="asr"), config)
    assert callable(engines.asr)  # qwen_asr/torch baru diimpor saat pemuat dipanggil
    assert "qwen_asr" not in sys.modules


def test_embedding_nyata_pemuat(tmp_path: Path) -> None:
    config = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    engines = build_engines(make_settings(tmp_path, real_engines="embedding"), config)
    assert callable(engines.embedder)
    assert engines.stub_names() == ["diarization", "asr", "vad", "llm"]


def test_llm_pemeriksa_hanya_bila_modelnya_berbeda(tmp_path: Path) -> None:
    base = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    settings = make_settings(tmp_path, real_engines="llm")
    engines = build_engines(settings, base)
    assert isinstance(engines.checker, OllamaClient)
    assert engines.checker.model == base.compose.consistency_model != base.llm.model
    assert engines.llm_clients() == [engines.llm, engines.checker]
    for override in ({"consistency_model": None}, {"consistency": False},
                     {"consistency_model": base.llm.model}):  # fmt: skip
        cfg = base.model_copy(update={"compose": base.compose.model_copy(update=override)})
        assert build_engines(settings, cfg).checker is None
    assert build_engines(make_settings(tmp_path, real_engines=""), base).checker is None
