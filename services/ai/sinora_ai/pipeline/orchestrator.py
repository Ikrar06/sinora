"""Orchestrator pipeline (R5): urutan tahap kontrak 2.x, checkpoint, retry, status, callback.

Setiap tahap menulis `jobs/{job_id}/stage_<nama>.json` secara atomik. Saat retry (KF-21) tahap
yang checkpoint-nya valid dilewati, sehingga pekerjaan lanjut dari tahap terakhir yang berhasil.
Sebelum tahap berjalan: status `running`, `stage`, dan `progress` berbobot waktu
(`pipeline/progress.py`) ditulis ke `job.json` (`seq` naik) dan callback `job.progress`
diantrekan. Tahap panjang (`transcribe`, `extract`, `compose`) melaporkan kemajuan di dalam
tahap lewat `ctx.report_progress`, paling sering sekali per `PROGRESS_MIN_INTERVAL_S`.
Akhir: `job.succeeded` atau `job.failed` dengan kode galat kontrak.

**LLM (R5.9):** model Ollama dibiarkan termuat selama tahap LLM berurutan (`clean`, `segment`,
`extract`, `compose`) sehingga tidak dimuat ulang tiap tahap. Model dilepas (`keep_alive: 0`)
setelah tahap LLM terakhir (`compose`), sebelum tahap GPU lain (`diarize`, `transcribe`, atau
`segment` bila embedding di CUDA), dan selalu di akhir job, termasuk saat gagal.

Pemicu gagal untuk tes: judul rapat berawalan `[fail:<tahap>]` gagal di tahap itu pada
percobaan pertama saja.
"""

from __future__ import annotations

import asyncio
import logging
import re
import threading
import time
from collections.abc import Callable
from typing import Any

from sinora_ai import gpu
from sinora_ai.jobs.store import JobState, now_iso
from sinora_ai.pipeline import progress as progress_rates
from sinora_ai.pipeline.progress import ProgressPlan
from sinora_ai.pipeline.stages import STAGE_ERROR, STAGE_FUNCS, RunContext, StageError
from sinora_ai.schemas import STAGES

log = logging.getLogger(__name__)

Notify = Callable[[JobState, str], None]
PIPELINE_STAGES = STAGES[:-1]
LAST_LLM_STAGE = "compose"
GPU_STAGES = frozenset({"diarize", "transcribe"})
PROGRESS_MIN_INTERVAL_S = 10.0
PROGRESS_MIN_STEP = 0.01
_FAIL_RE = re.compile(r"^\[fail:([a-z]+)\]")


def _no_notify(state: JobState, event: str) -> None:
    return None


def _forced_failure(ctx: RunContext, state: JobState, stage: str) -> None:
    match = _FAIL_RE.match(ctx.request.meeting.title)
    if match and match.group(1) == stage and state.attempt == 1:
        raise StageError(
            STAGE_ERROR[stage], f"Kegagalan buatan di tahap {stage} (judul [fail:...])"
        )


def _fail(ctx: RunContext, state: JobState, code: str, message: str, notify: Notify) -> None:
    state.status = "failed"
    state.set_error(code, message)
    state.finished_at = now_iso()
    ctx.store.save(state)
    notify(state, "job.failed")


def _needs_free_gpu(ctx: RunContext, stage: str) -> bool:
    """Tahap yang memuat model GPU lain: LLM harus dilepas dulu agar VRAM cukup."""
    return stage in GPU_STAGES or (stage == "segment" and ctx.config.embedding.device == "cuda")


async def release_llm(ctx: RunContext) -> None:
    """Lepas model LLM dari VRAM; galat diabaikan (dicatat) agar tidak menggagalkan job."""
    for llm in ctx.engines.llm_clients():
        try:
            await llm.unload()
        except Exception:
            log.exception("job %s: gagal melepas LLM", ctx.job_id)


