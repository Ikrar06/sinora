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
