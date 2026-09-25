"""Callback bertanda tangan HMAC-SHA256 ke web (B6.2). Best effort dengan retry sederhana."""

from __future__ import annotations

import asyncio
import hashlib
import hmac
import json
import logging
from typing import Any

import httpx

log = logging.getLogger(__name__)

SIGNATURE_HEADER = "X-Sinora-Signature"


def sign(body: bytes, secret: str) -> str:
    digest = hmac.new(secret.encode(), body, hashlib.sha256).hexdigest()
    return f"sha256={digest}"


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
    ) -> None:
        self._secret = secret
        self._retries = retries
        self._backoff = backoff_seconds
        self._client = httpx.AsyncClient(transport=transport, timeout=timeout_seconds)

    async def send(self, url: str, payload: dict[str, Any]) -> bool:
        """Kirim callback. Mengembalikan True jika web menjawab 2xx pada salah satu percobaan."""
        body = encode(payload)
        headers = {"Content-Type": "application/json", SIGNATURE_HEADER: sign(body, self._secret)}
        for attempt in range(self._retries + 1):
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
