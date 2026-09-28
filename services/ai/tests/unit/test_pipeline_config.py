from pathlib import Path

import pytest
from pydantic import ValidationError

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.pipeline.config import load_pipeline_config


def test_default_sesuai_adr002() -> None:
    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    assert (cfg.asr.engine, cfg.asr.model, cfg.asr.compute_type) == (
        "faster_whisper",
        "large-v3-turbo",
        "int8_float16",
    )
    assert cfg.asr.context == "none"
    assert cfg.asr.condition_on_previous_text is False
    assert cfg.chunks.short_segments == "drop"
    assert cfg.vad.engine == "silero"
    assert cfg.diarization.pipeline == "pyannote/speaker-diarization-community-1"
    assert (cfg.llm.model, cfg.llm.think, cfg.llm.num_ctx) == ("qwen3.5:9b", False, 16384)
    assert cfg.compose.mode == "per_topic"


def test_kandidat_dan_env_menimpa() -> None:
    candidate = DEFAULT_CONFIG_DIR / "candidates" / "asr_qwen3.yaml"
    env = {"SINORA_AI_CFG__llm__num_ctx": "8192", "SINORA_AI_CFG__CHUNKS__SHORT_SEGMENTS": "merge"}
    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, env)
    assert cfg.asr.engine == "qwen3_asr"
    assert cfg.asr.language == "id"  # nilai lain tetap dari default
    assert cfg.llm.num_ctx == 8192
    assert cfg.chunks.short_segments == "merge"


def test_kunci_salah_ketik_ditolak(tmp_path: Path) -> None:
    candidate = tmp_path / "salah.yaml"
    candidate.write_text("asr:\n  modle: small\n")
    with pytest.raises(ValidationError):
        load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, {})
    with pytest.raises(ValidationError):
        load_pipeline_config(DEFAULT_CONFIG_DIR, environ={"SINORA_AI_CFG__asr__engine": "whisperx"})


def test_semua_kandidat_valid() -> None:
    for candidate in sorted((DEFAULT_CONFIG_DIR / "candidates").glob("*.yaml")):
        load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, {})


def test_perbaikan_e2e_bawaan_dan_nama_lama_llm_polish(tmp_path: Path) -> None:
    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    assert cfg.chunks.merge_gap_s == 3.0
    assert cfg.clean.llm is False
    assert (cfg.extract.prompt, cfg.compose.prompt) == ("extract_v2", "narrative_v2")
    lama = tmp_path / "lama.yaml"
    lama.write_text("clean:\n  llm_polish: true\n", encoding="utf-8")
    assert load_pipeline_config(DEFAULT_CONFIG_DIR, lama, environ={}).clean.llm is True
    env = {"SINORA_AI_CFG__clean__llm": "true"}
    assert load_pipeline_config(DEFAULT_CONFIG_DIR, environ=env).clean.llm is True
