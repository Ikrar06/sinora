"""Penanda sesi live di Redis (R5.9): `sinora:live:active`.

Selama ada sesi transkrip live nyata, API menaikkan penghitung `sinora:live:active` (dengan TTL
agar penanda hilang sendiri bila proses mati), dan worker batch menunda **mulai** job baru sampai
penanda hilang. Job yang sudah berjalan tidak dihentikan.
"""

from __future__ import annotations

import asyncio
import logging
from typing import Any, Protocol

log = logging.getLogger(__name__)

KEY = "sinora:live:active"
TTL_SECONDS = 60


class RedisLike(Protocol):
    def incr(self, key: str) -> int: ...
    def decr(self, key: str) -> int: ...
    def expire(self, key: str, ttl: int) -> Any: ...
    def get(self, key: str) -> Any: ...
    def delete(self, key: str) -> Any: ...


class LiveFlag:
    def __init__(self, client: RedisLike, ttl_seconds: int = TTL_SECONDS) -> None:
        self._client = client
        self._ttl = ttl_seconds

    def enter(self) -> None:
        self._client.incr(KEY)
        self._client.expire(KEY, self._ttl)

    def refresh(self) -> None:
        self._client.expire(KEY, self._ttl)

    def leave(self) -> None:
        if self._client.decr(KEY) <= 0:
            self._client.delete(KEY)

    def active(self) -> bool:
        value = self._client.get(KEY)
        try:
            return value is not None and int(value) > 0
        except (TypeError, ValueError):
            return False


async def wait_until_idle(flag: LiveFlag, poll_seconds: float, job_id: str) -> None:
    """Tunda job batch selama ada sesi live (dicek tiap `poll_seconds`)."""
    announced = False
    while flag.active():
        if not announced:
            log.info("job %s menunggu: sesi transkrip live sedang berjalan", job_id)
            announced = True
        await asyncio.sleep(poll_seconds)
