"""Penyimpanan job backend pipeline (B-M1-02).

Tata letak `SINORA_AI_DATA_DIR/jobs/{job_id}/`:

    job.json            status (AiJobStatus + attempt, upload_ids, callback_url, playback_etag)
    request.json        AiJobRequest asli
    stage_<nama>.json   checkpoint per tahap: {"stage", "version", "timing_ms", "output"}
    normalized.wav      hasil normalize (dihapus retensi bersama unggahannya)
    playback.mp3        pemutar per job, satu linimasa dengan segments[].start_ms
    result.json         AiResult 2.0

Status disimpan di berkas, bukan di Redis: API dan worker membaca berkas yang sama (keduanya di
mesin AI), dan Redis hanya membawa pesan "jalankan job_id". Penulis `job.json` hanya satu per
fase: API saat create dan retry, worker selama job berjalan. `seq` naik di setiap penulisan dan
tetap naik lintas retry (kontrak 2.1).

`Idempotency-Key` disimpan di `SINORA_AI_DATA_DIR/idempotency/<sha256(key)>.json` agar tahan
restart.
"""

from __future__ import annotations

import hashlib
import json
import re
import secrets
import shutil
import time
from dataclasses import asdict, dataclass, field, fields
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

from sinora_ai.config import IDEMPOTENCY_TTL_S
from sinora_ai.errors import ApiError
from sinora_ai.schemas import AiJobRequest, AiJobStatus, JobError, Stage
from sinora_ai.schemas import JobState as JobStatusName
from sinora_ai.uploads.meta import write_json_atomic

JOB_ID_RE = re.compile(r"^job_[0-9a-f]{16}$")
CHECKPOINT_VERSION = 1
NORMALIZED_NAME = "normalized.wav"
PLAYBACK_NAME = "playback.mp3"


