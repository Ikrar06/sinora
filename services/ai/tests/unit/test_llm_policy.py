"""Gerbang LLM eksternal (ADR-006): instalasi Brida tetap lokal."""

from __future__ import annotations

from pathlib import Path

import pytest
import yaml

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.engines.factory import build_engines, build_llm
from sinora_ai.llm.gemini_client import GeminiClient
from sinora_ai.llm.ollama_client import OllamaClient
from sinora_ai.llm.policy import (
    ExternalLlmNotAllowed,
    check_llm_provider,
    external_warning,
)
from sinora_ai.pipeline.config import ConfigError, PipelineConfig, load_pipeline_config
from tests.conftest import make_settings

GEMINI = DEFAULT_CONFIG_DIR / "candidates" / "llm_gemini.yaml"


def gemini_config() -> PipelineConfig:
    return load_pipeline_config(DEFAULT_CONFIG_DIR, GEMINI, {})


def test_bawaan_dan_semua_kandidat_lain_tetap_lokal() -> None:
    """Data rapat Brida tidak boleh keluar perangkat: bawaan wajib Ollama (ADR-006)."""
    default = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    assert default.llm.provider == "ollama"
    assert external_warning(default) is None
    for candidate in sorted((DEFAULT_CONFIG_DIR / "candidates").glob("*.yaml")):
        if candidate != GEMINI:
            cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, {})
            assert cfg.llm.provider == "ollama", candidate.name


def test_izin_bawaan_mati(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("SINORA_AI_IZINKAN_LLM_EKSTERNAL", raising=False)
    monkeypatch.delenv("GEMINI_API_KEY", raising=False)
    settings = make_settings(tmp_path)
    assert settings.external_llm_allowed is False
    assert settings.gemini_api_key is None


@pytest.mark.parametrize(("raw", "expected"), [("ya", True), ("YA", True), ("tidak", False)])
def test_izin_menerima_ya_tidak(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch, raw: str, expected: bool
) -> None:
    monkeypatch.setenv("SINORA_AI_IZINKAN_LLM_EKSTERNAL", raw)
    assert make_settings(tmp_path).external_llm_allowed is expected


def test_gemini_ditolak_tanpa_izin_walau_ada_kunci(tmp_path: Path) -> None:
    settings = make_settings(tmp_path, gemini_api_key="kunci")
    with pytest.raises(ExternalLlmNotAllowed, match="Instalasi Brida wajib memakai LLM lokal"):
        check_llm_provider(settings, gemini_config())


def test_gemini_ditolak_tanpa_kunci(tmp_path: Path) -> None:
    settings = make_settings(tmp_path, external_llm_allowed=True, gemini_api_key="  ")
    with pytest.raises(ExternalLlmNotAllowed, match="GEMINI_API_KEY"):
        check_llm_provider(settings, gemini_config())


def test_factory_tidak_membuat_klien_gemini_tanpa_izin(tmp_path: Path) -> None:
    settings = make_settings(tmp_path, real_engines="llm", gemini_api_key="kunci")
    with pytest.raises(ExternalLlmNotAllowed):
        build_engines(settings, gemini_config())


def test_factory_gemini_bila_diizinkan_dan_pemeriksa_ikut_penyedia(tmp_path: Path) -> None:
    settings = make_settings(
        tmp_path, real_engines="llm", external_llm_allowed=True, gemini_api_key="kunci"
    )
    cfg = gemini_config()
    engines = build_engines(settings, cfg)
    assert isinstance(engines.llm, GeminiClient)
    assert engines.checker is None  # pemeriksa = model yang sama, jadi memakai klien utama
    assert cfg.models()["llm"] == f"gemini/{cfg.llm.model}"  # tercatat di AiResult.models
    warning = external_warning(cfg)
    assert warning is not None and "Brida" in warning

    other = cfg.model_copy(
        update={"compose": cfg.compose.model_copy(update={"consistency_model": "gemini-lain"})}
    )
    checker = build_engines(settings, other).checker
    assert isinstance(checker, GeminiClient) and checker.model == "gemini-lain"


def test_ollama_tidak_terpengaruh_izin(tmp_path: Path) -> None:
    settings = make_settings(tmp_path, external_llm_allowed=True, gemini_api_key="kunci")
    llm = build_llm(settings, load_pipeline_config(DEFAULT_CONFIG_DIR, environ={}))
    assert isinstance(llm, OllamaClient)


def test_tag_ollama_sebagai_pemeriksa_gemini_ditolak(tmp_path: Path) -> None:
    candidate = tmp_path / "salah.yaml"
    candidate.write_text("llm:\n  provider: gemini\n  model: gemini-uji\n")  # pemeriksa gemma4:12b
    with pytest.raises(ConfigError, match="tag Ollama"):
        load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, {})


def test_worker_menolak_start_gemini_tanpa_izin(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    from sinora_ai.worker import run as worker_run

    data = yaml.safe_load((DEFAULT_CONFIG_DIR / "default.yaml").read_text())
    data["llm"].update(provider="gemini", model="gemini-uji")
    data["compose"]["consistency_model"] = "gemini-uji"
    cfg_dir = tmp_path / "cfg"
    cfg_dir.mkdir()
    (cfg_dir / "default.yaml").write_text(yaml.safe_dump(data))
    settings = make_settings(
        tmp_path, config_dir=cfg_dir, redis_url="redis://127.0.0.1:1/0", gemini_api_key="k"
    )
    monkeypatch.setattr(worker_run, "get_settings", lambda: settings)
    assert worker_run.main([]) == 4  # gagal sebelum menyentuh Redis atau menerima job
    assert "SINORA_AI_IZINKAN_LLM_EKSTERNAL" in capsys.readouterr().err


def test_doctor_melaporkan_llm_lokal(tmp_path: Path) -> None:
    from sinora_ai.cli import _external_llm_check

    local = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    assert _external_llm_check(make_settings(tmp_path), local).ok

    denied = _external_llm_check(make_settings(tmp_path), gemini_config())
    assert (denied.ok, denied.required) == (False, True)

    allowed = make_settings(tmp_path, external_llm_allowed=True, gemini_api_key="kunci")
    warned = _external_llm_check(allowed, gemini_config())
    assert (warned.ok, warned.required) == (False, False)  # peringatan, bukan kegagalan
    assert "transkrip dikirim" in warned.detail
