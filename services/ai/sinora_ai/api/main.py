"""Aplikasi FastAPI layanan AI.

Jalankan: `uv run uvicorn sinora_ai.api.main:app --port 8100`. Objek `app` dibuat saat pertama kali
diakses sehingga modul ini dapat diimpor tanpa variabel lingkungan (tes memakai `create_app`).

Mode dan backend:
- `SINORA_AI_MODE=mock`: unggahan tanpa ffmpeg (durasi dari header WAV, playback berkas asli).
- `SINORA_AI_MODE=real`: unggahan dengan ffprobe dan konversi MP3 64 kbps (butuh ffmpeg).
- `SINORA_AI_JOBS_BACKEND=mock` (default): job dan live dari fixture/naskah.
- `SINORA_AI_JOBS_BACKEND=pipeline`: job sungguhan lewat Redis + worker (`python -m
  sinora_ai.worker.run`); wajib mode `real` dan `REDIS_URL`.
"""

from __future__ import annotations

import asyncio
import contextlib
import shutil
from collections.abc import AsyncIterator, Callable
from contextlib import asynccontextmanager
from typing import Any

import httpx
from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware

from sinora_ai import __version__
from sinora_ai.api import routes_jobs, routes_live, routes_uploads
from sinora_ai.callback import CallbackSender
from sinora_ai.config import Settings, get_settings
from sinora_ai.contract import missing_contract_files
from sinora_ai.errors import install_handlers
from sinora_ai.jobs.backend import JobBackend, PipelineBackend
from sinora_ai.jobs.store import JobStore
from sinora_ai.mock.jobs import MockJobRunner
from sinora_ai.pipeline.config import load_pipeline_config
from sinora_ai.schemas import Health
from sinora_ai.uploads.cleanup import cleanup_loop
from sinora_ai.uploads.media import CommandRunner, Media, SubprocessRunner
from sinora_ai.uploads.processor import AudioProcessor, FfmpegProcessor, MockProcessor
from sinora_ai.uploads.store import UploadStore
from sinora_ai.worker.queue import make_enqueue, require_redis_url

SAMPLE_RESULT_WARNING = "Hasil contoh: pipeline asli belum tersedia"


def _check_binaries(cfg: Settings) -> None:
    missing = [b for b in (cfg.ffmpeg_bin, cfg.ffprobe_bin) if shutil.which(b) is None]
    if missing:
        raise RuntimeError(
            f"SINORA_AI_MODE=real butuh {', '.join(missing)} di PATH "
            "(atur SINORA_AI_FFMPEG_BIN/SINORA_AI_FFPROBE_BIN atau pakai mode mock)."
        )


def _check_contracts(cfg: Settings) -> None:
    missing = missing_contract_files(cfg.contracts_dir)
    if missing:
        raise RuntimeError(
            f"Berkas kontrak tidak ditemukan di {cfg.contracts_dir}: {', '.join(missing)}. "
            "Atur SINORA_AI_CONTRACTS_DIR atau mount ../contracts:/contracts:ro."
        )


def make_media(cfg: Settings, runner: CommandRunner | None) -> Media:
    if runner is None:
        _check_binaries(cfg)
        runner = SubprocessRunner()
    return Media(
        runner,
        ffmpeg=cfg.ffmpeg_bin,
        ffprobe=cfg.ffprobe_bin,
        probe_concurrency=cfg.probe_concurrency,
        transcode_concurrency=cfg.transcode_concurrency,
        probe_timeout=cfg.probe_timeout_seconds,
        transcode_timeout=cfg.transcode_timeout_seconds,
    )


def _make_processor(
    cfg: Settings, store: UploadStore, runner: CommandRunner | None
) -> AudioProcessor:
    if cfg.mode == "mock":
        return MockProcessor(store)
    return FfmpegProcessor(store, make_media(cfg, runner))


def create_app(
    settings: Settings | None = None,
    callback_transport: httpx.AsyncBaseTransport | None = None,
    command_runner: CommandRunner | None = None,
    enqueue: Callable[[str], None] | None = None,
) -> FastAPI:
    cfg = settings or get_settings()
    _check_contracts(cfg)
    device = "cpu"
    if cfg.jobs_backend == "pipeline":
        if cfg.mode != "real":
            raise RuntimeError("SINORA_AI_JOBS_BACKEND=pipeline wajib SINORA_AI_MODE=real.")
        if enqueue is None:
            require_redis_url(cfg)
        device = load_pipeline_config(cfg.config_dir, cfg.pipeline_config).device
    store = UploadStore(cfg.data_dir)
    processor = _make_processor(cfg, store, command_runner)
    # Job mock di mode real: hasil fixture tidak sesuai audio yang diunggah.
    warnings = [SAMPLE_RESULT_WARNING] if cfg.mode == "real" else []

    @asynccontextmanager
    async def lifespan(app: FastAPI) -> AsyncIterator[None]:
        sender = CallbackSender(
            cfg.callback_secret,
            cfg.callback_retries,
            cfg.callback_backoff_seconds,
            transport=callback_transport,
        )
        backend: JobBackend
        if cfg.jobs_backend == "pipeline":
            backend = PipelineBackend(
                JobStore(cfg.data_dir), enqueue or make_enqueue(cfg), processor
            )
        else:
            backend = MockJobRunner(
                sender, cfg.mock_stage_seconds, processor, cfg.contracts_dir, warnings
            )
        app.state.jobs = backend
        processor.resume()
        cleaner = asyncio.create_task(
            cleanup_loop(store, cfg.upload_stale_hours * 3600, cfg.cleanup_interval_seconds)
        )
        try:
            yield
        finally:
            cleaner.cancel()
            with contextlib.suppress(asyncio.CancelledError):
                await cleaner
            await processor.aclose()
            await backend.aclose()
            await sender.aclose()

    # Mode real bisa diekspos ke internet (Funnel/tunnel): tanpa halaman dokumentasi otomatis, jadi
    # satu-satunya endpoint tanpa kredensial adalah /v1/health. Kontrak ada di contracts/openapi.
    docs = cfg.mode == "mock"
    app = FastAPI(
        title="SINORA AI Service",
        version=__version__,
        lifespan=lifespan,
        docs_url="/docs" if docs else None,
        redoc_url="/redoc" if docs else None,
        openapi_url="/openapi.json" if docs else None,
    )
    app.state.settings = cfg
    app.state.uploads = store
    app.state.processor = processor
    app.state.live_runtime = routes_live.build_live_runtime(cfg)
    app.add_middleware(
        CORSMiddleware,
        allow_origins=[cfg.allowed_origin],
        allow_methods=["GET", "POST", "PUT", "DELETE", "OPTIONS"],
        allow_headers=[
            "Authorization",
            "Content-Type",
            "Range",
            "If-Range",
            "If-None-Match",
            "Idempotency-Key",
        ],
        expose_headers=[
            "Content-Range",
            "Accept-Ranges",
            "Content-Length",
            "ETag",
            "Last-Modified",
        ],
    )
    install_handlers(app)

    @app.get("/v1/health", response_model=Health, tags=["health"])
    def health() -> Health:
        return Health(mode=cfg.mode, device=device, version=__version__)

    app.include_router(routes_uploads.router)
    app.include_router(routes_jobs.router)
    app.include_router(routes_jobs.public_router)
    app.include_router(routes_live.router)
    return app


def __getattr__(name: str) -> Any:
    if name == "app":
        instance = create_app()
        globals()["app"] = instance
        return instance
    raise AttributeError(name)
