from pathlib import Path

import pytest

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.pipeline.config import ConfigError, load_pipeline_config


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
    with pytest.raises(ConfigError):
        load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, {})
    with pytest.raises(ConfigError):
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


# ---------- ketidakcocokan kode dan konfigurasi (deploy tanpa restart) ----------


def test_kunci_baru_di_disk_dijelaskan_dan_ada_langkah_pemulihan(tmp_path: Path) -> None:
    # Kasus nyata 30 Sep: default.yaml sudah memuat kunci baru, kode worker lama belum mengenalnya.
    candidate = tmp_path / "baru.yaml"
    candidate.write_text("chunks:\n  kunci_dari_versi_baru: transcribe\n")
    with pytest.raises(ConfigError) as exc:
        load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, {})
    message = str(exc.value)
    assert "Konfigurasi tidak cocok dengan kode" in message
    assert "kunci tidak dikenal kode ini: chunks.kunci_dari_versi_baru" in message
    assert "systemctl --user restart sinora-ai-api sinora-ai-worker" in message
    assert "deploy/update.sh" in message
    assert "validation error" not in message  # bukan teks mentah pydantic


def test_isian_tidak_valid_disebut_per_kunci(tmp_path: Path) -> None:
    with pytest.raises(ConfigError, match=r"isian tidak valid: asr\.engine"):
        load_pipeline_config(DEFAULT_CONFIG_DIR, environ={"SINORA_AI_CFG__asr__engine": "x"})


def test_worker_menolak_start_bila_konfigurasi_tidak_cocok(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    import yaml

    from sinora_ai.worker import run as worker_run
    from tests.conftest import make_settings

    data = yaml.safe_load((DEFAULT_CONFIG_DIR / "default.yaml").read_text())
    data["chunks"]["kunci_dari_versi_baru"] = 1
    cfg_dir = tmp_path / "cfg"
    cfg_dir.mkdir()
    (cfg_dir / "default.yaml").write_text(yaml.safe_dump(data))
    settings = make_settings(tmp_path, config_dir=cfg_dir, redis_url="redis://127.0.0.1:1/0")
    monkeypatch.setattr(worker_run, "get_settings", lambda: settings)
    assert worker_run.main([]) == 4  # gagal sebelum menyentuh Redis atau menerima job
    err = capsys.readouterr().err
    assert "kunci_dari_versi_baru" in err and "systemctl --user restart" in err


def test_kandidat_extract_logat_memakai_prompt_v3_dan_bawaan_tetap_v2() -> None:
    from sinora_ai.pipeline import prompts

    candidate = DEFAULT_CONFIG_DIR / "candidates" / "extract_logat.yaml"
    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, environ={})
    assert cfg.extract.prompt == "extract_v3"
    assert load_pipeline_config(DEFAULT_CONFIG_DIR, environ={}).extract.prompt == "extract_v2"

    v2 = prompts.render("extract_v2", meeting_title="Rapat", meeting_date="2026-12-08")
    v3 = prompts.render("extract_v3", meeting_title="Rapat", meeting_date="2026-12-08")
    assert "Logat Makassar" in v3 and "Logat Makassar" not in v2
    # Aturan lama utuh, dan contoh di aturan logat tidak memuat jabatan yang bisa tersalin LLM.
    assert v3.startswith(v2.split("\nJudul rapat:")[0])
    logat = v3.split("9. **Logat Makassar.**")[1].split("\nJudul rapat:")[0]
    assert not any(kata in logat for kata in ("Pak ", "Bu ", "Ibu ", "Kabid", "Kadis"))
