"""/v1/jobs: buat, status, hasil, retry, playback (kontrak 2.1, B6.2).

Endpoint server memakai `AI_API_KEY`; playback job memakai JWT scope playback (`?token=`).
Handler yang membuat tugas asyncio wajib `async def` agar berjalan di event loop aplikasi.
"""

from __future__ import annotations

import hashlib
import json
from typing import Any
from urllib.parse import urlparse

from fastapi import APIRouter, Depends, Query, Request, Response

from sinora_ai.api.auth import (
    check_meeting,
    check_scope,
    decode_token,
    require_api_key,
    settings_dep,
)
from sinora_ai.api.deps import jobs_dep, uploads_dep
from sinora_ai.config import MAX_DURATION_MS, Settings
from sinora_ai.errors import ApiError
from sinora_ai.jobs.backend import JobBackend
from sinora_ai.schemas import AiJobRequest, AiJobStatus, JobCreated
from sinora_ai.uploads.playback import serve_file
from sinora_ai.uploads.store import UploadStore

router = APIRouter(prefix="/v1/jobs", tags=["jobs"], dependencies=[Depends(require_api_key)])
public_router = APIRouter(prefix="/v1/jobs", tags=["jobs"])

MAX_IDEMPOTENCY_KEY = 255


def _fingerprint(body: AiJobRequest) -> str:
    canonical = json.dumps(body.model_dump(mode="json"), sort_keys=True, separators=(",", ":"))
    return hashlib.sha256(canonical.encode()).hexdigest()


@router.post("", status_code=202, response_model=JobCreated)
async def create_job(
    body: AiJobRequest,
    request: Request,
    response: Response,
    store: UploadStore = Depends(uploads_dep),
    backend: JobBackend = Depends(jobs_dep),
) -> JobCreated:
    url = urlparse(body.callback_url)
    if url.scheme not in ("http", "https") or not url.netloc:
        raise ApiError(422, "validation_error", "callback_url harus URL http atau https.")
    key = request.headers.get("idempotency-key")
    fingerprint = _fingerprint(body)
    if key is not None:
        if not 1 <= len(key) <= MAX_IDEMPOTENCY_KEY:
            raise ApiError(422, "validation_error", "Idempotency-Key harus 1 sampai 255 karakter.")
        existing = backend.find_idempotent(key, fingerprint)
        if existing is not None:
            response.status_code = 200
            return JobCreated(job_id=existing[0], status=existing[1])

    metas = [store.get(upload_id) for upload_id in body.sources()]
    for meta in metas:
        if meta.meeting_id != body.meeting_id:
            raise ApiError(409, "forbidden_meeting", "Unggahan milik rapat lain.")
        if meta.status == "deleted":
            raise ApiError(409, "upload_deleted", "Unggahan sudah dihapus.")
        if meta.status != "ready":
            raise ApiError(409, "upload_not_ready", "Unggahan belum berstatus ready.")
    if sum(meta.duration_ms or 0 for meta in metas) > MAX_DURATION_MS:
        raise ApiError(422, "audio_too_long", "Total durasi rekaman lebih dari 4 jam.")

    job_id = backend.submit(body, metas)
    if key is not None:
        backend.remember(key, fingerprint, job_id)
    return JobCreated(job_id=job_id)


@router.get("/{job_id}", response_model=AiJobStatus)
def job_status(job_id: str, backend: JobBackend = Depends(jobs_dep)) -> AiJobStatus:
    return backend.status(job_id)


@router.get("/{job_id}/result")
def job_result(job_id: str, backend: JobBackend = Depends(jobs_dep)) -> dict[str, Any]:
    return backend.result(job_id)


@router.post("/{job_id}/retry", status_code=202, response_model=AiJobStatus)
async def retry_job(job_id: str, backend: JobBackend = Depends(jobs_dep)) -> AiJobStatus:
    """Retry mempertahankan `job_id` yang sama; `seq` terus naik."""
    return backend.retry(job_id)


@public_router.get("/{job_id}/playback", response_model=None)
async def job_playback(
    job_id: str,
    request: Request,
    token: str = Query(default=""),  # kosong → 401 token_invalid (kontrak), bukan 422
    settings: Settings = Depends(settings_dep),
    store: UploadStore = Depends(uploads_dep),
    backend: JobBackend = Depends(jobs_dep),
) -> Response:
    claims = decode_token(token, settings.jwt_secret)
    check_scope(claims, "playback")
    job_request = backend.request(job_id)
    check_meeting(claims, job_request.meeting_id)
    metas = [store.get(upload_id) for upload_id in job_request.sources()]
    path, media_type, etag = backend.job_playback_source(job_id, metas)
    return serve_file(request, path, media_type, etag)
