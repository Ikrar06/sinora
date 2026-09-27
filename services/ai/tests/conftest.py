"""Fixture bersama: aplikasi mock, pembuat token, validator skema kontrak, WAV sintetis."""

from __future__ import annotations

import asyncio
import io
import json
import os
import shutil
import threading
import time
import wave
from collections.abc import Callable, Iterator
from contextlib import contextmanager
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

import httpx
import jwt
import pytest
import yaml
from fastapi.testclient import TestClient
from jsonschema import Draft202012Validator
from referencing import Registry, Resource

from sinora_ai.api.main import create_app
from sinora_ai.config import DEFAULT_CONTRACTS_DIR, Settings
from sinora_ai.uploads.media import CommandResult, CommandRunner, CommandTimeout

# Kontrak 2.1: tiga rahasia terpisah.
JWT_SECRET = "rahasia-jwt-uji-" + "0" * 48
API_KEY = "kunci-api-uji-" + "1" * 50
CALLBACK_SECRET = "rahasia-callback-uji-" + "2" * 43
APP_URL = "http://localhost:8000"
MEETING = "01J8Z6Q4X1ABCDEF1234567890"
OTHER_MEETING = "01J8Z6Q4X1ZZZZZZZZZZZZZZZZ"
CONTRACTS = DEFAULT_CONTRACTS_DIR
CALLBACK_URL = "http://web.test/api/internal/ai/callback"


# ---------- kontrak ----------


def _registry() -> Registry:
    resources = []
    for path in sorted((CONTRACTS / "schemas").glob("*.schema.json")):
        schema = json.loads(path.read_text(encoding="utf-8"))
        resource = Resource.from_contents(schema)
        resources.append((schema["$id"], resource))
        resources.append((path.name, resource))
    return Registry().with_resources(resources)


REGISTRY = _registry()


def validate_contract(instance: Any, schema_file: str) -> None:
    """Validasi instance terhadap contracts/schemas/<schema_file>; gagal → AssertionError rinci."""
    schema = json.loads((CONTRACTS / "schemas" / schema_file).read_text(encoding="utf-8"))
    validator = Draft202012Validator(
        schema, registry=REGISTRY, format_checker=Draft202012Validator.FORMAT_CHECKER
    )
    errors = sorted(validator.iter_errors(instance), key=lambda e: list(e.path))
    assert not errors, f"{schema_file}: " + "; ".join(
        f"{list(e.path)}: {e.message}" for e in errors
    )


def openapi() -> dict[str, Any]:
    spec: dict[str, Any] = yaml.safe_load(
        (CONTRACTS / "openapi" / "ai-service.yaml").read_text(encoding="utf-8")
    )
    return spec


def validate_error(response: httpx.Response, status: int, code: str) -> None:
    assert response.status_code == status, response.text
    body = response.json()
    assert body["error"]["code"] == code, body
    error_schema = openapi()["components"]["schemas"]["Error"]
    Draft202012Validator(error_schema).validate(body)


# ---------- token ----------


def make_token(
    scope: str = "upload",
    sub: str = MEETING,
    ttl: int = 900,
    iat_offset: int = 0,
    include_iat: bool = True,
    secret: str = JWT_SECRET,
) -> str:
    now = int(time.time()) + iat_offset
    claims: dict[str, Any] = {"sub": sub, "scope": scope, "exp": now + ttl}
    if include_iat:
        claims["iat"] = now
    return jwt.encode(claims, secret, algorithm="HS256")


def bearer(token: str) -> dict[str, str]:
    return {"Authorization": f"Bearer {token}"}


API_HEADERS = bearer(API_KEY)


# ---------- audio ----------


def wav_bytes(seconds: float = 1.0, rate: int = 16000) -> bytes:
    buf = io.BytesIO()
    with wave.open(buf, "wb") as wav:
        wav.setnchannels(1)
        wav.setsampwidth(2)
        wav.setframerate(rate)
        wav.writeframes(b"\x00\x01" * int(seconds * rate))
    return buf.getvalue()


