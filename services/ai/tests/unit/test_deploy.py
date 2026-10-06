"""Berkas deploy PC GPU (deploy/): sintaks skrip, port hanya 127.0.0.1, rahasia di luar repo."""

from __future__ import annotations

import configparser
import json
import os
import subprocess
from pathlib import Path

import pytest

DEPLOY = Path(__file__).resolve().parents[2] / "deploy"
UNITS = sorted((DEPLOY / "systemd").glob("*.service"))


@pytest.mark.parametrize("script", ["funnel.sh", "install.sh", "update.sh"])
def test_skrip_bash_valid_dan_dapat_dijalankan(script: str) -> None:
    path = DEPLOY / script
    assert path.stat().st_mode & 0o111
    assert subprocess.run(["bash", "-n", str(path)], capture_output=True).returncode == 0


def _unit(path: Path) -> configparser.ConfigParser:
    cp = configparser.ConfigParser(strict=False, interpolation=None)
    cp.optionxform = str  # type: ignore[assignment,method-assign]
    cp.read_string(path.read_text())
    return cp


def test_unit_systemd_lengkap_dan_hanya_lokal() -> None:
    names = {p.stem for p in UNITS}
    assert names == {"sinora-ai-api", "sinora-ai-worker", "sinora-ai-redis"}
    for path in UNITS:
        unit = _unit(path)
        start = unit["Service"]["ExecStart"]
        assert unit["Install"]["WantedBy"] == "default.target"  # service pengguna
        assert "0.0.0.0" not in start
        if path.stem != "sinora-ai-redis":
            assert unit["Service"]["EnvironmentFile"] == "%h/.config/sinora-ai/ai.env"
    assert (
        "--host 127.0.0.1 --port 8100"
        in _unit(DEPLOY / "systemd/sinora-ai-api.service")["Service"]["ExecStart"]
    )
    assert (
        "-p 127.0.0.1:6390:6379"
        in _unit(DEPLOY / "systemd/sinora-ai-redis.service")["Service"]["ExecStart"]
    )


def test_funnel_port_8443_dan_bisa_dimatikan() -> None:
    text = (DEPLOY / "funnel.sh").read_text()
    assert 'PORT_PUBLIK="${SINORA_AI_FUNNEL_PORT:-8443}"' in text
    assert "http://127.0.0.1:8100" in text
    assert 'tailscale funnel --https="$PORT_PUBLIK" off' in text


def test_install_menulis_rahasia_kuat_di_luar_repo() -> None:
    text = (DEPLOY / "install.sh").read_text()
    assert 'CONF="$HOME/.config/sinora-ai"' in text
    assert "umask 077" in text
    assert text.count("$(openssl rand -hex 32)") == 3  # tiga rahasia terpisah, 256 bit
    assert "tidak ditimpa" in text  # rahasia lama tidak tertimpa saat dipasang ulang


def _update(
    tmp_path: Path, job_status: str | None, redis_url: str | None = None
) -> subprocess.CompletedProcess[str]:
    data = tmp_path / "data"
    if job_status is not None:
        job = data / "jobs" / "job_x"
        job.mkdir(parents=True)
        (job / "job.json").write_text(json.dumps({"status": job_status}))
    env = {
        "PATH": os.environ["PATH"],
        "HOME": str(tmp_path),
        "SINORA_AI_ENV_FILE": str(tmp_path / "tidak-ada.env"),
        "SINORA_AI_DATA_DIR": str(data),
        "SINORA_REPO": str(tmp_path),
    }
    if redis_url:
        env["REDIS_URL"] = redis_url
    return subprocess.run(
        ["bash", str(DEPLOY / "update.sh"), "--cek"], env=env, capture_output=True, text=True
    )


@pytest.mark.parametrize("status", ["running", "queued"])
def test_update_menolak_bila_ada_job_aktif(tmp_path: Path, status: str) -> None:
    done = _update(tmp_path, status)
    assert done.returncode == 1
    assert "Ditolak" in done.stderr and "1 job aktif atau antre" in done.stderr


@pytest.mark.parametrize("status", [None, "succeeded", "failed"])
def test_update_aman_bila_tidak_ada_job_aktif(tmp_path: Path, status: str | None) -> None:
    done = _update(tmp_path, status)
    assert done.returncode == 0, done.stderr
    assert "Aman" in done.stdout


def test_update_urutan_aman_doctor_sebelum_restart() -> None:
    text = (DEPLOY / "update.sh").read_text()
    assert "git pull --ff-only" in text  # tidak pernah merge atau menimpa
    steps = [
        'sebab="$(sibuk)"',
        "\ngit pull --ff-only",
        "\nuv sync --extra gpu",
        "uv run --no-sync sinora-ai doctor",
        "\nsystemctl --user restart",
    ]
    positions = [text.index(step) for step in steps]
    assert positions == sorted(positions)  # cek sibuk → pull → sync → doctor → restart
    assert "sinora-ai-api sinora-ai-worker" in text


def test_update_cabang_redis_dijalankan_dan_peringatan_bila_tidak_terjangkau(
    tmp_path: Path,
) -> None:
    # Cabang ini pernah gagal diurai bash (heredoc di dalam $(...)) dan lolos `bash -n`.
    done = _update(tmp_path, None, redis_url="redis://127.0.0.1:1/0")
    assert done.returncode == 0, done.stderr
    assert "syntax error" not in done.stderr
    assert "Redis tidak terjangkau" in done.stderr
