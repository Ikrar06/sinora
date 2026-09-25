"""Konfigurasi dari variabel lingkungan (nama mengikuti kontrak 2.0, B6.1)."""

from __future__ import annotations

from functools import lru_cache
from pathlib import Path
from typing import Literal

from pydantic import AliasChoices, Field
from pydantic_settings import BaseSettings, SettingsConfigDict

_PACKAGE_DIR = Path(__file__).resolve().parent
DEFAULT_CONTRACTS_DIR = _PACKAGE_DIR.parent.parent.parent / "contracts"
DEFAULT_DATA_DIR = _PACKAGE_DIR.parent / ".data"

PART_SIZE_BYTES = 8 * 1024 * 1024
MAX_UPLOAD_BYTES = 2 * 1024 * 1024 * 1024
MAX_DURATION_MS = 4 * 60 * 60 * 1000
JWT_MAX_TTL_S = 900


def _env(name: str) -> AliasChoices:
    return AliasChoices(name)


class Settings(BaseSettings):
    model_config = SettingsConfigDict(extra="ignore", populate_by_name=True)

    mode: Literal["mock", "real"] = Field(default="mock", validation_alias=_env("SINORA_AI_MODE"))
    shared_secret: str = Field(min_length=1, validation_alias=_env("AI_SHARED_SECRET"))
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

    @property
    def allowed_origin(self) -> str:
        """Origin CORS dari APP_URL (tanpa garis miring akhir atau path)."""
        return self.app_url.rstrip("/")


@lru_cache
def get_settings() -> Settings:
    return Settings()
