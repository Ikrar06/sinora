"""Integrasi backend pipeline dengan Redis + RQ + worker subprocess dan ffmpeg asli.

Butuh Redis di SINORA_AI_TEST_REDIS_URL (bawaan redis://127.0.0.1:6390/15); dilewati bila tak ada.

    docker run --rm -d --name sinora-redis-test -p 127.0.0.1:6390:6379 redis:7-alpine
    uv run pytest -m redis
    docker stop sinora-redis-test
"""

import os
import secrets
import signal
import subprocess
import sys
from collections.abc import Iterator
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient

from tests.conftest import (
    API_HEADERS,
    API_KEY,
    APP_URL,
    CALLBACK_SECRET,
    CONTRACTS,
    JWT_SECRET,
    TEST_REDIS_URL,
    CallbackRecorder,
    app_client,
    complete,
    job_request,
    make_token,
    upload_parts,
    validate_contract,
    wait_for,
)

pytestmark = [pytest.mark.redis, pytest.mark.ffmpeg]

SAMPLE = CONTRACTS / "fixtures" / "sample_meeting_30s.wav"
SERVICE_DIR = Path(__file__).resolve().parents[2]


@pytest.fixture
def queue_name() -> Iterator[str]:
    from redis import Redis

    redis = Redis.from_url(TEST_REDIS_URL)
    redis.flushdb()  # database khusus tes
    yield "sinora-uji-" + secrets.token_hex(4)
    redis.flushdb()


def _worker_env(tmp_path: Path, queue: str, **extra: str) -> dict[str, str]:
    env = {
        "PATH": os.environ["PATH"],
        "HOME": os.environ.get("HOME", "/tmp"),
        "AI_API_KEY": API_KEY,
        "AI_JWT_SECRET": JWT_SECRET,
        "AI_CALLBACK_SECRET": CALLBACK_SECRET,
        "APP_URL": APP_URL,
        "SINORA_AI_MODE": "real",
        "SINORA_AI_JOBS_BACKEND": "pipeline",
        "REDIS_URL": TEST_REDIS_URL,
        "SINORA_AI_QUEUE_NAME": queue,
        "SINORA_AI_DATA_DIR": str(tmp_path / "data"),
        "SINORA_AI_CONTRACTS_DIR": str(CONTRACTS),
        "SINORA_AI_CALLBACK_RETRIES": "0",
        "SINORA_AI_CALLBACK_DRAIN_SECONDS": "2",
        "SINORA_AI_WORKER_LOCK_TTL_SECONDS": "6",
    }
    env.update(extra)
    return env


def _start_worker(tmp_path: Path, queue: str, **extra: str) -> subprocess.Popen[bytes]:
    return subprocess.Popen(
        [sys.executable, "-m", "sinora_ai.worker.run"],
        cwd=SERVICE_DIR,
        env=_worker_env(tmp_path, queue, **extra),
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        start_new_session=True,  # grup proses sendiri: worker induk + proses anak job
    )


def _children(pid: int) -> list[int]:
    """Proses anak langsung (RQ memindahkan proses job ke session sendiri lewat setsid)."""
    kids = []
    for stat in Path("/proc").glob("[0-9]*/stat"):
        try:
            fields = stat.read_text().rsplit(")", 1)[1].split()
        except OSError:
            continue
        if int(fields[1]) == pid:
            kids.append(int(stat.parent.name))
    return kids


def _stop(proc: subprocess.Popen[bytes], sig: int = signal.SIGTERM) -> str:
    if proc.poll() is None:
        if sig == signal.SIGKILL:
            for child in _children(proc.pid):  # simulasi mesin/container mati total
                os.kill(child, signal.SIGKILL)
        os.killpg(proc.pid, sig)
    out, _ = proc.communicate(timeout=20)
    return out.decode(errors="replace")


