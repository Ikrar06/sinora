"""Backend job untuk API: antarmuka bersama mock dan pipeline (SINORA_AI_JOBS_BACKEND)."""

from __future__ import annotations

import logging
from collections.abc import Callable
from pathlib import Path
from typing import Any, Protocol

from sinora_ai.errors import ApiError
from sinora_ai.jobs.store import JobStore, now_iso
from sinora_ai.schemas import AiJobRequest, AiJobStatus, JobState
from sinora_ai.uploads.meta import UploadMeta
from sinora_ai.uploads.processor import NOT_READY_MESSAGE, AudioProcessor

log = logging.getLogger(__name__)


class JobBackend(Protocol):
    def submit(self, request: AiJobRequest, metas: list[UploadMeta]) -> str: ...
    def status(self, job_id: str) -> AiJobStatus: ...
    def result(self, job_id: str) -> dict[str, Any]: ...
    def retry(self, job_id: str) -> AiJobStatus: ...
    def request(self, job_id: str) -> AiJobRequest: ...
    def uploads_in_use(self) -> set[str]: ...
    def find_idempotent(self, key: str, fingerprint: str) -> tuple[str, JobState] | None: ...
    def remember(self, key: str, fingerprint: str, job_id: str) -> None: ...
    def job_playback_source(
        self, job_id: str, metas: list[UploadMeta]
    ) -> tuple[Path, str, str | None]: ...
    def forget_upload(self, upload_id: str) -> None: ...
    async def aclose(self) -> None: ...


def ensure_sources_usable(metas: list[UploadMeta]) -> None:
    for meta in metas:
        if meta.status == "deleted":
            raise ApiError(409, "upload_deleted", "Salah satu unggahan pekerjaan sudah dihapus.")


class PipelineBackend:
    """Job sungguhan: status di `jobs/{job_id}/job.json`, eksekusi oleh worker lewat antrean."""

    def __init__(
        self, store: JobStore, enqueue: Callable[[str], None], processor: AudioProcessor
    ) -> None:
        self._store = store
        self._enqueue = enqueue
        self._processor = processor

    def _dispatch(self, job_id: str) -> None:
        try:
            self._enqueue(job_id)
        except Exception as exc:
            log.exception("gagal memasukkan job %s ke antrean", job_id)
            state = self._store.load(job_id)
            state.status = "failed"
            state.set_error("INTERNAL", "Antrean pekerjaan tidak tersedia; coba lagi (retry).")
            state.finished_at = now_iso()
            self._store.save(state)
            raise ApiError(500, "internal", "Antrean pekerjaan tidak tersedia.") from exc

    def submit(self, request: AiJobRequest, metas: list[UploadMeta]) -> str:
        state = self._store.create(request)
        self._dispatch(state.job_id)
        return state.job_id

    def status(self, job_id: str) -> AiJobStatus:
        return self._store.load(job_id).to_status()

    def result(self, job_id: str) -> dict[str, Any]:
        if self._store.load(job_id).status != "succeeded":
            raise ApiError(409, "job_not_finished", "Pekerjaan belum selesai atau gagal.")
        return self._store.read_result(job_id)

    def retry(self, job_id: str) -> AiJobStatus:
        """Lanjutkan dari checkpoint terakhir dengan `job_id` sama; `seq` terus naik."""
        state = self._store.load(job_id)
        if state.status != "failed":
            raise ApiError(409, "job_not_failed", "Pekerjaan tidak dalam status failed.")
        state.attempt += 1
        state.status = "queued"
        state.error = None
        state.finished_at = None
        self._store.save(state)
        self._dispatch(job_id)
        return state.to_status()

    def request(self, job_id: str) -> AiJobRequest:
        self._store.load(job_id)
        return self._store.request(job_id)

    def uploads_in_use(self) -> set[str]:
        return {u for s in self._store.all() if s.active for u in s.upload_ids}

    def find_idempotent(self, key: str, fingerprint: str) -> tuple[str, JobState] | None:
        job_id = self._store.find_idempotent(key, fingerprint)
        if job_id is None:
            return None
        return job_id, self._store.load(job_id).status

    def remember(self, key: str, fingerprint: str, job_id: str) -> None:
        self._store.remember(key, fingerprint, job_id)

    def job_playback_source(
        self, job_id: str, metas: list[UploadMeta]
    ) -> tuple[Path, str, str | None]:
        ensure_sources_usable(metas)
        state = self._store.load(job_id)
        path = self._store.playback_path(job_id)
        if state.playback_etag is None or not path.exists():
            raise ApiError(409, "playback_not_ready", NOT_READY_MESSAGE)
        return path, "audio/mpeg", state.playback_etag

    def forget_upload(self, upload_id: str) -> None:
        """Retensi (R5.0): audio turunan job yang memakai unggahan ini ikut dihapus."""
        for state in self._store.all():
            if upload_id in state.upload_ids and not state.active:
                self._store.delete_audio(state.job_id)
                if state.playback_etag is not None:
                    state.playback_etag = None
                    self._store.save(state)

    async def aclose(self) -> None:
        return None
