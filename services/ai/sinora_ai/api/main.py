"""Aplikasi FastAPI layanan AI.

Jalankan: `uv run uvicorn sinora_ai.api.main:app --port 8100`. Objek `app` dibuat saat pertama kali
diakses sehingga modul ini dapat diimpor tanpa variabel lingkungan (tes memakai `create_app`).
"""

from __future__ import annotations

from collections.abc import AsyncIterator
from contextlib import asynccontextmanager
from typing import Any

import httpx
from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware

from sinora_ai import __version__
from sinora_ai.api import routes_jobs, routes_live, routes_uploads
from sinora_ai.callback import CallbackSender
from sinora_ai.config import Settings, get_settings
from sinora_ai.errors import install_handlers
from sinora_ai.mock.jobs import MockJobRunner
from sinora_ai.schemas import Health
from sinora_ai.uploads.store import UploadStore


def create_app(
    settings: Settings | None = None,
    callback_transport: httpx.AsyncBaseTransport | None = None,
) -> FastAPI:
    cfg = settings or get_settings()
    if cfg.mode != "mock":
        raise RuntimeError("SINORA_AI_MODE=real belum tersedia (menyusul di M1). Pakai mock.")

    @asynccontextmanager
    async def lifespan(app: FastAPI) -> AsyncIterator[None]:
        sender = CallbackSender(
            cfg.shared_secret,
            cfg.callback_retries,
            cfg.callback_backoff_seconds,
            transport=callback_transport,
        )
        app.state.jobs = MockJobRunner(sender, cfg.mock_stage_seconds)
        try:
            yield
        finally:
            await app.state.jobs.aclose()
            await sender.aclose()

    app = FastAPI(title="SINORA AI Service", version=__version__, lifespan=lifespan)
    app.state.settings = cfg
    app.state.uploads = UploadStore(cfg.data_dir)
    app.add_middleware(
        CORSMiddleware,
        allow_origins=[cfg.allowed_origin],
        allow_methods=["GET", "POST", "PUT", "DELETE", "OPTIONS"],
        allow_headers=["Authorization", "Content-Type", "Range"],
        expose_headers=["Content-Range", "Accept-Ranges", "Content-Length"],
    )
    install_handlers(app)

    @app.get("/v1/health", response_model=Health, tags=["health"])
    def health() -> Health:
        return Health(mode=cfg.mode, device="cpu", version=__version__)

    app.include_router(routes_uploads.router)
    app.include_router(routes_jobs.router)
    app.include_router(routes_live.router)
    return app


def __getattr__(name: str) -> Any:
    if name == "app":
        instance = create_app()
        globals()["app"] = instance
        return instance
    raise AttributeError(name)
