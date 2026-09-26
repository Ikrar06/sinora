"""Penyimpanan unggahan bertahap di SINORA_AI_DATA_DIR/uploads/{upload_id}/ (R5.0).

- `meta.json` (ditulis atomik) menyimpan status sehingga tahan restart; dimuat saat layanan mulai.
- `parts/NNNNN.part` ditulis ke berkas sementara lalu diganti nama secara atomik (PUT idempoten).
  Daftar bagian dihitung dari folder ini sampai complete, lalu dibekukan di meta.
- `original.bin` berkas gabungan; `playback.mp3` audio pemutar (mode real).
Semua operasi berjalan di event loop; I/O berat (gabung + sha256) dipindah ke thread.
"""

from __future__ import annotations

import asyncio
import hashlib
import os
import secrets
import shutil
import string
import time
from pathlib import Path

from sinora_ai.config import MAX_UPLOAD_BYTES, PART_SIZE_BYTES
from sinora_ai.errors import ApiError
from sinora_ai.schemas import UploadCreateRequest, UploadError, UploadStatus
from sinora_ai.uploads.meta import JsonMetaRepo, UploadMeta
from sinora_ai.uploads.paths import UploadPaths, is_valid_upload_id

_ALPHABET = string.ascii_letters + string.digits


def new_upload_id() -> str:
    return "upl_" + "".join(secrets.choice(_ALPHABET) for _ in range(20))


def _write_atomic(path: Path, data: bytes) -> None:
    tmp = path.with_name(f".{path.name}.{secrets.token_hex(4)}.tmp")
    tmp.write_bytes(data)
    os.replace(tmp, path)


def _concat_sha256(sources: list[Path], target: Path) -> str:
    digest = hashlib.sha256()
    tmp = target.with_name(f".{target.name}.tmp")
    with tmp.open("wb") as out:
        for source in sources:
            with source.open("rb") as src:
                while chunk := src.read(1024 * 1024):
                    digest.update(chunk)
                    out.write(chunk)
    os.replace(tmp, target)
    return digest.hexdigest()


def file_sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as src:
        while chunk := src.read(1024 * 1024):
            digest.update(chunk)
    return digest.hexdigest()


def ensure_not_deleted(meta: UploadMeta) -> None:
    if meta.status == "deleted":
        raise ApiError(409, "upload_deleted", "Unggahan sudah dihapus.")