def _api(tmp_path: Path, queue: str) -> Any:
    return app_client(
        tmp_path,
        CallbackRecorder(),
        mode="real",
        jobs_backend="pipeline",
        redis_url=TEST_REDIS_URL,
        queue_name=queue,
    )


def _submit(client: TestClient, title: str = "Rapat Uji Redis") -> str:
    upload_id = upload_parts(client, SAMPLE.read_bytes(), parts=2)
    assert complete(client, upload_id, 2).status_code == 200
    body = job_request(upload_id, title, callback_url="http://127.0.0.1:9/cb")
    r = client.post("/v1/jobs", json=body, headers=API_HEADERS)
    assert r.status_code == 202, r.text
    job_id: str = r.json()["job_id"]
    return job_id


def _status(client: TestClient, job_id: str) -> dict[str, Any]:
    body: dict[str, Any] = client.get(f"/v1/jobs/{job_id}", headers=API_HEADERS).json()
    validate_contract(body, "ai_job_status.schema.json")
    return body


def test_end_to_end_redis_worker(tmp_path: Path, queue_name: str) -> None:
    worker = _start_worker(tmp_path, queue_name)
    try:
        with _api(tmp_path, queue_name) as client:
            job_id = _submit(client)
            wait_for(lambda: _status(client, job_id)["status"] == "succeeded", timeout=60)
            result = client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS).json()
            validate_contract(result, "ai_result.schema.json")
            assert abs(result["audio"]["duration_ms"] - 32974) <= 100
            url = f"/v1/jobs/{job_id}/playback?token={make_token(scope='playback')}"
            playback = client.get(url)
            assert playback.status_code == 200
            assert playback.headers["content-type"] == "audio/mpeg"
    finally:
        log = _stop(worker)
    assert "job yatim" not in log


def test_worker_kedua_ditolak(tmp_path: Path, queue_name: str) -> None:
    from redis import Redis

    first = _start_worker(tmp_path, queue_name)
    try:
        wait_for(lambda: Redis.from_url(TEST_REDIS_URL).get("sinora:worker:lock") is not None)
        second = _start_worker(tmp_path, queue_name)
        assert second.wait(timeout=30) == 3
        assert "Hanya satu worker" in _stop(second)
    finally:
        _stop(first)


def test_worker_dimatikan_di_tengah_job_lalu_retry(tmp_path: Path, queue_name: str) -> None:
    slow = {"SINORA_AI_STUB_STAGE_SECONDS": "1.5"}
    worker = _start_worker(tmp_path, queue_name, **slow)
    with _api(tmp_path, queue_name) as client:
        job_id = _submit(client)
        wait_for(lambda: _status(client, job_id)["stage"] == "transcribe", timeout=60)
        _stop(worker, signal.SIGKILL)  # worker induk dan proses anak job mati mendadak
        stuck = _status(client, job_id)
        assert (stuck["status"], stuck["stage"]) == ("running", "transcribe")
        folder = tmp_path / "data" / "jobs" / job_id
        normalize_mtime = (folder / "stage_normalize.json").stat().st_mtime_ns

        restarted = _start_worker(tmp_path, queue_name)  # mengambil alih kunci proses mati
        try:
            wait_for(lambda: _status(client, job_id)["status"] == "failed", timeout=30)
            failed = _status(client, job_id)
            assert failed["error"]["code"] == "INTERNAL"
            assert failed["error"]["stage"] == "transcribe"

            retry = client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS)
            assert retry.status_code == 202
            assert retry.json()["job_id"] == job_id
            wait_for(lambda: _status(client, job_id)["status"] == "succeeded", timeout=60)
            done = _status(client, job_id)
            assert done["seq"] > failed["seq"]
            assert (folder / "stage_normalize.json").stat().st_mtime_ns == normalize_mtime
            assert (folder / "stage_transcribe.json").exists()
        finally:
            log = _stop(restarted)
    assert "mengambil alih kunci" in log
    assert "job yatim ditandai gagal" in log
