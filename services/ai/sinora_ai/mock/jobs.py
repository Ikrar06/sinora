"""Job mock: tugas asyncio yang berpindah tahap sesuai kontrak 2.1 dan mengirim callback (R5.12).

Judul rapat berawalan "[fail]" membuat percobaan pertama gagal di tahap extract (LLM_UNAVAILABLE);
retry melanjutkan dari extract hingga succeeded dengan `job_id` yang sama.

Setiap perubahan status menaikkan `seq` (juga lintas retry) dan `updated_at`. `Idempotency-Key`
disimpan di memori selama 24 jam (mode mock; hilang saat restart).
"""

from __future__ import annotations

import asyncio
import logging
import secrets
import time
from dataclasses import dataclass, field
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

from sinora_ai.callback import CallbackQueue, CallbackSender
from sinora_ai.config import IDEMPOTENCY_TTL_S
from sinora_ai.errors import ApiError
from sinora_ai.mock import fixtures
from sinora_ai.schemas import STAGES, AiJobRequest, AiJobStatus, JobError, JobState, Stage
from sinora_ai.uploads.meta import UploadMeta
from sinora_ai.uploads.processor import AudioProcessor

log = logging.getLogger(__name__)

FAIL_PREFIX = "[fail]"
FAIL_STAGE: Stage = "extract"
_LAST = len(STAGES) - 1


