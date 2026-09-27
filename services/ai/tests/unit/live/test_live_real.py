"""Sesi /v1/live dengan ASR nyata (tiruan) dan penanda sesi live di Redis (R5.9, R5.10)."""

from __future__ import annotations

import asyncio
import json
from collections.abc import Iterator
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient
from starlette.websockets import WebSocketDisconnect

from sinora_ai.api.routes_live import LiveRuntime, build_live_runtime
from sinora_ai.live.flag import KEY, LiveFlag, wait_until_idle
from sinora_ai.live.segmenter import LiveConfig
from tests.conftest import (
    APP_URL,
    CallbackRecorder,
    app_client,
    make_settings,
    make_token,
    validate_contract,
)
from tests.fakes import silence_pcm, tone_pcm

ORIGIN = {"origin": APP_URL}
LIVE_URL = f"/v1/live?token={make_token(scope='live')}"
Client = tuple[TestClient, "FakeRedis", "WordAsr"]


class FakeRedis:
    def __init__(self) -> None:
        self.data: dict[str, int] = {}
        self.ttl: dict[str, int] = {}

    def incr(self, key: str) -> int:
        self.data[key] = self.data.get(key, 0) + 1
        return self.data[key]

    def decr(self, key: str) -> int:
        self.data[key] = self.data.get(key, 0) - 1
        return self.data[key]

    def expire(self, key: str, ttl: int) -> bool:
        self.ttl[key] = ttl
        return True

    def get(self, key: str) -> Any:
        return None if key not in self.data else str(self.data[key]).encode()

    def delete(self, key: str) -> int:
        return 1 if self.data.pop(key, None) is not None else 0


class WordAsr:
    name = "asr-uji"

    def __init__(self) -> None:
        self.calls = 0

    def transcribe(self, pcm: bytes) -> str:
        self.calls += 1
        words = ["iye", "pak", "anggaran", "sudah", "masuk", "ji", "tinggal", "verifikasi"]
        return " ".join(words[: max(1, len(pcm) // 16000)])


@pytest.fixture
def real_client(tmp_path: Path) -> Iterator[tuple[TestClient, FakeRedis, WordAsr]]:
    redis, asr = FakeRedis(), WordAsr()
    with app_client(tmp_path, CallbackRecorder()) as client:
        client.app.state.live_runtime = LiveRuntime(  # type: ignore[attr-defined]
            lambda: asr, LiveConfig(), -45.0, LiveFlag(redis)
        )
        yield client, redis, asr


def test_sesi_nyata_partial_final_dan_penanda(
    real_client: tuple[TestClient, FakeRedis, WordAsr],
) -> None:
    client, redis, asr = real_client
    url = f"/v1/live?token={make_token(scope='live')}"
    with client.websocket_connect(url, headers=ORIGIN) as ws:
        assert ws.receive_json() == {"type": "ready"}
        for _ in range(8):  # 2 detik ucapan
            ws.send_bytes(tone_pcm(250))
        assert redis.data[KEY] == 1  # penanda aktif selama sesi
        for _ in range(4):  # 1 detik hening → final
            ws.send_bytes(silence_pcm(250))
        messages = []
        while True:
            m = ws.receive_json()
            validate_contract(m, "live_messages.schema.json")
            messages.append(m)
            if m["type"] == "final":
                break
        assert [m["type"] for m in messages].count("partial") >= 1
        final = messages[-1]
        assert (final["start_ms"], final["end_ms"]) == (0, 2000)
        assert final["text"].startswith("iye")
        ws.send_bytes(b"\x00")  # frame ganjil
        err = ws.receive_json()
        assert (err["type"], err["code"]) == ("error", "frame_invalid")
        ws.send_text(json.dumps({"type": "stop"}))
        with pytest.raises(WebSocketDisconnect) as exc:
            while True:
                ws.receive_json()
        assert exc.value.code == 1000
    assert KEY not in redis.data  # penanda dilepas setelah sesi
    assert asr.calls >= 2


def test_stop_mengirim_final_ucapan_terbuka(
    real_client: tuple[TestClient, FakeRedis, WordAsr],
) -> None:
    client, _, _ = real_client
    with client.websocket_connect(
        f"/v1/live?token={make_token(scope='live')}", headers=ORIGIN
    ) as ws:
        ws.receive_json()
        for _ in range(3):
            ws.send_bytes(tone_pcm(250))
        ws.send_text(json.dumps({"type": "stop"}))
        messages = []
        with pytest.raises(WebSocketDisconnect):
            while True:
                messages.append(ws.receive_json())
        assert messages[-1]["type"] == "final"
        assert messages[-1]["end_ms"] == 750


def test_mesin_gagal_dimuat(tmp_path: Path) -> None:
    def broken() -> Any:
        raise RuntimeError("model tidak ada")

    with app_client(tmp_path, CallbackRecorder()) as client:
        runtime = LiveRuntime(broken, LiveConfig(), -45.0)
        client.app.state.live_runtime = runtime  # type: ignore[attr-defined]
        with client.websocket_connect(
            f"/v1/live?token={make_token(scope='live')}", headers=ORIGIN
        ) as ws:
            ws.receive_json()
            err = ws.receive_json()
            assert (err["type"], err["code"]) == ("error", "STT_FAILED")
            with pytest.raises(WebSocketDisconnect) as exc:
                ws.receive_json()
            assert exc.value.code == 1011


def test_build_live_runtime_hanya_mode_real_dengan_asr_nyata(tmp_path: Path) -> None:
    assert build_live_runtime(make_settings(tmp_path)) is None
    assert build_live_runtime(make_settings(tmp_path, mode="real")) is None
    runtime = build_live_runtime(make_settings(tmp_path, mode="real", real_engines="asr"))
    assert isinstance(runtime, LiveRuntime)
    assert runtime.flag is None  # tanpa REDIS_URL
    assert runtime.config.final_silence_ms == 700


def test_penanda_live_dan_penundaan_worker() -> None:
    redis = FakeRedis()
    flag = LiveFlag(redis, ttl_seconds=30)
    assert not flag.active()
    flag.enter()
    flag.enter()
    assert flag.active() and redis.ttl[KEY] == 30
    flag.leave()
    assert flag.active()

    async def release_later() -> None:
        await asyncio.sleep(0.05)
        flag.leave()

    async def scenario() -> None:
        waiter = asyncio.create_task(wait_until_idle(flag, 0.01, "job_uji"))
        await release_later()
        await asyncio.wait_for(waiter, 1)

    asyncio.run(scenario())
    assert not flag.active() and KEY not in redis.data
    redis.data[KEY] = 0
    assert not flag.active()
