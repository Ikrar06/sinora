"""Integrasi dengan ffmpeg/ffprobe asli memakai contracts/fixtures/sample_meeting_30s.wav.

Dilewati otomatis jika ffmpeg atau ffprobe tidak ada. Jalankan: uv run pytest -m ffmpeg
"""

import hashlib
import json
import subprocess
from collections.abc import Iterator
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient

from tests.conftest import (
    CONTRACTS,
    CallbackRecorder,
    app_client,
    complete,
    playback_url,
    upload_parts,
    upload_status,
    validate_contract,
    validate_error,
    wait_for,
)

pytestmark = pytest.mark.ffmpeg

SAMPLE = CONTRACTS / "fixtures" / "sample_meeting_30s.wav"
SAMPLE_MS = 32_974


def _ffmpeg(*args: str) -> None:
    subprocess.run(["ffmpeg", "-nostdin", "-v", "error", "-y", *args], check=True, timeout=120)


def _ffprobe(path: Path) -> dict[str, Any]:
    out = subprocess.run(
        ["ffprobe", "-v", "error", "-print_format", "json", "-show_format", "-show_streams",
         str(path)],
        check=True, capture_output=True, timeout=60,
    ).stdout  # fmt: skip
    info: dict[str, Any] = json.loads(out)
    return info


@pytest.fixture
def real(tmp_path: Path) -> Iterator[TestClient]:
    with app_client(tmp_path, CallbackRecorder(), mode="real") as client:
        yield client


def _ready(client: TestClient, data: bytes, mime: str, parts: int = 2) -> dict[str, Any]:
    upload_id = upload_parts(client, data, parts=parts, mime=mime)
    r = complete(client, upload_id, parts)
    assert r.status_code == 200, r.text
    validate_contract(r.json(), "upload_status.schema.json")
    body: dict[str, Any] = r.json()
    return body


def test_sample_wav_dua_bagian(real: TestClient, tmp_path: Path) -> None:
    data = SAMPLE.read_bytes()
    body = _ready(real, data, "audio/wav", parts=2)
    assert body["status"] == "ready"
    assert abs(body["duration_ms"] - SAMPLE_MS) <= 50
    assert body["sha256"] == hashlib.sha256(data).hexdigest()
    assert body["received_parts"] == [1, 2]

    upload_id = body["upload_id"]
    wait_for(lambda: upload_status(real, upload_id)["playback_ready"], timeout=60)
    full = real.get(playback_url(upload_id))
    assert full.status_code == 200
    assert full.headers["content-type"] == "audio/mpeg"
    assert full.headers["etag"] == f'"{hashlib.sha256(full.content).hexdigest()}"'
    mp3 = tmp_path / "playback.mp3"
    mp3.write_bytes(full.content)
    info = _ffprobe(mp3)
    stream = info["streams"][0]
    assert stream["codec_name"] == "mp3"
    assert stream["channels"] == 1
    assert 60_000 <= int(stream["bit_rate"]) <= 68_000
    assert abs(float(info["format"]["duration"]) * 1000 - SAMPLE_MS) <= 200

    part = real.get(playback_url(upload_id), headers={"Range": "bytes=1000-1999"})
    assert part.status_code == 206
    assert part.content == full.content[1000:2000]
    assert part.headers["content-range"] == f"bytes 1000-1999/{len(full.content)}"


@pytest.mark.parametrize(
    ("ext", "mime", "args"),
    [
        ("webm", "audio/webm;codecs=opus", ["-c:a", "libopus", "-b:a", "32k", "-f", "webm"]),
        # WebM tanpa durasi di header, seperti hasil MediaRecorder Chrome
        ("webm", "audio/webm;codecs=opus", ["-c:a", "libopus", "-f", "webm", "-live", "1"]),
        ("m4a", "audio/mp4", ["-c:a", "aac", "-b:a", "48k", "-f", "ipod"]),
        ("ogg", "audio/ogg;codecs=opus", ["-c:a", "libopus", "-f", "ogg"]),
        ("mp3", "audio/mpeg", ["-c:a", "libmp3lame", "-b:a", "48k", "-f", "mp3"]),
    ],
    ids=["webm-opus", "webm-tanpa-durasi", "m4a-aac", "ogg-opus", "mp3"],
)
def test_format_browser_dan_hp(
    real: TestClient, tmp_path: Path, ext: str, mime: str, args: list[str]
) -> None:
    target = tmp_path / f"sample.{ext}"
    _ffmpeg("-i", str(SAMPLE), *args, str(target))
    body = _ready(real, target.read_bytes(), mime)
    assert abs(body["duration_ms"] - SAMPLE_MS) <= 150, body["duration_ms"]
    wait_for(lambda: upload_status(real, body["upload_id"])["playback_ready"], timeout=60)


