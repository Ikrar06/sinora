"""Pembersihan unggahan basi: status receiving tanpa aktivitas lebih dari N jam (R5.0)."""

from __future__ import annotations

import asyncio
import logging
import time

from sinora_ai.uploads.store import UploadStore

log = logging.getLogger(__name__)


async def purge_stale(
    store: UploadStore, max_age_seconds: float, now: float | None = None
) -> list[str]:
    """Hapus unggahan receiving yang tidak disentuh lebih lama dari max_age_seconds."""
    current = time.time() if now is None else now
    removed: list[str] = []
    for meta in store.all():
        if meta.status != "receiving":
            continue
        async with store.lock(meta.upload_id):
            if meta.status == "receiving" and current - store.last_activity(meta) > max_age_seconds:
                store.purge(meta.upload_id)
                removed.append(meta.upload_id)
    if removed:
        log.info("unggahan basi dihapus: %s", ", ".join(removed))
    return removed


async def cleanup_loop(store: UploadStore, max_age_seconds: float, interval_seconds: float) -> None:
    while True:
        try:
            await purge_stale(store, max_age_seconds)
        except Exception:
            log.exception("pembersihan unggahan gagal")
        await asyncio.sleep(interval_seconds)