def _progress_reporter(
    ctx: RunContext, state: JobState, plan: ProgressPlan, stage: str, emit: Notify
) -> Callable[[float], None]:
    """Pelapor kemajuan dalam tahap: naik monoton, dibatasi waktu dan selisih, aman dipanggil dari
    thread lain (tahap `transcribe` berjalan di `asyncio.to_thread`)."""
    loop = asyncio.get_running_loop()
    loop_thread = threading.get_ident()
    last_emit = time.monotonic()

    def apply(fraction: float) -> None:
        nonlocal last_emit
        if state.stage != stage or state.status != "running":
            return
        value = plan.at(stage, fraction)
        now = time.monotonic()
        if value < state.progress + PROGRESS_MIN_STEP or now - last_emit < PROGRESS_MIN_INTERVAL_S:
            return
        last_emit = now
        state.progress = value
        ctx.store.save(state)
        emit(state, "job.progress")

    def report(fraction: float) -> None:
        if threading.get_ident() == loop_thread:
            apply(fraction)
        else:
            loop.call_soon_threadsafe(apply, fraction)

    return report


def _learn_rates(ctx: RunContext, fresh: dict[str, int]) -> None:
    """Perbarui laju per tahap dari tahap yang benar-benar dijalankan job ini (bukan checkpoint)."""
    if ctx.engines.llm is None or not fresh:
        return  # mode stub: waktunya bukan waktu mesin sungguhan
    data_dir = ctx.store.root.parent
    duration = int(ctx.outputs.get("normalize", {}).get("duration_ms", 0))
    rates = progress_rates.updated_rates(progress_rates.load_rates(data_dir), fresh, duration)
    progress_rates.save_rates(data_dir, rates)


async def run_pipeline(
    ctx: RunContext, notify: Notify | None = None, stop_after: str | None = None
) -> dict[str, Any] | None:
    """Jalankan job sampai selesai (atau sampai `stop_after` untuk CLI). Kembalikan AiResult."""
    emit = notify or _no_notify
    store = ctx.store
    state = store.load(ctx.job_id)
    state.status = "running"
    state.started_at = state.started_at or now_iso()
    state.error = None
    state.finished_at = None
    timings: dict[str, int] = {}
    fresh: dict[str, int] = {}
    plan = ProgressPlan(PIPELINE_STAGES, progress_rates.load_rates(store.root.parent))
    try:
        for stage in PIPELINE_STAGES:
            checkpoint = store.read_checkpoint(ctx.job_id, stage)
            if checkpoint is not None:
                log.info("job %s: tahap %s dilewati (checkpoint ada)", ctx.job_id, stage)
                output, timing = checkpoint["output"], int(checkpoint.get("timing_ms", 0))
            else:
                state.stage = stage
                state.progress = max(state.progress, plan.at(stage))
                store.save(state)
                emit(state, "job.progress")
                ctx.report_progress = _progress_reporter(ctx, state, plan, stage, emit)
                _forced_failure(ctx, state, stage)
                if _needs_free_gpu(ctx, stage):
                    await release_llm(ctx)
                gpu.log_vram(f"sebelum {stage}")
                started = time.monotonic()
                output = await STAGE_FUNCS[stage](ctx)
                timing = int((time.monotonic() - started) * 1000)
                gpu.release()
                gpu.log_vram(f"setelah {stage}")
                ctx.report_progress = lambda fraction: None
                fresh[stage] = timing
                store.write_checkpoint(ctx.job_id, stage, output, timing)
                if stage == LAST_LLM_STAGE:
                    await release_llm(ctx)
            ctx.outputs[stage] = output
            timings[stage] = timing
            if stage == "normalize":
                state.playback_etag = output.get("playback_etag")
            if stop_after == stage:
                return None
        result: dict[str, Any] = ctx.outputs["validate"]["result"]
        result["timings_ms"] = timings
        store.write_result(ctx.job_id, result)
        _learn_rates(ctx, fresh)
        state.stage = "done"
        state.progress = 1.0
        state.status = "succeeded"
        state.finished_at = now_iso()
        store.save(state)
        emit(state, "job.succeeded")
        return result
    except StageError as exc:
        log.warning("job %s gagal di %s: %s", ctx.job_id, state.stage, exc.message)
        _fail(ctx, state, exc.code, exc.message, emit)
    except Exception as exc:
        oom = gpu.is_oom(exc)
        log.exception("job %s gagal tak terduga di %s", ctx.job_id, state.stage)
        code = "OUT_OF_MEMORY" if oom else "INTERNAL"
        message = "Memori GPU tidak cukup." if oom else f"Galat internal: {type(exc).__name__}"
        _fail(ctx, state, code, message, emit)
    finally:
        await release_llm(ctx)
        gpu.release()
    return None