def split(data: bytes, n: int) -> list[bytes]:
    size = -(-len(data) // n)
    return [data[i : i + size] for i in range(0, len(data), size)]


# ---------- callback ----------


@dataclass
class CallbackRecorder:
    fail_first: int = 0
    requests: list[httpx.Request] = field(default_factory=list)
    _lock: threading.Lock = field(default_factory=threading.Lock)

    def handler(self, request: httpx.Request) -> httpx.Response:
        with self._lock:
            self.requests.append(request)
            count = len(self.requests)
        if count <= self.fail_first:
            return httpx.Response(500)
        return httpx.Response(204)

    def payloads(self) -> list[dict[str, Any]]:
        with self._lock:
            return [json.loads(r.content) for r in self.requests]

    def events(self) -> list[tuple[str, str]]:
        return [(p["event"], p["stage"]) for p in self.payloads()]


# ---------- aplikasi ----------


def make_settings(tmp_path: Path, **overrides: Any) -> Settings:
    values: dict[str, Any] = {
        "mode": "mock",
        "api_key": API_KEY,
        "jwt_secret": JWT_SECRET,
        "callback_secret": CALLBACK_SECRET,
        "app_url": APP_URL,
        "data_dir": tmp_path / "data",
        "contracts_dir": CONTRACTS,
        "mock_stage_seconds": 0.01,
        "mock_live_interval_seconds": 0.01,
        "callback_retries": 2,
        "callback_backoff_seconds": 0.0,
    }
    values.update(overrides)
    return Settings(**values)


@pytest.fixture
def recorder() -> CallbackRecorder:
    return CallbackRecorder()


@contextmanager
def app_client(
    tmp_path: Path,
    recorder: CallbackRecorder,
    callback_transport: httpx.AsyncBaseTransport | None = None,
    command_runner: CommandRunner | None = None,
    enqueue: Callable[[str], None] | None = None,
    **overrides: Any,
) -> Iterator[TestClient]:
    transport = callback_transport or httpx.MockTransport(recorder.handler)
    app = create_app(make_settings(tmp_path, **overrides), transport, command_runner, enqueue)
    with TestClient(app) as test_client:
        yield test_client


@pytest.fixture
def client(tmp_path: Path, recorder: CallbackRecorder) -> Iterator[TestClient]:
    with app_client(tmp_path, recorder) as test_client:
        yield test_client


def wait_for(predicate: Callable[[], bool], timeout: float = 5.0) -> None:
    deadline = time.monotonic() + timeout
    while time.monotonic() < deadline:
        if predicate():
            return
        time.sleep(0.01)
    raise AssertionError("kondisi tidak tercapai dalam batas waktu")


def upload_parts(
    client: TestClient,
    data: bytes,
    meeting: str = MEETING,
    parts: int = 3,
    mime: str = "audio/wav",
    filename: str = "rapat.wav",
) -> str:
    """create → PUT semua bagian. Mengembalikan upload_id (status receiving)."""
    headers = bearer(make_token(sub=meeting))
    created = client.post(
        "/v1/uploads",
        json={"meeting_id": meeting, "filename": filename, "mime": mime, "size_bytes": len(data)},
        headers=headers,
    )
    assert created.status_code == 201, created.text
    upload_id: str = created.json()["upload_id"]
    for no, chunk in enumerate(split(data, parts), start=1):
        r = client.put(f"/v1/uploads/{upload_id}/parts/{no}", content=chunk, headers=headers)
        assert r.status_code == 200, r.text
    return upload_id


def complete(client: TestClient, upload_id: str, total: int, meeting: str = MEETING) -> Any:
    return client.post(
        f"/v1/uploads/{upload_id}/complete",
        json={"total_parts": total},
        headers=bearer(make_token(sub=meeting)),
    )


def upload_ready(
    client: TestClient, data: bytes | None = None, meeting: str = MEETING, parts: int = 3
) -> dict[str, Any]:
    """Alur lengkap create → PUT → complete. Mengembalikan UploadStatus ready."""
    payload = wav_bytes() if data is None else data
    upload_id = upload_parts(client, payload, meeting, parts)
    done = complete(client, upload_id, len(split(payload, parts)), meeting)
    assert done.status_code == 200, done.text
    result: dict[str, Any] = done.json()
    return result


def upload_status(client: TestClient, upload_id: str, meeting: str = MEETING) -> dict[str, Any]:
    r = client.get(f"/v1/uploads/{upload_id}", headers=bearer(make_token(sub=meeting)))
    assert r.status_code == 200, r.text
    body: dict[str, Any] = r.json()
    validate_contract(body, "upload_status.schema.json")
    return body


def playback_url(upload_id: str, meeting: str = MEETING) -> str:
    return f"/v1/uploads/{upload_id}/playback?token={make_token(scope='playback', sub=meeting)}"


# ---------- ffmpeg palsu ----------

FAKE_MP3 = b"ID3\x03\x00" + bytes(range(256)) * 40
WAV_PROBE: dict[str, Any] = {
    "format": {"format_name": "wav", "duration": "32.973500"},
    "streams": [{"codec_type": "audio", "codec_name": "pcm_s16le"}],
}


@dataclass
class FakeMedia:
    """CommandRunner palsu: ffprobe, pengukuran durasi, dan konversi MP3 tanpa ffmpeg asli."""

    probe: dict[str, Any] | None = field(default_factory=lambda: json.loads(json.dumps(WAV_PROBE)))
    probe_stdout: bytes | None = None
    probe_rc: int = 0
    measure_stdout: bytes = b"out_time_us=4200000\nprogress=continue\nout_time_us=5000000\n"
    measure_rc: int = 0
    transcode_rc: int = 0
    timeout_for: set[str] = field(default_factory=set)
    delay: float = 0.0
    gate: threading.Event | None = None
    calls: list[list[str]] = field(default_factory=list)
    active: int = 0
    max_active: int = 0

    @staticmethod
    def kind(argv: list[str]) -> str:
        if argv[0].endswith("ffprobe"):
            return "probe"
        return "measure" if "-progress" in argv else "transcode"

    async def run(self, argv: Any, timeout: float) -> CommandResult:
        args = list(argv)
        self.calls.append(args)
        self.active += 1
        self.max_active = max(self.max_active, self.active)
        try:
            kind = self.kind(args)
            if kind in self.timeout_for:
                raise CommandTimeout(f"{args[0]} melewati batas {timeout:g} detik")
            if self.delay:
                await asyncio.sleep(self.delay)
            if kind == "probe":
                out = self.probe_stdout
                if out is None:
                    out = json.dumps(self.probe).encode()
                return CommandResult(self.probe_rc, out, b"")
            if kind == "measure":
                return CommandResult(self.measure_rc, self.measure_stdout, b"")
            while self.gate is not None and not self.gate.is_set():
                await asyncio.sleep(0.005)  # dapat dibatalkan saat aplikasi ditutup
            if self.transcode_rc == 0:
                Path(args[-1]).write_bytes(FAKE_MP3)
            return CommandResult(self.transcode_rc, b"", b"galat palsu")
        finally:
            self.active -= 1


def has_ffmpeg() -> bool:
    return shutil.which("ffmpeg") is not None and shutil.which("ffprobe") is not None


TEST_REDIS_URL = os.environ.get("SINORA_AI_TEST_REDIS_URL", "redis://127.0.0.1:6390/15")


def has_redis() -> bool:
    try:
        from redis import Redis

        return bool(Redis.from_url(TEST_REDIS_URL, socket_connect_timeout=0.5).ping())
    except Exception:
        return False


def has_cuda() -> bool:
    try:
        import torch

        return bool(torch.cuda.is_available())
    except ImportError:
        return False


TEST_OLLAMA_URL = os.environ.get("SINORA_AI_OLLAMA_URL", "http://127.0.0.1:11434")


def has_ollama() -> bool:
    try:
        return httpx.get(f"{TEST_OLLAMA_URL.rstrip('/')}/api/tags", timeout=1.0).is_success
    except httpx.HTTPError:
        return False


def pytest_collection_modifyitems(config: pytest.Config, items: list[pytest.Item]) -> None:
    checks = {
        "llm": (has_ollama, f"Ollama tidak terjangkau di {TEST_OLLAMA_URL}"),
        "ffmpeg": (has_ffmpeg, "ffmpeg/ffprobe tidak ditemukan"),
        "redis": (has_redis, f"Redis tidak terjangkau di {TEST_REDIS_URL}"),
        "gpu": (has_cuda, "torch atau CUDA tidak tersedia (uv sync --extra gpu)"),
    }
    for marker, (probe, reason) in checks.items():
        marked = [item for item in items if marker in item.keywords]
        if marked and not probe():
            for item in marked:
                item.add_marker(pytest.mark.skip(reason=reason))


def job_request(upload_id: str, title: str = "Rapat Koordinasi", **over: Any) -> dict[str, Any]:
    body: dict[str, Any] = json.loads(
        (CONTRACTS / "fixtures" / "ai_job_request.example.json").read_text(encoding="utf-8")
    )
    body["upload_id"] = upload_id
    body["meeting"]["title"] = title
    body["callback_url"] = CALLBACK_URL
    body.update(over)
    return body
