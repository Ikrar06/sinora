"""WebSocket /v1/live (B6.3).

- Mode mock, atau mode real tanpa ASR nyata: naskah tetap (`mock/live_script.py`).
- Mode real dengan `asr` di `SINORA_AI_REAL_ENGINES`: frame PCM16LE 16 kHz mono dari browser
  diproses `live.segmenter.LiveSegmenter` dengan faster-whisper `small` (R5.10; penantang
  `live.engine: qwen3_asr`, misalnya `Qwen/Qwen3-ASR-0.6B`): `partial` sekitar
  tiap `live.partial_interval_ms`, `final` setelah hening `live.final_silence_ms`. Model dimuat
  sekali per proses dan dipakai bergantian oleh sesi (kunci). Selama sesi berjalan, penanda
  `sinora:live:active` di Redis (bila `REDIS_URL` ada) membuat worker batch menunda job baru.

Transkrip live hanya pratinjau dan tidak disimpan; transkrip resmi berasal dari job batch.
"""

from __future__ import annotations

import asyncio
import contextlib
import json
import logging
import time
from collections.abc import Callable
from typing import Any

from fastapi import APIRouter, WebSocket, WebSocketDisconnect

from sinora_ai.api.auth import check_scope, decode_token
from sinora_ai.config import Settings
from sinora_ai.errors import ApiError
from sinora_ai.live.flag import LiveFlag
from sinora_ai.live.segmenter import EnergyDetector, LiveConfig, LiveSegmenter, StreamingAsr
from sinora_ai.mock.live_script import SCRIPT, partial_of

log = logging.getLogger(__name__)
router = APIRouter(tags=["live"])

CLOSE_POLICY = 1008
CLOSE_ERROR = 1011
FLAG_REFRESH_SECONDS = 20.0


def build_live_runtime(settings: Settings) -> LiveRuntime | None:
    """`LiveRuntime` bila mode real dan `asr` nyata dipilih; selain itu None (naskah mock)."""
    from sinora_ai.engines.factory import parse_real_engines
    from sinora_ai.pipeline.config import load_pipeline_config

    if settings.mode != "real" or "asr" not in parse_real_engines(settings.real_engines):
        return None
    cfg = load_pipeline_config(settings.config_dir, settings.pipeline_config)
    live = cfg.live

    def load() -> StreamingAsr:
        if live.engine == "qwen3_asr":
            from sinora_ai.engines.qwen3_asr_engine import Qwen3AsrStreaming

            return Qwen3AsrStreaming(live.model, device=cfg.device, compute_type=live.compute_type)

        from sinora_ai.live.engine import FasterWhisperStreaming

        return FasterWhisperStreaming(
            live.model,
            device=cfg.device,
            compute_type=live.compute_type,
            download_root=settings.model_dir,
        )

    flag = None
    if settings.redis_url:
        from sinora_ai.worker.queue import connect

        flag = LiveFlag(connect(settings.redis_url))
    config = LiveConfig(
        partial_interval_ms=live.partial_interval_ms, final_silence_ms=live.final_silence_ms
    )
    return LiveRuntime(load, config, cfg.vad.min_rms_dbfs, flag)


class LiveRuntime:
    """Mesin live bersama satu proses API: pemuat ASR, kunci, konfigurasi, dan penanda Redis."""

    def __init__(
        self,
        loader: Callable[[], StreamingAsr],
        config: LiveConfig,
        min_rms_dbfs: float,
        flag: LiveFlag | None = None,
    ) -> None:
        self._loader = loader
        self._asr: StreamingAsr | None = None
        self.lock = asyncio.Lock()
        self.config = config
        self.min_rms_dbfs = min_rms_dbfs
        self.flag = flag

    async def asr(self) -> StreamingAsr:
        if self._asr is None:
            self._asr = await asyncio.to_thread(self._loader)
        return self._asr