class UploadStore:
    def __init__(self, data_dir: Path) -> None:
        self.paths = UploadPaths(data_dir)
        self._repo = JsonMetaRepo(self.paths)
        self._uploads: dict[str, UploadMeta] = {m.upload_id: m for m in self._repo.load_all()}
        self._locks: dict[str, asyncio.Lock] = {}

    # ---------- akses ----------

    def all(self) -> list[UploadMeta]:
        return list(self._uploads.values())

    def get(self, upload_id: str) -> UploadMeta:
        meta = self._uploads.get(upload_id) if is_valid_upload_id(upload_id) else None
        if meta is None:
            raise ApiError(404, "upload_not_found", "Unggahan tidak ditemukan.")
        return meta

    def lock(self, upload_id: str) -> asyncio.Lock:
        return self._locks.setdefault(upload_id, asyncio.Lock())

    def save(self, meta: UploadMeta) -> None:
        meta.updated_at = time.time()
        self._repo.save(meta)

    def scan_parts(self, upload_id: str) -> dict[int, int]:
        """Bagian yang ada di folder parts/: nomor -> ukuran byte."""
        parts_dir = self.paths.parts(upload_id)
        found: dict[int, int] = {}
        if parts_dir.is_dir():
            for entry in os.scandir(parts_dir):
                stem, dot, ext = entry.name.partition(".")
                if dot and ext == "part" and stem.isdigit():
                    found[int(stem)] = entry.stat().st_size
        return found

    def received(self, meta: UploadMeta) -> tuple[list[int], int]:
        """(nomor bagian urut naik, total byte); beku setelah complete, kosong bila terhapus."""
        if meta.status == "deleted":
            return [], 0
        if meta.received_parts is not None:
            return sorted(meta.received_parts), meta.received_bytes or 0
        found = self.scan_parts(meta.upload_id)
        return sorted(found), sum(found.values())

    def last_activity(self, meta: UploadMeta) -> float:
        parts_dir = self.paths.parts(meta.upload_id)
        mtime = parts_dir.stat().st_mtime if parts_dir.is_dir() else 0.0
        return max(meta.updated_at, mtime)

    def to_status(self, meta: UploadMeta) -> UploadStatus:
        parts, received_bytes = self.received(meta)
        error = (
            UploadError.model_validate({"code": meta.error_code, "message": meta.error_message})
            if meta.error_code
            else None
        )
        return UploadStatus(
            upload_id=meta.upload_id,
            meeting_id=meta.meeting_id,
            status=meta.status,
            received_parts=parts,
            received_bytes=received_bytes,
            duration_ms=meta.duration_ms,
            sha256=meta.sha256,
            playback_ready=meta.status == "ready" and meta.playback == "ready",
            error=error,
        )

    # ---------- operasi ----------

    def create(self, req: UploadCreateRequest) -> UploadMeta:
        if req.size_bytes is not None and req.size_bytes > MAX_UPLOAD_BYTES:
            raise ApiError(413, "payload_too_large", "Berkas melebihi batas 2 GiB.")
        now = time.time()
        meta = UploadMeta(
            upload_id=new_upload_id(),
            meeting_id=req.meeting_id,
            filename=req.filename,
            mime=req.mime,
            size_bytes=req.size_bytes,
            created_at=now,
            updated_at=now,
        )
        self.paths.parts(meta.upload_id).mkdir(parents=True)
        self.save(meta)
        self._uploads[meta.upload_id] = meta
        return meta

    async def put_part(self, meta: UploadMeta, part_no: int, data: bytes) -> None:
        if not data:
            raise ApiError(422, "validation_error", "Bagian kosong.")
        if len(data) > PART_SIZE_BYTES:
            raise ApiError(413, "part_too_large", "Bagian melebihi 8 MiB.")
        async with self.lock(meta.upload_id):
            ensure_not_deleted(meta)
            if meta.status != "receiving":
                raise ApiError(409, "upload_completed", "Unggahan sudah diselesaikan.")
            parts = self.scan_parts(meta.upload_id)
            total = sum(parts.values()) - parts.get(part_no, 0) + len(data)
            if total > MAX_UPLOAD_BYTES:
                raise ApiError(413, "payload_too_large", "Total unggahan melebihi batas 2 GiB.")
            path = self.paths.part(meta.upload_id, part_no)
            await asyncio.to_thread(_write_atomic, path, data)

    async def assemble(self, meta: UploadMeta, total_parts: int) -> None:
        """Gabungkan bagian 1..total_parts ke original.bin, isi sha256 dan bekukan daftar bagian.

        Dipanggil dengan kunci unggahan dipegang. Tidak mengubah status.
        """
        parts = self.scan_parts(meta.upload_id)
        extra = sorted(n for n in parts if n > total_parts)
        if extra:
            raise ApiError(422, "part_out_of_range", f"Ada bagian di atas total_parts: {extra}.")
        missing = [n for n in range(1, total_parts + 1) if n not in parts]
        if missing:
            raise ApiError(409, "parts_missing", f"Bagian belum diterima: {missing[:20]}.")
        received = sum(parts.values())
        if meta.size_bytes is not None and received != meta.size_bytes:
            raise ApiError(
                422,
                "size_mismatch",
                f"Ukuran diterima {received} byte, size_bytes {meta.size_bytes}.",
            )
        sources = [self.paths.part(meta.upload_id, n) for n in range(1, total_parts + 1)]
        target = self.paths.original(meta.upload_id)
        meta.sha256 = await asyncio.to_thread(_concat_sha256, sources, target)
        meta.received_parts = list(range(1, total_parts + 1))
        meta.received_bytes = received

    def drop_parts(self, meta: UploadMeta) -> None:
        shutil.rmtree(self.paths.parts(meta.upload_id), ignore_errors=True)

    def delete_files(self, upload_id: str) -> None:
        """Hapus audio dan turunannya. Idempoten; meta tetap sebagai tanda status deleted."""
        folder = self.paths.dir(upload_id)
        meta = self._uploads.get(upload_id)
        if meta is None:
            shutil.rmtree(folder, ignore_errors=True)
            return
        shutil.rmtree(self.paths.parts(upload_id), ignore_errors=True)
        for path in folder.glob("*"):
            if path.is_file() and path.name != "meta.json":
                path.unlink(missing_ok=True)
        meta.status = "deleted"
        meta.playback = "none"
        meta.playback_etag = None
        self.save(meta)

    def purge(self, upload_id: str) -> None:
        """Hapus unggahan seluruhnya, termasuk meta (dipakai pembersihan unggahan basi)."""
        shutil.rmtree(self.paths.dir(upload_id), ignore_errors=True)
        self._uploads.pop(upload_id, None)
        self._locks.pop(upload_id, None)
