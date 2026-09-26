"""Callback bertanda tangan ke web (kontrak 2.1, B6.2). Best effort dengan retry sederhana.

Header `X-Sinora-Timestamp` (detik Unix, dihitung ulang setiap percobaan) dan
`X-Sinora-Signature: sha256=<HMAC-SHA256(timestamp + "." + body, AI_CALLBACK_SECRET)>`.
"""

from __future__ import annotations

import asyncio
import contextlib
import hashlib
import hmac
import json
import logging
import time
from collections.abc import Callable
from typing import Any

import httpx

log = logging.getLogger(__name__)

SIGNATURE_HEADER = "X-Sinora-Signature"
TIMESTAMP_HEADER = "X-Sinora-Timestamp"


def sign(timestamp: str, body: bytes, secret: str) -> str:
    digest = hmac.new(secret.encode(), timestamp.encode() + b"." + body, hashlib.sha256)
    return f"sha256={digest.hexdigest()}"


def encode(payload: dict[str, Any]) -> bytes:
    return json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode()


class CallbackSender:
    def __init__(
        self,
        secret: str,
        retries: int,
        backoff_seconds: float,
        transport: httpx.AsyncBaseTransport | None = None,
        timeout_seconds: float = 5.0,
        clock: Callable[[], float] = time.time,
    ) -> None:
        self._secret = secret
        self._clock = clock
        self._retries = retries
        self._backoff = backoff_seconds
        self._client = httpx.AsyncClient(transport=transport, timeout=timeout_seconds)

    async def send(self, url: str, payload: dict[str, Any]) -> bool:
        """Kirim callback. Mengembalikan True jika web menjawab 2xx pada salah satu percobaan."""
        body = encode(payload)
        for attempt in range(self._retries + 1):
            timestamp = str(int(self._clock()))
            headers = {
                "Content-Type": "application/json",
                TIMESTAMP_HEADER: timestamp,
                SIGNATURE_HEADER: sign(timestamp, body, self._secret),
            }
            try:
                response = await self._client.post(url, content=body, headers=headers)
                if response.is_success:
                    return True
                log.warning("callback %s dijawab %s", url, response.status_code)
            except httpx.HTTPError as exc:
                log.warning("callback %s gagal: %s", url, exc)
            if attempt < self._retries:
                await asyncio.sleep(self._backoff * (2**attempt))
        log.error("callback %s menyerah setelah %s percobaan", url, self._retries + 1)
        return False

    async def aclose(self) -> None:
        await self._client.aclose()


class CallbackQueue:
    """Antrean callback per job, dikirim berurutan oleh satu kurir agar tahap tidak menunggu web.

    `put` dipanggil dari event loop; `drain` menunggu antrean kosong (dengan batas waktu) sebelum
    proses berakhir, misalnya di akhir job worker.
    """

    def __init__(self, sender: CallbackSender) -> None:
        self._sender = sender
        self._outbox: asyncio.Queue[tuple[str, dict[str, Any]]] = asyncio.Queue()
        self._courier: asyncio.Task[None] | None = None

    def put(self, url: str, payload: dict[str, Any]) -> None:
        self._outbox.put_nowait((url, payload))
        if self._courier is None or self._courier.done():
            self._courier = asyncio.create_task(self._deliver())

    async def _deliver(self) -> None:
        while not self._outbox.empty():
            url, payload = self._outbox.get_nowait()
            await self._sender.send(url, payload)

    async def drain(self, timeout: float) -> bool:
        """True bila semua callback sudah dicoba dalam batas waktu."""
        if self._courier is None:
            return True
        try:
            await asyncio.wait_for(asyncio.shield(self._courier), timeout)
        except TimeoutError:
            log.warning("callback belum terkirim semua setelah %s detik", timeout)
            return False
        return self._outbox.empty()

    async def aclose(self) -> None:
        if self._courier is not None and not self._courier.done():
            self._courier.cancel()
            with contextlib.suppress(asyncio.CancelledError):
                await self._courier
