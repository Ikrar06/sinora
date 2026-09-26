"""Pemroses audio unggahan: MockProcessor (tanpa ffmpeg) dan FfmpegProcessor (mode real)."""

from __future__ import annotations

import asyncio
import contextlib
import logging
from pathlib import Path
from typing import Protocol

from sinora_ai.errors import ApiError
from sinora_ai.mock.probe import probe_duration_ms
from sinora_ai.uploads.media import Media, MediaError
from sinora_ai.uploads.meta import UploadMeta
from sinora_ai.uploads.store import UploadStore, file_sha256

log = logging.getLogger(__name__)

PLAYBACK_FAILED_MESSAGE = "Konversi audio pemutar gagal."
NOT_READY_MESSAGE = "Audio pemutar belum siap. Coba lagi sebentar."


def _job_sources_usable(metas: list[UploadMeta]) -> None:
    for meta in metas:
        if meta.status == "deleted":
            raise ApiError(409, "upload_deleted", "Salah satu unggahan pekerjaan sudah dihapus.")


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

    def prepare_job_playback(self, job_id: str, metas: list[UploadMeta]) -> None:
        """Siapkan pemutar gabungan job (kontrak 2.1, `upload_ids`)."""
        ...

    def job_playback_source(
        self, job_id: str, metas: list[UploadMeta]
    ) -> tuple[Path, str, str | None]:
        """(berkas, Content-Type, ETag) pemutar job; `409 playback_not_ready`/`upload_deleted`."""
        ...

    def forget_upload(self, upload_id: str) -> None:
        """Retensi: hapus pemutar gabungan job yang memuat unggahan ini."""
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

    def prepare_job_playback(self, job_id: str, metas: list[UploadMeta]) -> None:
        return None

    def job_playback_source(
        self, job_id: str, metas: list[UploadMeta]
    ) -> tuple[Path, str, str | None]:
        # Penyimpangan mock: tanpa ffmpeg, pemutar job = berkas asli unggahan pertama.
        _job_sources_usable(metas)
        first = metas[0]
        path, media_type = self.playback_source(first)
        if first.status != "ready" or not path.exists():
            raise ApiError(409, "playback_not_ready", NOT_READY_MESSAGE)
        return path, media_type, first.sha256

    def forget_upload(self, upload_id: str) -> None:
        return None

    async def aclose(self) -> None:
        return None


class FfmpegProcessor:
    """ffprobe saat complete; konversi MP3 64 kbps mono di latar dengan batas konkurensi."""

    def __init__(self, store: UploadStore, media: Media) -> None:
        self._store = store
        self._media = media
        self._tasks: set[asyncio.Task[None]] = set()
        self._jobs_root = store.paths.root.parent / "jobs"
        # job_id -> [status, etag, upload_ids] untuk pemutar gabungan (job multi-unggahan)
        self._job_playback: dict[str, tuple[str, str | None, tuple[str, ...]]] = {}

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

    def _job_file(self, job_id: str) -> Path:
        return self._jobs_root / job_id / "playback.mp3"

    def prepare_job_playback(self, job_id: str, metas: list[UploadMeta]) -> None:
        if len(metas) < 2:
            return  # satu unggahan: pemutar unggahan itu sendiri
        ids = tuple(m.upload_id for m in metas)
        self._job_playback[job_id] = ("pending", None, ids)
        task = asyncio.create_task(self._concat(job_id, metas))
        self._tasks.add(task)
        task.add_done_callback(self._tasks.discard)

    async def _concat(self, job_id: str, metas: list[UploadMeta]) -> None:
        ids = tuple(m.upload_id for m in metas)
        dst = self._job_file(job_id)
        tmp = dst.with_name(".playback.tmp.mp3")
        try:
            dst.parent.mkdir(parents=True, exist_ok=True)
            sources = [self._store.paths.original(m.upload_id) for m in metas]
            await self._media.concat_mp3(sources, tmp)
            etag = await asyncio.to_thread(file_sha256, tmp)
            if job_id not in self._job_playback:  # unggahan dihapus selama penggabungan
                tmp.unlink(missing_ok=True)
                return
            tmp.replace(dst)
            self._job_playback[job_id] = ("ready", etag, ids)
        except asyncio.CancelledError:
            tmp.unlink(missing_ok=True)
            raise
        except Exception:
            log.exception("penggabungan pemutar job %s gagal", job_id)
            tmp.unlink(missing_ok=True)
            if job_id in self._job_playback:
                self._job_playback[job_id] = ("failed", None, ids)

    def job_playback_source(
        self, job_id: str, metas: list[UploadMeta]
    ) -> tuple[Path, str, str | None]:
        _job_sources_usable(metas)
        if len(metas) == 1:
            meta = metas[0]
            path = self._store.paths.playback(meta.upload_id)
            if meta.status != "ready" or meta.playback != "ready" or not path.exists():
                failed = meta.playback == "failed"
                message = PLAYBACK_FAILED_MESSAGE if failed else NOT_READY_MESSAGE
                raise ApiError(409, "playback_not_ready", message)
            return path, "audio/mpeg", meta.playback_etag
        state, etag, _ = self._job_playback.get(job_id, ("pending", None, ()))
        path = self._job_file(job_id)
        if state != "ready" or not path.exists():
            message = (
                "Penggabungan audio pemutar gagal." if state == "failed" else NOT_READY_MESSAGE
            )
            raise ApiError(409, "playback_not_ready", message)
        return path, "audio/mpeg", etag

    def forget_upload(self, upload_id: str) -> None:
        for job_id, (_, _, ids) in list(self._job_playback.items()):
            if upload_id in ids:
                self._job_playback.pop(job_id, None)
                self._job_file(job_id).unlink(missing_ok=True)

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
