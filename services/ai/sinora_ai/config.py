"""Konfigurasi dari variabel lingkungan (nama mengikuti kontrak 2.1, B6.1)."""

from __future__ import annotations

import re
from functools import lru_cache
from pathlib import Path
from typing import Literal

from pydantic import AliasChoices, Field, field_validator
from pydantic_settings import BaseSettings, SettingsConfigDict

_PACKAGE_DIR = Path(__file__).resolve().parent
DEFAULT_CONTRACTS_DIR = _PACKAGE_DIR.parent.parent.parent / "contracts"
DEFAULT_DATA_DIR = _PACKAGE_DIR.parent / ".data"
DEFAULT_CONFIG_DIR = _PACKAGE_DIR.parent / "configs"

PART_SIZE_BYTES = 8 * 1024 * 1024
MAX_UPLOAD_BYTES = 2 * 1024 * 1024 * 1024
MAX_DURATION_MS = 4 * 60 * 60 * 1000
JWT_MAX_TTL_S = 900
IDEMPOTENCY_TTL_S = 24 * 3600


def _env(name: str) -> AliasChoices:
    return AliasChoices(name)


class Settings(BaseSettings):
    model_config = SettingsConfigDict(extra="ignore", populate_by_name=True)

    mode: Literal["mock", "real"] = Field(default="mock", validation_alias=_env("SINORA_AI_MODE"))
    # Kontrak 2.1: tiga rahasia terpisah (AI_SHARED_SECRET dihapus).
    api_key: str = Field(min_length=1, validation_alias=_env("AI_API_KEY"))
    """Bearer server web → AI."""
    jwt_secret: str = Field(min_length=1, validation_alias=_env("AI_JWT_SECRET"))
    """Kunci HS256 token browser → AI."""
    callback_secret: str = Field(min_length=1, validation_alias=_env("AI_CALLBACK_SECRET"))
    """Kunci HMAC callback AI → web."""
    app_url: str = Field(min_length=1, validation_alias=_env("APP_URL"))
    data_dir: Path = Field(default=DEFAULT_DATA_DIR, validation_alias=_env("SINORA_AI_DATA_DIR"))
    contracts_dir: Path = Field(
        default=DEFAULT_CONTRACTS_DIR, validation_alias=_env("SINORA_AI_CONTRACTS_DIR")
    )
    mock_stage_seconds: float = Field(
        default=3.0, ge=0, validation_alias=_env("SINORA_AI_MOCK_STAGE_SECONDS")
    )
    mock_live_interval_seconds: float = Field(
        default=2.0, ge=0, validation_alias=_env("SINORA_AI_MOCK_LIVE_INTERVAL_SECONDS")
    )
    callback_retries: int = Field(
        default=3, ge=0, validation_alias=_env("SINORA_AI_CALLBACK_RETRIES")
    )
    callback_backoff_seconds: float = Field(
        default=0.5, ge=0, validation_alias=_env("SINORA_AI_CALLBACK_BACKOFF_SECONDS")
    )
    jobs_backend: Literal["mock", "pipeline"] = Field(
        default="mock", validation_alias=_env("SINORA_AI_JOBS_BACKEND")
    )
    ffmpeg_bin: str = Field(default="ffmpeg", validation_alias=_env("SINORA_AI_FFMPEG_BIN"))
    ffprobe_bin: str = Field(default="ffprobe", validation_alias=_env("SINORA_AI_FFPROBE_BIN"))
    probe_concurrency: int = Field(
        default=2, ge=1, validation_alias=_env("SINORA_AI_PROBE_CONCURRENCY")
    )
    transcode_concurrency: int = Field(
        default=1, ge=1, validation_alias=_env("SINORA_AI_TRANSCODE_CONCURRENCY")
    )
    probe_timeout_seconds: float = Field(
        default=60.0, gt=0, validation_alias=_env("SINORA_AI_PROBE_TIMEOUT_SECONDS")
    )
    transcode_timeout_seconds: float = Field(
        default=1800.0, gt=0, validation_alias=_env("SINORA_AI_TRANSCODE_TIMEOUT_SECONDS")
    )
    upload_stale_hours: float = Field(
        default=24.0, gt=0, validation_alias=_env("SINORA_AI_UPLOAD_STALE_HOURS")
    )
    cleanup_interval_seconds: float = Field(
        default=3600.0, gt=0, validation_alias=_env("SINORA_AI_CLEANUP_INTERVAL_SECONDS")
    )
    # Backend pipeline (B-M1-02). Nama REDIS_URL mengikuti infra; sengaja tanpa default agar tidak
    # diam-diam memakai Redis lain di localhost:6379.
    redis_url: str | None = Field(default=None, validation_alias=_env("REDIS_URL"))
    queue_name: str = Field(default="sinora-ai", validation_alias=_env("SINORA_AI_QUEUE_NAME"))
    config_dir: Path = Field(
        default=DEFAULT_CONFIG_DIR, validation_alias=_env("SINORA_AI_CONFIG_DIR")
    )
    pipeline_config: Path | None = Field(
        default=None, validation_alias=_env("SINORA_AI_PIPELINE_CONFIG")
    )
    stub_stage_seconds: float = Field(
        default=0.0, ge=0, validation_alias=_env("SINORA_AI_STUB_STAGE_SECONDS")
    )
    callback_drain_seconds: float = Field(
        default=30.0, ge=0, validation_alias=_env("SINORA_AI_CALLBACK_DRAIN_SECONDS")
    )
    worker_lock_ttl_seconds: int = Field(
        default=30, ge=2, validation_alias=_env("SINORA_AI_WORKER_LOCK_TTL_SECONDS")
    )
    job_timeout_seconds: int = Field(
        default=6 * 3600, ge=60, validation_alias=_env("SINORA_AI_JOB_TIMEOUT_SECONDS")
    )
    # Mesin nyata (engines/factory.py): kosong = semua stub, "all", atau daftar dipisah koma.
    real_engines: str = Field(default="", validation_alias=_env("SINORA_AI_REAL_ENGINES"))
    ollama_url: str = Field(
        default="http://127.0.0.1:11434",
        validation_alias=AliasChoices("SINORA_AI_OLLAMA_URL", "OLLAMA_HOST"),
    )
    """`SINORA_AI_OLLAMA_URL`; `OLLAMA_HOST` (nama bawaan Ollama) diterima sebagai cadangan."""
    live_wait_poll_seconds: float = Field(
        default=5.0, gt=0, validation_alias=_env("SINORA_AI_LIVE_WAIT_POLL_SECONDS")
    )
    """Jeda pemeriksaan penanda live saat worker menunda job baru (R5.9)."""
    model_dir: Path | None = Field(default=None, validation_alias=_env("SINORA_MODEL_DIR"))
    """Direktori cache model faster-whisper (unduh sekali, lalu offline)."""
    llm_timeout_seconds: float = Field(
        default=600.0, gt=0, validation_alias=_env("SINORA_AI_LLM_TIMEOUT_SECONDS")
    )
    external_llm_allowed: bool = Field(
        default=False, validation_alias=_env("SINORA_AI_IZINKAN_LLM_EKSTERNAL")
    )
    """Izin LLM eksternal (ADR-006). `ya` hanya untuk instalasi di luar Brida; bawaan mati."""
    gemini_api_key: str | None = Field(default=None, validation_alias=_env("GEMINI_API_KEY"))
    gemini_url: str = Field(
        default="https://generativelanguage.googleapis.com/v1beta",
        validation_alias=_env("SINORA_AI_GEMINI_URL"),
    )

    cors_origins: str = Field(default="", validation_alias=_env("AI_CORS_ORIGINS"))
    """Origin web tambahan selain `APP_URL`, dipisah koma, masing-masing `skema://host[:port]`
    tanpa path (contoh: web dibuka dari `localhost` dan dari nama Funnel). `*` ditolak."""

    @field_validator("cors_origins")
    @classmethod
    def _cors_origins_valid(cls, value: str) -> str:
        for item in (v.strip() for v in value.split(",")):
            if item and not re.fullmatch(r"https?://[^/\s*]+/?", item):
                raise ValueError(
                    f"AI_CORS_ORIGINS: '{item}' bukan origin (bentuk: https://host[:port], "
                    "tanpa path dan tanpa '*')"
                )
        return value

    @field_validator("external_llm_allowed", mode="before")
    @classmethod
    def _izin_ya_tidak(cls, value: object) -> object:
        """Terima `ya`/`tidak` selain nilai boolean biasa (`true`, `1`, ...)."""
        if isinstance(value, str) and value.strip().lower() in {"ya", "tidak"}:
            return value.strip().lower() == "ya"
        return value

    @field_validator("gemini_api_key", mode="before")
    @classmethod
    def _kunci_kosong_none(cls, value: object) -> object:
        return None if isinstance(value, str) and not value.strip() else value

    @field_validator("ollama_url")
    @classmethod
    def _ollama_scheme(cls, value: str) -> str:
        """`OLLAMA_HOST` gaya Ollama sering tanpa skema (`ollama:11434`); tambahkan `http://`."""
        value = value.strip().rstrip("/")
        return value if "://" in value else f"http://{value}"

    @property
    def allowed_origin(self) -> str:
        """Origin CORS dari APP_URL (tanpa garis miring akhir atau path)."""
        return self.app_url.rstrip("/")

    @property
    def allowed_origins(self) -> list[str]:
        """Origin yang diizinkan untuk CORS dan `Origin` WebSocket: `APP_URL` ditambah
        `AI_CORS_ORIGINS` (tanpa duplikat, urutan terjaga). Tidak ada daftar bawaan di kode."""
        origins = [self.allowed_origin]
        for extra in self.cors_origins_list:
            if extra not in origins:
                origins.append(extra)
        return origins

    @property
    def cors_origins_list(self) -> list[str]:
        return [o.strip().rstrip("/") for o in self.cors_origins.split(",") if o.strip()]


@lru_cache
def get_settings() -> Settings:
    return Settings()