async def _stream(ws: WebSocket, interval: float) -> None:
    offset = 0
    while True:
        for text, duration in SCRIPT:
            start, end = offset, offset + duration
            await ws.send_json(
                {
                    "type": "partial",
                    "text": partial_of(text),
                    "start_ms": start,
                    "end_ms": start + duration // 2,
                }
            )
            await asyncio.sleep(interval)
            await ws.send_json({"type": "final", "text": text, "start_ms": start, "end_ms": end})
            await asyncio.sleep(interval)
            offset = end


def _is_stop(text: str) -> bool:
    with contextlib.suppress(ValueError, AttributeError):
        return bool(json.loads(text).get("type") == "stop")
    return False


async def _wait_stop(ws: WebSocket) -> None:
    while True:
        message = await ws.receive()
        if message["type"] == "websocket.disconnect":
            return
        text = message.get("text")
        if text is None:
            continue  # frame audio PCM diabaikan di mock
        if _is_stop(text):
            return


async def _mock_session(ws: WebSocket, settings: Settings) -> None:
    sender = asyncio.create_task(_stream(ws, settings.mock_live_interval_seconds))
    try:
        await _wait_stop(ws)
    except WebSocketDisconnect:
        pass
    finally:
        sender.cancel()
        with contextlib.suppress(asyncio.CancelledError, Exception):
            await sender


async def _send_all(ws: WebSocket, messages: list[Any]) -> None:
    for m in messages:
        await ws.send_json(m)


async def _real_session(ws: WebSocket, runtime: LiveRuntime) -> bool:
    """Sesi dengan ASR nyata. Kembalikan False bila ditutup karena galat."""
    try:
        asr = await runtime.asr()
    except Exception:
        log.exception("mesin ASR live gagal dimuat")
        await ws.send_json(
            {"type": "error", "code": "STT_FAILED", "message": "Mesin transkrip live tidak siap."}
        )
        return False
    segmenter = LiveSegmenter(asr, EnergyDetector(runtime.min_rms_dbfs), runtime.config)
    flag = runtime.flag
    if flag is not None:
        flag.enter()
    refreshed = time.monotonic()
    try:
        while True:
            message = await ws.receive()
            if message["type"] == "websocket.disconnect":
                return True
            frame = message.get("bytes")
            if frame is not None:
                try:
                    async with runtime.lock:
                        out = await asyncio.to_thread(segmenter.feed, frame)
                except ValueError:
                    await ws.send_json(
                        {
                            "type": "error",
                            "code": "frame_invalid",
                            "message": "Frame audio harus PCM 16-bit mono 16 kHz.",
                        }
                    )
                    continue
                await _send_all(ws, list(out))
            elif _is_stop(message.get("text") or ""):
                async with runtime.lock:
                    out = await asyncio.to_thread(segmenter.stop)
                await _send_all(ws, list(out))
                return True
            if flag is not None and time.monotonic() - refreshed > FLAG_REFRESH_SECONDS:
                flag.refresh()
                refreshed = time.monotonic()
    finally:
        if flag is not None:
            flag.leave()


@router.websocket("/v1/live")
async def live(ws: WebSocket) -> None:
    settings: Settings = ws.app.state.settings
    if ws.headers.get("origin", "").rstrip("/") not in settings.allowed_origins:
        await ws.close(code=CLOSE_POLICY)
        return
    await ws.accept()
    try:
        claims = decode_token(ws.query_params.get("token", ""), settings.jwt_secret)
        check_scope(claims, "live")
    except ApiError as exc:
        await ws.send_json({"type": "error", "code": exc.code, "message": exc.message})
        await ws.close(code=CLOSE_POLICY)
        return
    await ws.send_json({"type": "ready"})
    runtime: LiveRuntime | None = getattr(ws.app.state, "live_runtime", None)
    ok = True
    try:
        if runtime is None:
            await _mock_session(ws, settings)
        else:
            ok = await _real_session(ws, runtime)
    except WebSocketDisconnect:
        return
    with contextlib.suppress(RuntimeError, WebSocketDisconnect):
        await ws.close(code=1000 if ok else CLOSE_ERROR)
