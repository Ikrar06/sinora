"""Tugas worker: jalankan satu job pipeline (dipanggil RQ di proses anak, atau langsung di tes)."""

from __future__ import annotations

import asyncio
import logging
from typing import Any

import httpx

from sinora_ai.callback import CallbackQueue, CallbackSender
from sinora_ai.config import Settings, get_settings
from sinora_ai.engines.factory import build_engines
from sinora_ai.jobs.store import JobState, JobStore, now_iso
from sinora_ai.pipeline.config import load_pipeline_config
from sinora_ai.pipeline.orchestrator import run_pipeline
from sinora_ai.pipeline.stages import RunContext, SourceAudio, StageError
from sinora_ai.schemas import AiJobRequest
from sinora_ai.uploads.media import CommandRunner
from sinora_ai.uploads.meta import JsonMetaRepo
from sinora_ai.uploads.paths import UploadPaths

log = logging.getLogger(__name__)


def upload_resolver(settings: Settings, request: AiJobRequest) -> Any:
    """Berkas asli unggahan berurutan; AUDIO_NOT_FOUND bila tidak ready atau sudah dihapus."""
    paths = UploadPaths(settings.data_dir)
    repo = JsonMetaRepo(paths)

    def resolve() -> list[SourceAudio]:
        out: list[SourceAudio] = []
        for upload_id in request.sources():
            meta = repo.load(upload_id)
            original = paths.original(upload_id)
            if meta is None or meta.status != "ready" or not original.exists():
                raise StageError("AUDIO_NOT_FOUND", f"Audio unggahan {upload_id} tidak tersedia.")
            out.append(SourceAudio(original, upload_id))
        return out

    return resolve


def status_payload(state: JobState, event: str) -> dict[str, Any]:
    payload: dict[str, Any] = state.to_status().model_dump(mode="json")
    payload["event"] = event
    return payload


async def execute(
    job_id: str,
    settings: Settings,
    command_runner: CommandRunner | None = None,
    callback_transport: httpx.AsyncBaseTransport | None = None,
) -> None:
    from sinora_ai.api.main import make_media  # hindari impor melingkar saat modul dimuat

    store = JobStore(settings.data_dir)
    sender = CallbackSender(
        settings.callback_secret,
        settings.callback_retries,
        settings.callback_backoff_seconds,
        transport=callback_transport,
    )
    callbacks = CallbackQueue(sender)

    def notify(state: JobState, event: str) -> None:
        callbacks.put(state.callback_url, status_payload(state, event))

    try:
        request = store.request(job_id)
        try:
            config = load_pipeline_config(settings.config_dir, settings.pipeline_config)
            media = make_media(settings, command_runner)
            engines = build_engines(settings, config)
        except Exception as exc:  # konfigurasi rusak atau ffmpeg hilang: gagal jelas, bukan crash
            log.exception("job %s: lingkungan worker tidak siap", job_id)
            mark_failed(store, job_id, "INTERNAL", f"Lingkungan worker tidak siap: {exc}", notify)
            return
        ctx = RunContext(
            job_id=job_id,
            request=request,
            config=config,
            store=store,
            media=media,
            contracts_dir=settings.contracts_dir,
            resolve_sources=upload_resolver(settings, request),
            stub_seconds=settings.stub_stage_seconds,
            engines=engines,
        )
        if settings.redis_url:
            # R5.9: jangan mulai job baru selama sesi transkrip live nyata memakai GPU.
            from sinora_ai.live.flag import LiveFlag, wait_until_idle
            from sinora_ai.worker.queue import connect

            flag = LiveFlag(connect(settings.redis_url))
            await wait_until_idle(flag, settings.live_wait_poll_seconds, job_id)
        await run_pipeline(ctx, notify)
    finally:
        await callbacks.drain(settings.callback_drain_seconds)
        await callbacks.aclose()
        await sender.aclose()


def mark_failed(
    store: JobStore,
    job_id: str,
    code: str,
    message: str,
    notify: Any = None,
    only_if_active: bool = False,
) -> JobState | None:
    state = store.load(job_id)
    if only_if_active and not state.active:
        return None
    state.status = "failed"
    state.set_error(code, message)
    state.finished_at = now_iso()
    store.save(state)
    if notify is not None:
        notify(state, "job.failed")
    return state


def process_job(job_id: str) -> None:
    """Titik masuk RQ (`sinora_ai.worker.tasks.process_job`)."""
    settings = get_settings()
    asyncio.run(execute(job_id, settings))
