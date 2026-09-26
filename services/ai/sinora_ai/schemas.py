"""Model Pydantic yang mencerminkan kontrak 2.0 (contracts/schemas).

Kontrak tetap sumber kebenaran.
"""

from __future__ import annotations

from datetime import date
from typing import Annotated, Literal

from pydantic import BaseModel, ConfigDict, Field, model_validator

Stage = Literal[
    "normalize",
    "diarize",
    "transcribe",
    "clean",
    "segment",
    "extract",
    "compose",
    "validate",
    "done",
]
STAGES: tuple[Stage, ...] = (
    "normalize",
    "diarize",
    "transcribe",
    "clean",
    "segment",
    "extract",
    "compose",
    "validate",
    "done",
)
Scope = Literal["upload", "live", "playback"]
UploadState = Literal["receiving", "ready", "failed", "deleted"]
JobState = Literal["queued", "running", "succeeded", "failed"]
JobErrorCode = Literal[
    "AUDIO_NOT_FOUND",
    "AUDIO_DECODE_FAILED",
    "AUDIO_TOO_LONG",
    "STT_FAILED",
    "DIARIZATION_FAILED",
    "LLM_UNAVAILABLE",
    "LLM_INVALID_OUTPUT",
    "OUT_OF_MEMORY",
    "INTERNAL",
]
UPLOAD_ID_PATTERN = r"^upl_[A-Za-z0-9]+$"


class _Strict(BaseModel):
    model_config = ConfigDict(extra="forbid")


class Health(_Strict):
    status: Literal["ok"] = "ok"
    mode: Literal["real", "mock"]
    device: Literal["cuda", "cpu"]
    version: str


class TokenClaims(BaseModel):
    sub: str = Field(min_length=1)
    scope: Scope
    exp: int
    iat: int | None = None


class UploadCreateRequest(_Strict):
    meeting_id: str = Field(min_length=1)
    filename: str = Field(min_length=1, max_length=255)
    mime: str = Field(pattern=r"^(audio|video)/[A-Za-z0-9.+-]+(;.*)?$")
    size_bytes: int | None = Field(ge=1)


class UploadError(_Strict):
    code: Literal[
        "audio_decode_failed", "audio_too_long", "parts_missing", "size_mismatch", "internal"
    ]
    message: str


class UploadStatus(_Strict):
    upload_id: str = Field(pattern=UPLOAD_ID_PATTERN)
    meeting_id: str
    status: UploadState
    part_size_bytes: Literal[8388608] = 8388608
    received_parts: list[int]
    received_bytes: int = Field(ge=0)
    duration_ms: int | None = Field(default=None, ge=0, le=14_400_000)
    sha256: str | None = Field(default=None, pattern=r"^[a-f0-9]{64}$")
    playback_ready: bool = False
    error: UploadError | None = None


class UploadCompleteRequest(_Strict):
    total_parts: int = Field(ge=1, le=10000)


class MeetingInfo(_Strict):
    title: str
    date: date
    agenda: str | None
    participants: list[str] | None
    participants_summary: str | None


class GlossaryTerm(_Strict):
    term: str
    note: str | None = None


class JobOptions(_Strict):
    min_speakers: int | None = Field(default=None, ge=1)
    max_speakers: int | None = Field(default=None, ge=1)


class AiJobRequest(_Strict):
    meeting_id: str = Field(min_length=1)
    upload_id: str | None = Field(default=None, pattern=UPLOAD_ID_PATTERN)
    upload_ids: list[Annotated[str, Field(pattern=UPLOAD_ID_PATTERN)]] | None = Field(
        default=None, min_length=1, max_length=50
    )
    language: Literal["id"]
    meeting: MeetingInfo
    glossary: list[GlossaryTerm]
    options: JobOptions
    callback_url: str = Field(min_length=1)

    @model_validator(mode="after")
    def _one_source(self) -> AiJobRequest:
        if (self.upload_id is None) == (self.upload_ids is None):
            raise ValueError("isi tepat salah satu dari upload_id atau upload_ids")
        if self.upload_ids is not None and len(set(self.upload_ids)) != len(self.upload_ids):
            raise ValueError("upload_ids tidak boleh berisi unggahan yang sama dua kali")
        return self

    def sources(self) -> list[str]:
        """Unggahan berurutan (kontrak 2.1: upload_id tunggal atau upload_ids)."""
        if self.upload_ids is not None:
            return list(self.upload_ids)
        assert self.upload_id is not None
        return [self.upload_id]


class JobCreated(_Strict):
    job_id: str
    status: JobState = "queued"


class JobError(_Strict):
    code: JobErrorCode
    message: str
    stage: Stage


class AiJobStatus(_Strict):
    job_id: str
    meeting_id: str
    status: JobState
    stage: Stage
    progress: float = Field(ge=0, le=1)
    error: JobError | None
    started_at: str | None
    finished_at: str | None
    updated_at: str
    seq: int = Field(ge=1)