def _now() -> str:
    return datetime.now(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")


@dataclass
class MockJob:
    job_id: str
    request: AiJobRequest
    status: JobState = "queued"
    stage: Stage = "normalize"
    progress: float = 0.0
    error: JobError | None = None
    started_at: str | None = None
    finished_at: str | None = None
    attempt: int = 1
    seq: int = 0
    updated_at: str = ""
    task: asyncio.Task[None] | None = field(default=None, repr=False)
    callbacks: CallbackQueue | None = field(default=None, repr=False)

    @property
    def meeting_id(self) -> str:
        return self.request.meeting_id

    @property
    def active(self) -> bool:
        return self.status in ("queued", "running")

    def touch(self) -> None:
        """Tandai perubahan status: `seq` naik, `updated_at` diperbarui."""
        self.seq += 1
        self.updated_at = _now()

    def to_status(self) -> AiJobStatus:
        return AiJobStatus(
            job_id=self.job_id,
            meeting_id=self.meeting_id,
            status=self.status,
            stage=self.stage,
            progress=self.progress,
            error=self.error,
            started_at=self.started_at,
            finished_at=self.finished_at,
            updated_at=self.updated_at,
            seq=self.seq,
        )


class MockJobRunner:
    """Backend mock (`JobBackend`): status di memori, hasil dari fixture kontrak."""

    def __init__(
        self,
        sender: CallbackSender,
        stage_seconds: float,
        processor: AudioProcessor,
        contracts_dir: Path,
        result_warnings: list[str],
    ) -> None:
        self._sender = sender
        self._stage_seconds = stage_seconds
        self._processor = processor
        self._contracts_dir = contracts_dir
        self._result_warnings = result_warnings
        self._jobs: dict[str, MockJob] = {}
        # Idempotency-Key -> (sidik isi, job_id, kedaluwarsa)
        self._idempotency: dict[str, tuple[str, str, float]] = {}

    def get(self, job_id: str) -> MockJob:
        job = self._jobs.get(job_id)
        if job is None:
            raise ApiError(404, "job_not_found", "Pekerjaan tidak ditemukan.")
        return job

    def uploads_in_use(self) -> set[str]:
        """Unggahan yang dipakai job `queued` atau `running` (DELETE → 409 upload_in_use)."""
        return {u for j in self._jobs.values() if j.active for u in j.request.sources()}

    def find_idempotent(self, key: str, fingerprint: str) -> tuple[str, JobState] | None:
        now = time.time()
        self._idempotency = {k: v for k, v in self._idempotency.items() if v[2] > now}
        found = self._idempotency.get(key)
        if found is None:
            return None
        if found[0] != fingerprint:
            raise ApiError(
                409, "idempotency_conflict", "Idempotency-Key sudah dipakai untuk isi yang berbeda."
            )
        job = self._jobs.get(found[1])
        return (job.job_id, job.status) if job is not None else None

    def remember(self, key: str, fingerprint: str, job_id: str) -> None:
        self._idempotency[key] = (fingerprint, job_id, time.time() + IDEMPOTENCY_TTL_S)

    def submit(self, request: AiJobRequest, metas: list[UploadMeta]) -> str:
        job = MockJob(job_id="job_" + secrets.token_hex(8), request=request)
        job.touch()
        self._jobs[job.job_id] = job
        job.task = asyncio.create_task(self._run(job, 0))
        self._processor.prepare_job_playback(job.job_id, metas)
        return job.job_id

    def status(self, job_id: str) -> AiJobStatus:
        return self.get(job_id).to_status()

    def result(self, job_id: str) -> dict[str, Any]:
        job = self.get(job_id)
        if job.status != "succeeded":
            raise ApiError(409, "job_not_finished", "Pekerjaan belum selesai atau gagal.")
        result = fixtures.ai_result(self._contracts_dir, job.job_id, job.meeting_id)
        result["warnings"] = [*result["warnings"], *self._result_warnings]
        return result

    def request(self, job_id: str) -> AiJobRequest:
        return self.get(job_id).request

    def job_playback_source(
        self, job_id: str, metas: list[UploadMeta]
    ) -> tuple[Path, str, str | None]:
        self.get(job_id)
        return self._processor.job_playback_source(job_id, metas)

    def forget_upload(self, upload_id: str) -> None:
        self._processor.forget_upload(upload_id)

    def retry(self, job_id: str) -> AiJobStatus:
        return self._retry(job_id).to_status()

    def _retry(self, job_id: str) -> MockJob:
        job = self.get(job_id)
        if job.status != "failed":
            raise ApiError(409, "job_not_failed", "Pekerjaan tidak dalam status failed.")
        start = STAGES.index(job.stage)
        job.attempt += 1
        job.status = "queued"
        job.error = None
        job.finished_at = None
        job.touch()
        job.task = asyncio.create_task(self._run(job, start))
        return job

    def _notify(self, job: MockJob, event: str) -> None:
        """Antrekan callback. Dikirim berurutan oleh kurir per job agar tahap tidak menunggu web."""
        payload: dict[str, Any] = job.to_status().model_dump(mode="json")
        payload["event"] = event
        if job.callbacks is None:
            job.callbacks = CallbackQueue(self._sender)
        job.callbacks.put(job.request.callback_url, payload)

    async def _run(self, job: MockJob, start: int) -> None:
        try:
            job.status = "running"
            job.started_at = job.started_at or _now()
            fail = job.request.meeting.title.startswith(FAIL_PREFIX) and job.attempt == 1
            for index in range(start, _LAST):
                job.stage = STAGES[index]
                job.progress = round(index / _LAST, 3)
                job.touch()
                self._notify(job, "job.progress")
                if fail and job.stage == FAIL_STAGE:
                    job.status = "failed"
                    job.error = JobError(
                        code="LLM_UNAVAILABLE",
                        message="Mock: kegagalan buatan karena judul rapat berawalan [fail]",
                        stage=job.stage,
                    )
                    job.finished_at = _now()
                    job.touch()
                    self._notify(job, "job.failed")
                    return
                await asyncio.sleep(self._stage_seconds)
            job.stage = "done"
            job.progress = 1.0
            job.status = "succeeded"
            job.finished_at = _now()
            job.touch()
            self._notify(job, "job.succeeded")
        except asyncio.CancelledError:
            raise
        except Exception:
            log.exception("job mock %s gagal tak terduga", job.job_id)
            job.status = "failed"
            job.error = JobError(code="INTERNAL", message="Galat internal mock", stage=job.stage)
            job.finished_at = _now()
            job.touch()

    async def aclose(self) -> None:
        tasks = [j.task for j in self._jobs.values() if j.task is not None and not j.task.done()]
        for task in tasks:
            task.cancel()
        await asyncio.gather(*tasks, return_exceptions=True)
        for job in self._jobs.values():
            if job.callbacks is not None:
                await job.callbacks.aclose()
