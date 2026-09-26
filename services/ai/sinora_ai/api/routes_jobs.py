"""/v1/jobs: buat, status, hasil, retry (B6.2). Semua memakai AI_SHARED_SECRET.

Handler yang membuat tugas asyncio wajib `async def` agar berjalan di event loop aplikasi.
"""

from __future__ import annotations

from typing import Any
from urllib.parse import urlparse

from fastapi import APIRouter, Depends, Request

from sinora_ai.api.auth import require_secret, settings_dep
from sinora_ai.api.deps import jobs_dep, uploads_dep
from sinora_ai.config import Settings
from sinora_ai.errors import ApiError
from sinora_ai.mock import fixtures
from sinora_ai.mock.jobs import MockJobRunner
from sinora_ai.schemas import AiJobRequest, AiJobStatus, JobCreated
from sinora_ai.uploads.store import UploadStore

router = APIRouter(prefix="/v1/jobs", tags=["jobs"], dependencies=[Depends(require_secret)])


@router.post("", status_code=202, response_model=JobCreated)
async def create_job(
    body: AiJobRequest,
    store: UploadStore = Depends(uploads_dep),
    runner: MockJobRunner = Depends(jobs_dep),
) -> JobCreated:
    url = urlparse(body.callback_url)
    if url.scheme not in ("http", "https") or not url.netloc:
        raise ApiError(422, "validation_error", "callback_url harus URL http atau https.")
    upload = store.get(body.upload_id)
    if upload.meeting_id != body.meeting_id:
        raise ApiError(409, "forbidden_meeting", "Unggahan milik rapat lain.")
    if upload.status != "ready":
        raise ApiError(409, "upload_not_ready", "Unggahan belum berstatus ready.")
    return JobCreated(job_id=runner.submit(body).job_id)


@router.get("/{job_id}", response_model=AiJobStatus)
def job_status(job_id: str, runner: MockJobRunner = Depends(jobs_dep)) -> AiJobStatus:
    return runner.get(job_id).to_status()


@router.get("/{job_id}/result")
def job_result(
    job_id: str,
    request: Request,
    runner: MockJobRunner = Depends(jobs_dep),
    settings: Settings = Depends(settings_dep),
) -> dict[str, Any]:
    job = runner.get(job_id)
    if job.status != "succeeded":
        raise ApiError(409, "job_not_finished", "Pekerjaan belum selesai atau gagal.")
    result = fixtures.ai_result(settings.contracts_dir, job.job_id, job.meeting_id)
    result["warnings"] = [*result["warnings"], *request.app.state.result_warnings]
    return result


@router.post("/{job_id}/retry", status_code=202, response_model=AiJobStatus)
async def retry_job(job_id: str, runner: MockJobRunner = Depends(jobs_dep)) -> AiJobStatus:
    return runner.retry(job_id).to_status()
