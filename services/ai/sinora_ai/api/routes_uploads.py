"""/v1/uploads: unggah bertahap, complete, playback, delete (B6.2, R5.0, mock R5.12)."""

from __future__ import annotations

import re
from collections.abc import Iterator
from pathlib import Path

from fastapi import APIRouter, Depends, Query, Request, Response
from fastapi.responses import StreamingResponse

from sinora_ai.api.auth import (
    check_meeting,
    check_scope,
    decode_token,
    jwt_header,
    require_secret,
    settings_dep,
)
from sinora_ai.api.deps import uploads_dep
from sinora_ai.config import MAX_DURATION_MS, PART_SIZE_BYTES, Settings
from sinora_ai.errors import ApiError
from sinora_ai.mock.probe import probe_duration_ms
from sinora_ai.schemas import (
    UPLOAD_ID_PATTERN,
    TokenClaims,
    UploadCompleteRequest,
    UploadCreateRequest,
    UploadError,
    UploadStatus,
)
from sinora_ai.uploads.ranges import parse_range
from sinora_ai.uploads.store import Upload, UploadStore

router = APIRouter(prefix="/v1/uploads", tags=["uploads"])
_ID = re.compile(UPLOAD_ID_PATTERN)
MAX_PART_NO = 10000


def _owned(store: UploadStore, upload_id: str, claims: TokenClaims) -> Upload:
    if not _ID.match(upload_id):
        raise ApiError(404, "upload_not_found", "Unggahan tidak ditemukan.")
    upload = store.get(upload_id)
    check_meeting(claims, upload.meeting_id)
    return upload


@router.post("", status_code=201, response_model=UploadStatus)
def create_upload(
    body: UploadCreateRequest,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    check_meeting(claims, body.meeting_id)
    return store.create(body).to_status()


@router.get("/{upload_id}", response_model=UploadStatus)
def get_upload(
    upload_id: str,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    return _owned(store, upload_id, claims).to_status()


@router.put("/{upload_id}/parts/{part_no}", response_model=UploadStatus)
async def put_part(
    upload_id: str,
    part_no: int,
    request: Request,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    upload = _owned(store, upload_id, claims)
    if not 1 <= part_no <= MAX_PART_NO:
        raise ApiError(422, "part_out_of_range", "Nomor bagian harus 1 sampai 10000.")
    declared = request.headers.get("content-length")
    if declared is not None and declared.isdigit() and int(declared) > PART_SIZE_BYTES:
        raise ApiError(413, "part_too_large", "Bagian melebihi 8 MiB.")
    store.put_part(upload, part_no, await request.body())
    return upload.to_status()


@router.post("/{upload_id}/complete", response_model=UploadStatus)
def complete_upload(
    upload_id: str,
    body: UploadCompleteRequest,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    upload = _owned(store, upload_id, claims)
    if upload.status == "ready":
        return upload.to_status()
    if upload.status != "receiving":
        raise ApiError(409, "upload_completed", "Unggahan sudah gagal atau dihapus.")
    path = store.assemble(upload, body.total_parts)
    duration = probe_duration_ms(path)
    if duration > MAX_DURATION_MS:
        upload.status = "failed"
        upload.error = UploadError(code="audio_too_long", message="Rekaman lebih dari 4 jam.")
        raise ApiError(422, "audio_too_long", "Rekaman lebih dari 4 jam.")
    upload.duration_ms = duration
    upload.status = "ready"
    # Mock: berkas asli langsung dipakai untuk playback (tanpa konversi MP3 64 kbps).
    upload.playback_ready = True
    return upload.to_status()


def _iter_file(path: Path, start: int, length: int) -> Iterator[bytes]:
    with path.open("rb") as src:
        src.seek(start)
        remaining = length
        while remaining > 0:
            chunk = src.read(min(64 * 1024, remaining))
            if not chunk:
                break
            remaining -= len(chunk)
            yield chunk


@router.get("/{upload_id}/playback", response_model=None)
def playback(
    upload_id: str,
    request: Request,
    token: str = Query(...),
    settings: Settings = Depends(settings_dep),
    store: UploadStore = Depends(uploads_dep),
) -> StreamingResponse:
    claims = decode_token(token, settings.shared_secret)
    check_scope(claims, "playback")
    upload = _owned(store, upload_id, claims)
    path = store.assembled_path(upload_id)
    if upload.status != "ready" or not upload.playback_ready or not path.exists():
        raise ApiError(409, "playback_not_ready", "Audio pemutar belum siap.")
    size = path.stat().st_size
    media_type = upload.mime.split(";")[0].strip()
    headers = {"Accept-Ranges": "bytes"}
    try:
        span = parse_range(request.headers.get("range"), size)
    except ApiError:
        return StreamingResponse(
            iter(()), status_code=416, headers={**headers, "Content-Range": f"bytes */{size}"}
        )
    if span is None:
        headers["Content-Length"] = str(size)
        return StreamingResponse(_iter_file(path, 0, size), media_type=media_type, headers=headers)
    start, end = span
    length = end - start + 1
    headers["Content-Range"] = f"bytes {start}-{end}/{size}"
    headers["Content-Length"] = str(length)
    return StreamingResponse(
        _iter_file(path, start, length), status_code=206, media_type=media_type, headers=headers
    )


@router.delete(
    "/{upload_id}", status_code=204, response_class=Response, dependencies=[Depends(require_secret)]
)
def delete_upload(upload_id: str, store: UploadStore = Depends(uploads_dep)) -> Response:
    if not _ID.match(upload_id):
        raise ApiError(404, "upload_not_found", "Unggahan tidak ditemukan.")
    store.delete(upload_id)
    return Response(status_code=204)
