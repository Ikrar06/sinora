"""WebSocket /v1/live (B6.3). Mode mock mengirim naskah tetap."""

from __future__ import annotations

import asyncio
import contextlib
import json

from fastapi import APIRouter, WebSocket, WebSocketDisconnect

from sinora_ai.api.auth import check_scope, decode_token
from sinora_ai.config import Settings
from sinora_ai.errors import ApiError
from sinora_ai.mock.live_script import SCRIPT, partial_of

router = APIRouter(tags=["live"])

CLOSE_POLICY = 1008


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


async def _wait_stop(ws: WebSocket) -> None:
    while True:
        message = await ws.receive()
        if message["type"] == "websocket.disconnect":
            return
        text = message.get("text")
        if text is None:
            continue  # frame audio PCM diabaikan di mock
        with contextlib.suppress(ValueError):
            if json.loads(text).get("type") == "stop":
                return


@router.websocket("/v1/live")
async def live(ws: WebSocket) -> None:
    settings: Settings = ws.app.state.settings
    if ws.headers.get("origin", "").rstrip("/") != settings.allowed_origin:
        await ws.close(code=CLOSE_POLICY)
        return
    await ws.accept()
    try:
        claims = decode_token(ws.query_params.get("token", ""), settings.shared_secret)
        check_scope(claims, "live")
    except ApiError as exc:
        await ws.send_json({"type": "error", "code": exc.code, "message": exc.message})
        await ws.close(code=CLOSE_POLICY)
        return
    await ws.send_json({"type": "ready"})
    sender = asyncio.create_task(_stream(ws, settings.mock_live_interval_seconds))
    try:
        await _wait_stop(ws)
    except WebSocketDisconnect:
        pass
    finally:
        sender.cancel()
        with contextlib.suppress(asyncio.CancelledError, Exception):
            await sender
    with contextlib.suppress(RuntimeError, WebSocketDisconnect):
        await ws.close(code=1000)
