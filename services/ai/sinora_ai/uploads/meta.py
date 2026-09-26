"""Metadata unggahan yang tahan restart: satu meta.json per unggahan, ditulis atomik.

Dipilih alih-alih SQLite karena metadata berada di folder yang sama dengan berkasnya (hapus satu
folder = hapus semuanya), tanpa migrasi, dan kerusakan hanya berdampak ke satu unggahan.
"""

from __future__ import annotations

import json
import logging
import os
import secrets
from dataclasses import asdict, dataclass, fields
from pathlib import Path
from typing import Any, Literal

from sinora_ai.schemas import UploadState
from sinora_ai.uploads.paths import META_NAME, UploadPaths, is_valid_upload_id

log = logging.getLogger(__name__)

PlaybackState = Literal["none", "pending", "converting", "ready", "failed"]


@dataclass
class UploadMeta:
    upload_id: str
    meeting_id: str
    filename: str  # hanya label; tidak pernah dipakai sebagai path
    mime: str
    size_bytes: int | None
    created_at: float
    updated_at: float
    status: UploadState = "receiving"
    received_parts: list[int] | None = (
        None  # dibekukan saat complete; sebelum itu dari folder parts/
    )
    received_bytes: int | None = None
    duration_ms: int | None = None
    sha256: str | None = None
    playback: PlaybackState = "none"
    playback_etag: str | None = None
    error_code: str | None = None
    error_message: str | None = None

    def to_dict(self) -> dict[str, Any]:
        return asdict(self)

    @classmethod
    def from_dict(cls, data: dict[str, Any]) -> UploadMeta:
        known = {f.name for f in fields(cls)}
        return cls(**{k: v for k, v in data.items() if k in known})

    def set_error(self, code: str | None, message: str | None = None) -> None:
        self.error_code = code
        self.error_message = message if code else None


def write_json_atomic(path: Path, data: dict[str, Any]) -> None:
    tmp = path.with_name(f".{path.name}.{secrets.token_hex(4)}.tmp")
    with tmp.open("w", encoding="utf-8") as out:
        json.dump(data, out, ensure_ascii=False, indent=1)
        out.flush()
        os.fsync(out.fileno())
    os.replace(tmp, path)


class JsonMetaRepo:
    def __init__(self, paths: UploadPaths) -> None:
        self._paths = paths

    def save(self, meta: UploadMeta) -> None:
        write_json_atomic(self._paths.meta(meta.upload_id), meta.to_dict())

    def load(self, upload_id: str) -> UploadMeta | None:
        """Baca meta satu unggahan langsung dari disk (dipakai worker di proses lain)."""
        if not is_valid_upload_id(upload_id):
            return None
        path = self._paths.meta(upload_id)
        try:
            return UploadMeta.from_dict(json.loads(path.read_text(encoding="utf-8")))
        except (OSError, ValueError, TypeError):
            return None

    def load_all(self) -> list[UploadMeta]:
        result: list[UploadMeta] = []
        for folder in sorted(self._paths.root.iterdir()):
            meta_file = folder / META_NAME
            if not (folder.is_dir() and is_valid_upload_id(folder.name) and meta_file.exists()):
                continue
            try:
                meta = UploadMeta.from_dict(json.loads(meta_file.read_text(encoding="utf-8")))
            except (OSError, ValueError, TypeError):
                log.exception("meta unggahan %s rusak, dilewati", folder.name)
                continue
            if meta.upload_id == folder.name:
                result.append(meta)
        return result
