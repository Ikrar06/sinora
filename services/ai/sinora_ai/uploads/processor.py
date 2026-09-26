"""Pemroses audio unggahan: MockProcessor (tanpa ffmpeg) dan FfmpegProcessor (mode real)."""

from __future__ import annotations

import asyncio
import contextlib
import logging
from pathlib import Path
from typing import Protocol

from sinora_ai.mock.probe import probe_duration_ms
from sinora_ai.uploads.media import Media, MediaError
from sinora_ai.uploads.meta import UploadMeta
from sinora_ai.uploads.store import UploadStore, file_sha256

log = logging.getLogger(__name__)

PLAYBACK_FAILED_MESSAGE = "Konversi audio pemutar gagal."


class AudioProcessor(Protocol):
    async def probe_duration_ms(self, path: Path) -> int:
        """Durasi dalam ms. Melempar MediaError jika berkas tidak dapat dipakai."""
        ...

    def start_playback(self, meta: UploadMeta) -> None:
        """Dipanggil setelah unggahan ready."""
        ...

    def playback_source(self, meta: UploadMeta) -> tuple[Path, str]:
        """Berkas dan Content-Type untuk pemutar."""
        ...

    def resume(self) -> None:
        """Lanjutkan konversi yang terputus (saat layanan mulai)."""
        ...

    async def aclose(self) -> None: ...


class MockProcessor:
    """Durasi dari header WAV (atau nilai tetap); playback memakai berkas asli."""

    def __init__(self, store: UploadStore) -> None:
        self._store = store

    async def probe_duration_ms(self, path: Path) -> int:
        return probe_duration_ms(path)

    def start_playback(self, meta: UploadMeta) -> None:
        meta.playback = "ready"
        meta.playback_etag = meta.sha256

    def playback_source(self, meta: UploadMeta) -> tuple[Path, str]:
        return self._store.paths.original(meta.upload_id), meta.mime.split(";")[0].strip()

    def resume(self) -> None:
        return None

    async def aclose(self) -> None:
        return None


class FfmpegProcessor:
    """ffprobe saat complete; konversi MP3 64 kbps mono di latar dengan batas konkurensi."""

    def __init__(self, store: UploadStore, media: Media) -> None:
        self._store = store
        self._media = media
        self._tasks: set[asyncio.Task[None]] = set()

    async def probe_duration_ms(self, path: Path) -> int:
        return await self._media.probe_duration_ms(path)

    def start_playback(self, meta: UploadMeta) -> None:
        meta.playback = "pending"
        meta.playback_etag = None
        task = asyncio.create_task(self._convert(meta))
        self._tasks.add(task)
        task.add_done_callback(self._tasks.discard)

    def playback_source(self, meta: UploadMeta) -> tuple[Path, str]:
        return self._store.paths.playback(meta.upload_id), "audio/mpeg"

    def resume(self) -> None:
        for meta in self._store.all():
            if meta.status == "ready" and meta.playback in ("pending", "converting"):
                log.info("melanjutkan konversi playback %s", meta.upload_id)
                self.start_playback(meta)
                self._store.save(meta)

    async def _convert(self, meta: UploadMeta) -> None:
        upload_id = meta.upload_id
        src = self._store.paths.original(upload_id)
        dst = self._store.paths.playback(upload_id)
        tmp = dst.with_name(".playback.tmp.mp3")
        try:
            async with self._store.lock(upload_id):
                if meta.status != "ready":
                    return
                meta.playback = "converting"
                self._store.save(meta)
            await self._media.transcode_mp3(src, tmp)
            etag = await asyncio.to_thread(file_sha256, tmp)
            async with self._store.lock(upload_id):
                if meta.status != "ready":  # dihapus selama konversi
                    tmp.unlink(missing_ok=True)
                    return
                tmp.replace(dst)
                meta.playback = "ready"
                meta.playback_etag = etag
                self._store.save(meta)
        except asyncio.CancelledError:
            tmp.unlink(missing_ok=True)
            raise
        except Exception as exc:
            if not isinstance(exc, MediaError):
                log.exception("konversi playback %s gagal tak terduga", upload_id)
            else:
                log.warning("konversi playback %s gagal: %s", upload_id, exc.message)
            tmp.unlink(missing_ok=True)
            with contextlib.suppress(Exception):
                async with self._store.lock(upload_id):
                    if meta.status == "ready":
                        meta.playback = "failed"
                        meta.set_error("internal", PLAYBACK_FAILED_MESSAGE)
                        self._store.save(meta)

    async def aclose(self) -> None:
        tasks = list(self._tasks)
        for task in tasks:
            task.cancel()
        await asyncio.gather(*tasks, return_exceptions=True)
