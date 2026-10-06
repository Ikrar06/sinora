import json
import sys
from pathlib import Path
from typing import Any

import pytest

from sinora_ai import cli, gpu
from tests.conftest import CONTRACTS


def test_gpu_tanpa_torch(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(gpu, "_torch", lambda: None)
    assert gpu.vram() is None
    assert not gpu.cuda_available()
    assert gpu.log_vram("uji") is None
    gpu.release()
    released: list[str] = []

    class Model:
        pass

    with gpu.loaded(lambda: Model(), "model-uji") as model:
        assert isinstance(model, Model)
        released.append("dipakai")
    assert released == ["dipakai"]


def test_is_oom() -> None:
    assert gpu.is_oom(RuntimeError("CUDA out of memory. Tried to allocate 2.00 GiB"))
    assert gpu.is_oom(MemoryError())
    assert not gpu.is_oom(ValueError("lain"))


def test_loaded_melepas_saat_galat(monkeypatch: pytest.MonkeyPatch) -> None:
    calls: list[str] = []
    monkeypatch.setattr(gpu, "release", lambda: calls.append("release"))
    with pytest.raises(RuntimeError), gpu.loaded(lambda: object(), "m"):
        raise RuntimeError("gagal")
    assert calls == ["release"]


def _env(monkeypatch: pytest.MonkeyPatch, tmp_path: Path, **extra: str) -> None:
    monkeypatch.setenv("SINORA_AI_DATA_DIR", str(tmp_path / "data"))
    monkeypatch.setenv("SINORA_AI_CONTRACTS_DIR", str(CONTRACTS))
    monkeypatch.setenv("SINORA_AI_MODE", "mock")
    monkeypatch.setenv("SINORA_AI_JOBS_BACKEND", "mock")
    for key, value in extra.items():
        monkeypatch.setenv(key, value)


def test_doctor_json(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path)
    code = cli.main(["doctor", "--json"])
    checks = {c["name"]: c for c in json.loads(capsys.readouterr().out)}
    assert code == 0
    for name in ("python", "data_dir", "contracts", "pipeline_config", "ffmpeg", "torch"):
        assert name in checks
    assert checks["contracts"]["ok"]
    assert not checks["torch"]["required"]  # GPU tidak wajib di mode mock


def test_doctor_gagal_bila_kontrak_hilang(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path, SINORA_AI_CONTRACTS_DIR=str(tmp_path / "tidak-ada"))
    assert cli.main(["doctor"]) == 1
    assert "GAGAL" in capsys.readouterr().out


def test_doctor_pipeline_mewajibkan_redis(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path, SINORA_AI_JOBS_BACKEND="pipeline", SINORA_AI_MODE="real")
    monkeypatch.delenv("REDIS_URL", raising=False)
    assert cli.main(["doctor", "--json"]) == 1
    checks = {c["name"]: c for c in json.loads(capsys.readouterr().out)}
    assert not checks["redis"]["ok"]
    assert "REDIS_URL" in checks["redis"]["detail"]


def test_run_menolak_tahap_tidak_dikenal(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path)
    audio = tmp_path / "a.wav"
    audio.write_bytes(b"x")
    meta = tmp_path / "meta.json"
    meta.write_text("{}")
    code = cli.main(
        ["run", "--audio", str(audio), "--meta", str(meta), "--out", "o.json", "--stages", "asr"]
    )
    assert code == 2
    assert "tidak dikenal" in capsys.readouterr().err


@pytest.mark.gpu
def test_vram_rtx(capsys: pytest.CaptureFixture[str]) -> None:
    info = gpu.vram()
    assert info is not None
    assert info.total_mib > 1000
    assert info.free_mib <= info.total_mib


@pytest.mark.gpu
def test_doctor_melaporkan_cuda(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path)
    cli.main(["doctor", "--json"])
    checks: dict[str, Any] = {c["name"]: c for c in json.loads(capsys.readouterr().out)}
    assert checks["cuda"]["ok"]
    assert "VRAM bebas" in checks["cuda"]["detail"]
    assert sys.platform == "linux"


def test_doctor_memeriksa_cache_model_mesin_nyata(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path, SINORA_AI_REAL_ENGINES="asr,diarization,embedding,vad")
    cached = {"BAAI/bge-m3", "pyannote/speaker-diarization-community-1"}
    asked: list[str] = []

    def fake_cached(
        repo: str, cache_dir: Path | None = None, patterns: list[str] | None = None
    ) -> str | None:
        asked.append(repo)
        assert (patterns is not None) == ("whisper" in repo)  # whisper: hanya berkas miliknya
        return None if repo in cached else "belum ada di cache (LocalEntryNotFoundError)"

    monkeypatch.setattr(cli, "_hf_cached", fake_cached)
    assert cli.main(["doctor"]) == 1
    out = capsys.readouterr().out
    assert "[GAGAL] model_asr" in out and "large-v3-turbo" in out
    assert "[OK ] model_diarisasi" in out and "[OK ] model_embedding" in out
    assert "Belum siap: 2 pemeriksaan wajib gagal (model_asr, model_asr_live)." in out
    assert "BAAI/bge-m3" in asked

    cached.update(asked)
    assert cli.main(["doctor"]) == 0
    assert capsys.readouterr().out.rstrip().endswith("Siap.")


def test_doctor_tanpa_mesin_nyata_tidak_memeriksa_model(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    _env(monkeypatch, tmp_path, SINORA_AI_REAL_ENGINES="")
    monkeypatch.setattr(cli, "_hf_cached", lambda *a, **k: pytest.fail("tidak boleh diperiksa"))
    cli.main(["doctor", "--json"])
    names = {c["name"] for c in json.loads(capsys.readouterr().out)}
    assert not any(n.startswith("model_") for n in names)


@pytest.mark.parametrize(
    ("tags", "ok"),
    [(["qwen3.5:9b", "gemma4:12b"], True), (["gemma4:12b"], False)],
)
def test_doctor_ollama_memeriksa_tag_model(
    monkeypatch: pytest.MonkeyPatch, tags: list[str], ok: bool
) -> None:
    import httpx

    def fake_get(url: str, timeout: float) -> httpx.Response:
        body = {"models": [{"name": t} for t in tags]}
        return httpx.Response(200, json=body, request=httpx.Request("GET", url))

    monkeypatch.setattr(httpx, "get", fake_get)
    settings = cli._settings_for_doctor()
    check = cli._ollama_check(settings, False, "qwen3.5:9b")
    assert check.ok is ok
    assert ("ollama pull qwen3.5:9b" in check.detail) is not ok
    assert check.required or ok  # model hilang selalu membuat "Belum siap"


@pytest.mark.parametrize(
    ("env", "expected"),
    [
        ({"SINORA_AI_OLLAMA_URL": "http://gpu:11434/"}, "http://gpu:11434"),
        ({"OLLAMA_HOST": "http://ollama:11434"}, "http://ollama:11434"),  # nama di compose
        ({"OLLAMA_HOST": "ollama:11434"}, "http://ollama:11434"),  # gaya Ollama tanpa skema
        ({"SINORA_AI_OLLAMA_URL": "http://a:1", "OLLAMA_HOST": "b:2"}, "http://a:1"),
        ({}, "http://127.0.0.1:11434"),
    ],
)
def test_alamat_ollama_dari_env(
    monkeypatch: pytest.MonkeyPatch, env: dict[str, str], expected: str
) -> None:
    for key in ("SINORA_AI_OLLAMA_URL", "OLLAMA_HOST"):
        monkeypatch.delenv(key, raising=False)
    for key, value in env.items():
        monkeypatch.setenv(key, value)
    assert cli._settings_for_doctor().ollama_url == expected


# ---------- paket qwen-asr: terpasang belum berarti dapat diimpor ----------


def _qwen_cfg() -> Any:
    from sinora_ai.config import DEFAULT_CONFIG_DIR
    from sinora_ai.pipeline.config import load_pipeline_config

    return load_pipeline_config(
        DEFAULT_CONFIG_DIR, DEFAULT_CONFIG_DIR / "candidates" / "asr_qwen3.yaml", environ={}
    )


def _fake_qwen(monkeypatch: pytest.MonkeyPatch, tmp_path: Path, init: str) -> None:
    pkg = tmp_path / "qwen_asr"
    pkg.mkdir()
    (pkg / "__init__.py").write_text(init)
    monkeypatch.syspath_prepend(str(tmp_path))
    monkeypatch.delitem(sys.modules, "qwen_asr", raising=False)


@pytest.mark.parametrize(
    ("init", "ok", "needle"),
    [
        ("VALUE = 1\n", True, "dapat diimpor"),
        # kasus nyata: transformers 5.x mengubah check_model_inputs() sehingga impor gagal
        ("raise TypeError('check_model_inputs() missing 1 required positional argument')\n",
         False, "TypeError: check_model_inputs()"),
    ],
)  # fmt: skip
def test_doctor_paket_qwen_harus_dapat_diimpor(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, init: str, ok: bool, needle: str
) -> None:
    _fake_qwen(monkeypatch, tmp_path, init)
    monkeypatch.setattr(cli, "_hf_cached", lambda *a, **k: None)
    checks = {c.name: c for c in cli._model_checks(cli._settings_for_doctor(), _qwen_cfg(),
                                                   frozenset({"asr"}))}  # fmt: skip
    check = checks["paket_qwen_asr"]
    assert check.ok is ok and needle in check.detail
    assert check.required  # penantang dipilih → pemeriksaan wajib
    if not ok:
        assert "venv terpisah" in check.detail


def test_doctor_paket_qwen_tidak_terpasang(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(cli.importlib.util, "find_spec", lambda name, *a: None)
    monkeypatch.setattr(cli, "_hf_cached", lambda *a, **k: None)
    checks = {c.name: c for c in cli._model_checks(cli._settings_for_doctor(), _qwen_cfg(),
                                                   frozenset({"asr"}))}  # fmt: skip
    assert not checks["paket_qwen_asr"].ok
    assert "belum terpasang" in checks["paket_qwen_asr"].detail


def test_doctor_tanpa_penantang_qwen_tidak_memeriksa_paket(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    from sinora_ai.config import DEFAULT_CONFIG_DIR
    from sinora_ai.pipeline.config import load_pipeline_config

    monkeypatch.setattr(cli, "_hf_cached", lambda *a, **k: None)
    cfg = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    names = {c.name for c in cli._model_checks(cli._settings_for_doctor(), cfg, frozenset({"asr"}))}
    assert "paket_qwen_asr" not in names
