"""Fixture bersama: aplikasi mock, pembuat token, validator skema kontrak, WAV sintetis."""

from __future__ import annotations

import io
import json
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

SECRET = "rahasia-uji-" + "0" * 52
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
    secret: str = SECRET,
) -> str:
    now = int(time.time()) + iat_offset
    claims: dict[str, Any] = {"sub": sub, "scope": scope, "exp": now + ttl}
    if include_iat:
        claims["iat"] = now
    return jwt.encode(claims, secret, algorithm="HS256")


def bearer(token: str) -> dict[str, str]:
    return {"Authorization": f"Bearer {token}"}


SECRET_HEADERS = bearer(SECRET)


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
        "shared_secret": SECRET,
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
    **overrides: Any,
) -> Iterator[TestClient]:
    transport = callback_transport or httpx.MockTransport(recorder.handler)
    app = create_app(make_settings(tmp_path, **overrides), transport)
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


def upload_ready(
    client: TestClient, data: bytes | None = None, meeting: str = MEETING, parts: int = 3
) -> dict[str, Any]:
    """Alur lengkap create → PUT → complete. Mengembalikan UploadStatus ready."""
    payload = wav_bytes() if data is None else data
    headers = bearer(make_token(sub=meeting))
    created = client.post(
        "/v1/uploads",
        json={
            "meeting_id": meeting,
            "filename": "rapat.wav",
            "mime": "audio/wav",
            "size_bytes": len(payload),
        },
        headers=headers,
    )
    assert created.status_code == 201, created.text
    upload_id = created.json()["upload_id"]
    chunks = split(payload, parts)
    for no, chunk in enumerate(chunks, start=1):
        r = client.put(f"/v1/uploads/{upload_id}/parts/{no}", content=chunk, headers=headers)
        assert r.status_code == 200, r.text
    done = client.post(
        f"/v1/uploads/{upload_id}/complete", json={"total_parts": len(chunks)}, headers=headers
    )
    assert done.status_code == 200, done.text
    result: dict[str, Any] = done.json()
    return result


def job_request(upload_id: str, title: str = "Rapat Koordinasi", **over: Any) -> dict[str, Any]:
    body: dict[str, Any] = json.loads(
        (CONTRACTS / "fixtures" / "ai_job_request.example.json").read_text(encoding="utf-8")
    )
    body["upload_id"] = upload_id
    body["meeting"]["title"] = title
    body["callback_url"] = CALLBACK_URL
    body.update(over)
    return body
