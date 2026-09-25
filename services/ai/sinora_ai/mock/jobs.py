"""Job mock: tugas asyncio yang berpindah tahap sesuai kontrak 2.0 dan mengirim callback (R5.12).

Judul rapat berawalan "[fail]" membuat percobaan pertama gagal di tahap extract (LLM_UNAVAILABLE);
retry melanjutkan dari extract hingga succeeded.
"""

from __future__ import annotations

import asyncio
import logging
import secrets
from dataclasses import dataclass, field
from datetime import UTC, datetime
from typing import Any

from sinora_ai.callback import CallbackSender
from sinora_ai.errors import ApiError
from sinora_ai.schemas import STAGES, AiJobRequest, AiJobStatus, JobError, JobState, Stage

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
    task: asyncio.Task[None] | None = field(default=None, repr=False)
    outbox: asyncio.Queue[dict[str, Any]] = field(default_factory=asyncio.Queue, repr=False)
    courier: asyncio.Task[None] | None = field(default=None, repr=False)

    @property
    def meeting_id(self) -> str:
        return self.request.meeting_id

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
        )


class MockJobRunner:
    def __init__(self, sender: CallbackSender, stage_seconds: float) -> None:
        self._sender = sender
        self._stage_seconds = stage_seconds
        self._jobs: dict[str, MockJob] = {}

    def get(self, job_id: str) -> MockJob:
        job = self._jobs.get(job_id)
        if job is None:
            raise ApiError(404, "job_not_found", "Pekerjaan tidak ditemukan.")
        return job

    def submit(self, request: AiJobRequest) -> MockJob:
        job = MockJob(job_id="job_" + secrets.token_hex(8), request=request)
        self._jobs[job.job_id] = job
        job.task = asyncio.create_task(self._run(job, 0))
        return job

    def retry(self, job_id: str) -> MockJob:
        job = self.get(job_id)
        if job.status != "failed":
            raise ApiError(409, "job_not_failed", "Pekerjaan tidak dalam status failed.")
        start = STAGES.index(job.stage)
        job.attempt += 1
        job.status = "queued"
        job.error = None
        job.finished_at = None
        job.task = asyncio.create_task(self._run(job, start))
        return job

    def _notify(self, job: MockJob, event: str) -> None:
        """Antrekan callback. Dikirim berurutan oleh kurir per job agar tahap tidak menunggu web."""
        payload: dict[str, Any] = job.to_status().model_dump(mode="json")
        payload["event"] = event
        job.outbox.put_nowait(payload)
        if job.courier is None or job.courier.done():
            job.courier = asyncio.create_task(self._deliver(job))

    async def _deliver(self, job: MockJob) -> None:
        while not job.outbox.empty():
            payload = job.outbox.get_nowait()
            await self._sender.send(job.request.callback_url, payload)

    async def _run(self, job: MockJob, start: int) -> None:
        try:
            job.status = "running"
            job.started_at = job.started_at or _now()
            fail = job.request.meeting.title.startswith(FAIL_PREFIX) and job.attempt == 1
            for index in range(start, _LAST):
                job.stage = STAGES[index]
                job.progress = round(index / _LAST, 3)
                self._notify(job, "job.progress")
                if fail and job.stage == FAIL_STAGE:
                    job.status = "failed"
                    job.error = JobError(
                        code="LLM_UNAVAILABLE",
                        message="Mock: kegagalan buatan karena judul rapat berawalan [fail]",
                        stage=job.stage,
                    )
                    job.finished_at = _now()
                    self._notify(job, "job.failed")
                    return
                await asyncio.sleep(self._stage_seconds)
            job.stage = "done"
            job.progress = 1.0
            job.status = "succeeded"
            job.finished_at = _now()
            self._notify(job, "job.succeeded")
        except asyncio.CancelledError:
            raise
        except Exception:
            log.exception("job mock %s gagal tak terduga", job.job_id)
            job.status = "failed"
            job.error = JobError(code="INTERNAL", message="Galat internal mock", stage=job.stage)
            job.finished_at = _now()

    async def aclose(self) -> None:
        tasks = [
            t
            for j in self._jobs.values()
            for t in (j.task, j.courier)
            if t is not None and not t.done()
        ]
        for task in tasks:
            task.cancel()
        await asyncio.gather(*tasks, return_exceptions=True)
