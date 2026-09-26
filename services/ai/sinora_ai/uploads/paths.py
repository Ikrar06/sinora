"""Path berkas unggahan. Semua path diturunkan dari upload_id yang tervalidasi, tidak pernah dari
nama berkas klien, dan selalu berada di dalam SINORA_AI_DATA_DIR/uploads."""

from __future__ import annotations

import re
from pathlib import Path

UPLOAD_ID_RE = re.compile(r"^upl_[A-Za-z0-9]{1,64}$")

META_NAME = "meta.json"
PARTS_DIR = "parts"
ORIGINAL_NAME = "original.bin"
PLAYBACK_NAME = "playback.mp3"


def is_valid_upload_id(upload_id: str) -> bool:
    return UPLOAD_ID_RE.fullmatch(upload_id) is not None


class UploadPaths:
    def __init__(self, data_dir: Path) -> None:
        self.root = (data_dir / "uploads").resolve()
        self.root.mkdir(parents=True, exist_ok=True)

    def dir(self, upload_id: str) -> Path:
        if not is_valid_upload_id(upload_id):
            raise ValueError(f"upload_id tidak valid: {upload_id!r}")
        path = (self.root / upload_id).resolve()
        if path.parent != self.root:
            raise ValueError("path unggahan keluar dari direktori data")
        return path

    def meta(self, upload_id: str) -> Path:
        return self.dir(upload_id) / META_NAME

    def parts(self, upload_id: str) -> Path:
        return self.dir(upload_id) / PARTS_DIR

    def part(self, upload_id: str, part_no: int) -> Path:
        return self.parts(upload_id) / f"{part_no:05d}.part"

    def original(self, upload_id: str) -> Path:
        return self.dir(upload_id) / ORIGINAL_NAME

    def playback(self, upload_id: str) -> Path:
        return self.dir(upload_id) / PLAYBACK_NAME
