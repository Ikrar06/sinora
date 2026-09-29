"""Berkas deploy PC GPU (deploy/): sintaks skrip, port hanya 127.0.0.1, rahasia di luar repo."""

from __future__ import annotations

import configparser
import subprocess
from pathlib import Path

import pytest

DEPLOY = Path(__file__).resolve().parents[2] / "deploy"
UNITS = sorted((DEPLOY / "systemd").glob("*.service"))


@pytest.mark.parametrize("script", ["funnel.sh", "install.sh"])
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
