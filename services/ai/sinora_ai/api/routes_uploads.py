"""/v1/uploads: unggah bertahap, complete, playback, delete (B6.2, R5.0).

Perilaku sisi kontrak sama untuk mode mock dan real; perbedaannya ada di AudioProcessor.
"""

from __future__ import annotations

from fastapi import APIRouter, Depends, Query, Request, Response

from sinora_ai.api.auth import (
    check_meeting,
    check_scope,
    decode_token,
    jwt_header,
    jwt_or_api_key,
    require_api_key,
    settings_dep,
)
from sinora_ai.api.deps import jobs_dep, processor_dep, uploads_dep
from sinora_ai.config import MAX_DURATION_MS, PART_SIZE_BYTES, Settings
from sinora_ai.errors import ApiError
from sinora_ai.mock.jobs import MockJobRunner
from sinora_ai.schemas import TokenClaims, UploadCompleteRequest, UploadCreateRequest, UploadStatus
from sinora_ai.uploads.media import MediaError
from sinora_ai.uploads.meta import UploadMeta
from sinora_ai.uploads.paths import is_valid_upload_id
from sinora_ai.uploads.playback import serve_file
from sinora_ai.uploads.processor import PLAYBACK_FAILED_MESSAGE, AudioProcessor
from sinora_ai.uploads.store import UploadStore, ensure_not_deleted

router = APIRouter(prefix="/v1/uploads", tags=["uploads"])
MAX_PART_NO = 10000


def _owned(store: UploadStore, upload_id: str, claims: TokenClaims | None) -> UploadMeta:
    """Unggahan milik rapat pada token; `claims=None` berarti server web (AI_API_KEY)."""
    meta = store.get(upload_id)
    if claims is not None:
        check_meeting(claims, meta.meeting_id)
    return meta


@router.post("", status_code=201, response_model=UploadStatus)
async def create_upload(
    body: UploadCreateRequest,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    check_meeting(claims, body.meeting_id)
    return store.to_status(store.create(body))


@router.get("/{upload_id}", response_model=UploadStatus)
async def get_upload(
    upload_id: str,
    claims: TokenClaims | None = Depends(jwt_or_api_key("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    return store.to_status(_owned(store, upload_id, claims))


@router.put("/{upload_id}/parts/{part_no}", response_model=UploadStatus)
async def put_part(
    upload_id: str,
    part_no: int,
    request: Request,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
) -> UploadStatus:
    meta = _owned(store, upload_id, claims)
    if not 1 <= part_no <= MAX_PART_NO:
        raise ApiError(422, "part_out_of_range", "Nomor bagian harus 1 sampai 10000.")
    declared = request.headers.get("content-length")
    if declared is not None and declared.isdigit() and int(declared) > PART_SIZE_BYTES:
        raise ApiError(413, "part_too_large", "Bagian melebihi 8 MiB.")
    await store.put_part(meta, part_no, await request.body())
    return store.to_status(meta)


def _fail(store: UploadStore, meta: UploadMeta, code: str, message: str) -> ApiError:
    meta.status = "failed"
    meta.set_error(code, message)
    store.save(meta)
    store.drop_parts(meta)
    return ApiError(422, code, message)


@router.post("/{upload_id}/complete", response_model=UploadStatus)
async def complete_upload(
    upload_id: str,
    body: UploadCompleteRequest,
    claims: TokenClaims = Depends(jwt_header("upload")),
    store: UploadStore = Depends(uploads_dep),
    processor: AudioProcessor = Depends(processor_dep),
) -> UploadStatus:
    meta = _owned(store, upload_id, claims)
    async with store.lock(upload_id):
        ensure_not_deleted(meta)
        if meta.status == "ready":
            return store.to_status(meta)
        if meta.status != "receiving":
            raise ApiError(409, "upload_completed", "Unggahan sudah gagal.")
        await store.assemble(meta, body.total_parts)
        try:
            duration = await processor.probe_duration_ms(store.paths.original(upload_id))
        except MediaError as exc:
            # Probe yang gagal atau melewati batas waktu berarti berkas tidak dapat dipakai.
            raise _fail(store, meta, "audio_decode_failed", exc.message) from exc
        if duration > MAX_DURATION_MS:
            raise _fail(store, meta, "audio_too_long", "Rekaman lebih dari 4 jam.")
        meta.duration_ms = duration
        meta.status = "ready"
        processor.start_playback(meta)
        store.save(meta)
        store.drop_parts(meta)
        return store.to_status(meta)


@router.get("/{upload_id}/playback", response_model=None)
async def playback(
    upload_id: str,
    request: Request,
    token: str = Query(...),
    settings: Settings = Depends(settings_dep),
    store: UploadStore = Depends(uploads_dep),
    processor: AudioProcessor = Depends(processor_dep),
) -> Response:
    claims = decode_token(token, settings.jwt_secret)
    check_scope(claims, "playback")
    meta = _owned(store, upload_id, claims)
    ensure_not_deleted(meta)
    path, media_type = processor.playback_source(meta)
    if meta.status != "ready" or meta.playback != "ready" or not path.exists():
        message = (
            PLAYBACK_FAILED_MESSAGE
            if meta.playback == "failed"
            else "Audio pemutar belum siap. Coba lagi sebentar."
        )
        raise ApiError(409, "playback_not_ready", message)
    return serve_file(request, path, media_type, meta.playback_etag)


@router.delete(
    "/{upload_id}",
    status_code=204,
    response_class=Response,
    dependencies=[Depends(require_api_key)],
)
async def delete_upload(
    upload_id: str,
    store: UploadStore = Depends(uploads_dep),
    runner: MockJobRunner = Depends(jobs_dep),
    processor: AudioProcessor = Depends(processor_dep),
) -> Response:
    if not is_valid_upload_id(upload_id):
        raise ApiError(404, "upload_not_found", "Unggahan tidak ditemukan.")
    if upload_id in runner.uploads_in_use():
        raise ApiError(409, "upload_in_use", "Unggahan masih dipakai pekerjaan yang berjalan.")
    async with store.lock(upload_id):
        store.delete_files(upload_id)
    processor.forget_upload(upload_id)
    return Response(status_code=204)