def now_iso() -> str:
    return datetime.now(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")


def new_job_id() -> str:
    return "job_" + secrets.token_hex(8)


@dataclass
class JobState:
    job_id: str
    meeting_id: str
    upload_ids: list[str]
    callback_url: str
    status: JobStatusName = "queued"
    stage: Stage = "normalize"
    progress: float = 0.0
    error: dict[str, str] | None = None
    started_at: str | None = None
    finished_at: str | None = None
    updated_at: str = ""
    seq: int = 0
    attempt: int = 1
    playback_etag: str | None = None
    extra: dict[str, Any] = field(default_factory=dict)

    @property
    def active(self) -> bool:
        return self.status in ("queued", "running")

    def set_error(self, code: str, message: str) -> None:
        self.error = {"code": code, "message": message, "stage": self.stage}

    def to_status(self) -> AiJobStatus:
        return AiJobStatus(
            job_id=self.job_id,
            meeting_id=self.meeting_id,
            status=self.status,
            stage=self.stage,
            progress=self.progress,
            error=JobError.model_validate(self.error) if self.error else None,
            started_at=self.started_at,
            finished_at=self.finished_at,
            updated_at=self.updated_at,
            seq=self.seq,
        )

    @classmethod
    def from_dict(cls, data: dict[str, Any]) -> JobState:
        known = {f.name for f in fields(cls)}
        return cls(**{k: v for k, v in data.items() if k in known})


class JobStore:
    def __init__(self, data_dir: Path) -> None:
        self.root = (data_dir / "jobs").resolve()
        self.root.mkdir(parents=True, exist_ok=True)
        self._idem = (data_dir / "idempotency").resolve()
        self._idem.mkdir(parents=True, exist_ok=True)

    # ---------- path ----------

    def dir(self, job_id: str) -> Path:
        if not JOB_ID_RE.fullmatch(job_id):
            raise ApiError(404, "job_not_found", "Pekerjaan tidak ditemukan.")
        return self.root / job_id

    def checkpoint_path(self, job_id: str, stage: str) -> Path:
        return self.dir(job_id) / f"stage_{stage}.json"

    def normalized_path(self, job_id: str) -> Path:
        return self.dir(job_id) / NORMALIZED_NAME

    def playback_path(self, job_id: str) -> Path:
        return self.dir(job_id) / PLAYBACK_NAME

    # ---------- job.json ----------

    def create(self, request: AiJobRequest, job_id: str | None = None) -> JobState:
        state = JobState(
            job_id=job_id or new_job_id(),
            meeting_id=request.meeting_id,
            upload_ids=request.sources(),
            callback_url=request.callback_url,
        )
        folder = self.dir(state.job_id)
        folder.mkdir(parents=True, exist_ok=True)
        write_json_atomic(folder / "request.json", request.model_dump(mode="json"))
        self.save(state)
        return state

    def exists(self, job_id: str) -> bool:
        return (
            JOB_ID_RE.fullmatch(job_id) is not None and (self.root / job_id / "job.json").exists()
        )

    def load(self, job_id: str) -> JobState:
        path = self.dir(job_id) / "job.json"
        try:
            return JobState.from_dict(json.loads(path.read_text(encoding="utf-8")))
        except FileNotFoundError as exc:
            raise ApiError(404, "job_not_found", "Pekerjaan tidak ditemukan.") from exc

    def save(self, state: JobState) -> None:
        """Tulis status; setiap penulisan menaikkan `seq` dan memperbarui `updated_at`."""
        state.seq += 1
        state.updated_at = now_iso()
        data = asdict(state)
        write_json_atomic(self.dir(state.job_id) / "job.json", data)

    def request(self, job_id: str) -> AiJobRequest:
        path = self.dir(job_id) / "request.json"
        return AiJobRequest.model_validate_json(path.read_text(encoding="utf-8"))

    def all(self) -> list[JobState]:
        out: list[JobState] = []
        for folder in sorted(self.root.iterdir()):
            if JOB_ID_RE.fullmatch(folder.name) and (folder / "job.json").exists():
                try:
                    out.append(self.load(folder.name))
                except (ValueError, TypeError):
                    continue
        return out

    # ---------- checkpoint dan hasil ----------

    def read_checkpoint(self, job_id: str, stage: str) -> dict[str, Any] | None:
        """Checkpoint yang valid, atau None bila tidak ada atau rusak (tahap diulang)."""
        path = self.checkpoint_path(job_id, stage)
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
        except (OSError, ValueError):
            return None
        if (
            not isinstance(data, dict)
            or data.get("stage") != stage
            or data.get("version") != CHECKPOINT_VERSION
            or not isinstance(data.get("output"), dict)
        ):
            return None
        return data

    def write_checkpoint(
        self, job_id: str, stage: str, output: dict[str, Any], timing_ms: int
    ) -> None:
        payload = {
            "stage": stage,
            "version": CHECKPOINT_VERSION,
            "timing_ms": timing_ms,
            "output": output,
        }
        write_json_atomic(self.checkpoint_path(job_id, stage), payload)

    def write_result(self, job_id: str, result: dict[str, Any]) -> None:
        write_json_atomic(self.dir(job_id) / "result.json", result)

    def read_result(self, job_id: str) -> dict[str, Any]:
        data: dict[str, Any] = json.loads(
            (self.dir(job_id) / "result.json").read_text(encoding="utf-8")
        )
        return data

    def delete_audio(self, job_id: str) -> None:
        """Retensi: hapus audio turunan job (normalized.wav, playback.mp3); teks tetap."""
        for path in (self.normalized_path(job_id), self.playback_path(job_id)):
            path.unlink(missing_ok=True)

    def purge(self, job_id: str) -> None:
        shutil.rmtree(self.dir(job_id), ignore_errors=True)

    # ---------- Idempotency-Key ----------

    def _idem_path(self, key: str) -> Path:
        return self._idem / (hashlib.sha256(key.encode()).hexdigest() + ".json")

    def find_idempotent(self, key: str, fingerprint: str) -> str | None:
        path = self._idem_path(key)
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
        except (OSError, ValueError):
            return None
        if data.get("expires_at", 0) < time.time():
            path.unlink(missing_ok=True)
            return None
        job_id = data.get("job_id")
        if not (isinstance(job_id, str) and self.exists(job_id)):
            path.unlink(missing_ok=True)
            return None
        if data.get("fingerprint") != fingerprint:
            raise ApiError(
                409, "idempotency_conflict", "Idempotency-Key sudah dipakai untuk isi yang berbeda."
            )
        return job_id

    def remember(self, key: str, fingerprint: str, job_id: str) -> None:
        write_json_atomic(
            self._idem_path(key),
            {
                "fingerprint": fingerprint,
                "job_id": job_id,
                "expires_at": time.time() + IDEMPOTENCY_TTL_S,
            },
        )
