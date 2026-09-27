from __future__ import annotations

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