def test_teks_bernama_wav_ditolak(real: TestClient) -> None:
    upload_id = upload_parts(real, b"ini bukan audio\n" * 100, parts=1)
    r = complete(real, upload_id, 1)
    validate_error(r, 422, "audio_decode_failed")
    assert upload_status(real, upload_id)["status"] == "failed"


def test_gambar_tanpa_audio_ditolak(real: TestClient, tmp_path: Path) -> None:
    image = tmp_path / "gambar.png"
    _ffmpeg("-f", "lavfi", "-i", "color=c=red:s=32x32", "-frames:v", "1", str(image))
    upload_id = upload_parts(real, image.read_bytes(), parts=1, mime="video/mp4")
    validate_error(complete(real, upload_id, 1), 422, "audio_decode_failed")


def test_video_tanpa_audio_ditolak(real: TestClient, tmp_path: Path) -> None:
    video = tmp_path / "video.mp4"
    _ffmpeg("-f", "lavfi", "-i", "color=c=blue:s=64x64:d=1", "-c:v", "mpeg4", str(video))
    upload_id = upload_parts(real, video.read_bytes(), parts=1, mime="video/mp4")
    r = complete(real, upload_id, 1)
    validate_error(r, 422, "audio_decode_failed")
    assert "tidak berisi audio" in r.json()["error"]["message"]


def test_pemutar_job_gabungan_dua_unggahan(real: TestClient, tmp_path: Path) -> None:
    """Kontrak 2.1: upload_ids digabung dengan dekode menjadi satu MP3 per job."""
    from tests.conftest import API_HEADERS, job_request, make_token

    wav = SAMPLE.read_bytes()
    webm = tmp_path / "lanjutan.webm"
    _ffmpeg("-i", str(SAMPLE), "-c:a", "libopus", "-f", "webm", "-live", "1", str(webm))
    ids = [
        _ready(real, wav, "audio/wav")["upload_id"],
        _ready(real, webm.read_bytes(), "audio/webm;codecs=opus")["upload_id"],
    ]
    body = job_request(ids[0])
    del body["upload_id"]
    body["upload_ids"] = ids
    job_id = real.post("/v1/jobs", json=body, headers=API_HEADERS).json()["job_id"]
    url = f"/v1/jobs/{job_id}/playback?token={make_token(scope='playback')}"
    wait_for(lambda: real.get(url).status_code == 200, timeout=60)
    mp3 = tmp_path / "gabungan.mp3"
    mp3.write_bytes(real.get(url).content)
    info = _ffprobe(mp3)
    assert info["streams"][0]["codec_name"] == "mp3"
    assert info["streams"][0]["channels"] == 1
    assert abs(float(info["format"]["duration"]) * 1000 - 2 * SAMPLE_MS) <= 400


def test_cli_run_penuh_dan_bertahap(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    """R7: `sinora-ai run` dengan orchestrator yang sama; --stages lalu lanjut dari checkpoint."""
    from sinora_ai import cli
    from tests.conftest import job_request

    monkeypatch.setenv("SINORA_AI_CONTRACTS_DIR", str(CONTRACTS))
    monkeypatch.setenv("SINORA_AI_MODE", "real")
    body = job_request("upl_x")
    meta = tmp_path / "meta.json"
    meta.write_text(json.dumps({k: body[k] for k in ("meeting", "glossary", "options")}))
    out = tmp_path / "hasil.json"
    base = ["run", "--audio", str(SAMPLE), "--meta", str(meta), "--out", str(out)]
    assert cli.main([*base, "--stages", "normalize,diarize"]) == 0
    partial = json.loads(out.read_text())
    assert partial["speakers"][0]["label"] == "SPK_1"
    work = next((tmp_path / "hasil.json.work" / "jobs").iterdir())
    wav = _ffprobe(work / "normalized.wav")
    assert wav["streams"][0]["sample_rate"] == "16000"
    assert wav["streams"][0]["channels"] == 1
    assert wav["streams"][0]["codec_name"] == "pcm_s16le"
    normalize_mtime = (work / "stage_normalize.json").stat().st_mtime_ns

    assert cli.main(base) == 0
    result = json.loads(out.read_text())
    validate_contract(result, "ai_result.schema.json")
    assert abs(result["audio"]["duration_ms"] - SAMPLE_MS) <= 50
    assert (work / "stage_normalize.json").stat().st_mtime_ns == normalize_mtime
