"""Penyimpanan unggahan bertahap di SINORA_AI_DATA_DIR/uploads/{upload_id}/ (R5.0).

Bagian ditulis ke berkas sementara lalu diganti nama secara atomik sehingga PUT idempoten.
Status unggahan disimpan di memori (cukup untuk mode mock; mode asli memakai penyimpanan
tahan restart).
"""

from __future__ import annotations

import hashlib
import os
import secrets
import shutil
import string
import threading
from dataclasses import dataclass, field
from pathlib import Path

from sinora_ai.config import MAX_UPLOAD_BYTES, PART_SIZE_BYTES
from sinora_ai.errors import ApiError
from sinora_ai.schemas import UploadCreateRequest, UploadError, UploadState, UploadStatus

_ALPHABET = string.ascii_letters + string.digits
ASSEMBLED_NAME = "original.bin"


def new_upload_id() -> str:
    return "upl_" + "".join(secrets.choice(_ALPHABET) for _ in range(20))


@dataclass
class Upload:
    upload_id: str
    meeting_id: str
    filename: str
    mime: str
    size_bytes: int | None
    status: UploadState = "receiving"
    parts: dict[int, int] = field(default_factory=dict)  # nomor bagian -> ukuran byte
    duration_ms: int | None = None
    sha256: str | None = None
    playback_ready: bool = False
    error: UploadError | None = None

    def to_status(self) -> UploadStatus:
        return UploadStatus(
            upload_id=self.upload_id,
            meeting_id=self.meeting_id,
            status=self.status,
            received_parts=sorted(self.parts),
            received_bytes=sum(self.parts.values()),
            duration_ms=self.duration_ms,
            sha256=self.sha256,
            playback_ready=self.playback_ready,
            error=self.error,
        )


class UploadStore:
    def __init__(self, data_dir: Path) -> None:
        self._root = data_dir / "uploads"
        self._root.mkdir(parents=True, exist_ok=True)
        self._uploads: dict[str, Upload] = {}
        self._lock = threading.Lock()

    def dir_for(self, upload_id: str) -> Path:
        return self._root / upload_id

    def assembled_path(self, upload_id: str) -> Path:
        return self.dir_for(upload_id) / ASSEMBLED_NAME

    def create(self, req: UploadCreateRequest) -> Upload:
        if req.size_bytes is not None and req.size_bytes > MAX_UPLOAD_BYTES:
            raise ApiError(413, "payload_too_large", "Berkas melebihi batas 2 GiB.")
        upload = Upload(
            upload_id=new_upload_id(),
            meeting_id=req.meeting_id,
            filename=req.filename,
            mime=req.mime,
            size_bytes=req.size_bytes,
        )
        (self.dir_for(upload.upload_id) / "parts").mkdir(parents=True)
        with self._lock:
            self._uploads[upload.upload_id] = upload
        return upload

    def get(self, upload_id: str) -> Upload:
        upload = self._uploads.get(upload_id)
        if upload is None:
            raise ApiError(404, "upload_not_found", "Unggahan tidak ditemukan.")
        return upload

    def put_part(self, upload: Upload, part_no: int, data: bytes) -> None:
        if upload.status != "receiving":
            raise ApiError(409, "upload_completed", "Unggahan sudah diselesaikan atau dihapus.")
        if not data:
            raise ApiError(422, "validation_error", "Bagian kosong.")
        if len(data) > PART_SIZE_BYTES:
            raise ApiError(413, "part_too_large", "Bagian melebihi 8 MiB.")
        parts_dir = self.dir_for(upload.upload_id) / "parts"
        final = parts_dir / f"{part_no:05d}.part"
        tmp = parts_dir / f".{part_no:05d}.{secrets.token_hex(4)}.tmp"
        tmp.write_bytes(data)
        os.replace(tmp, final)
        with self._lock:
            upload.parts[part_no] = len(data)

    def assemble(self, upload: Upload, total_parts: int) -> Path:
        """Gabungkan bagian 1..total_parts, isi sha256. Tidak mengubah status."""
        extra = [n for n in upload.parts if n > total_parts]
        if extra:
            raise ApiError(
                422, "part_out_of_range", f"Ada bagian di atas total_parts: {sorted(extra)}."
            )
        missing = [n for n in range(1, total_parts + 1) if n not in upload.parts]
        if missing:
            raise ApiError(409, "parts_missing", f"Bagian belum diterima: {missing[:20]}.")
        received = sum(upload.parts.values())
        if upload.size_bytes is not None and received != upload.size_bytes:
            raise ApiError(
                422,
                "validation_error",
                f"Ukuran diterima {received} byte, size_bytes {upload.size_bytes}.",
            )
        parts_dir = self.dir_for(upload.upload_id) / "parts"
        target = self.assembled_path(upload.upload_id)
        digest = hashlib.sha256()
        with target.open("wb") as out:
            for n in range(1, total_parts + 1):
                with (parts_dir / f"{n:05d}.part").open("rb") as src:
                    while chunk := src.read(1024 * 1024):
                        digest.update(chunk)
                        out.write(chunk)
        shutil.rmtree(parts_dir)
        upload.sha256 = digest.hexdigest()
        return target

    def delete(self, upload_id: str) -> None:
        """Hapus audio dan turunannya. Idempoten; status menjadi deleted bila unggahan dikenal."""
        shutil.rmtree(self.dir_for(upload_id), ignore_errors=True)
        upload = self._uploads.get(upload_id)
        if upload is not None:
            with self._lock:
                upload.status = "deleted"
                upload.playback_ready = False
