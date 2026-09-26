"""Orchestrator pipeline (R5): urutan tahap kontrak 2.x, checkpoint, retry, status, callback.

Setiap tahap menulis `jobs/{job_id}/stage_<nama>.json` secara atomik. Saat retry (KF-21) tahap
yang checkpoint-nya valid dilewati, sehingga pekerjaan lanjut dari tahap terakhir yang berhasil.
Sebelum tahap berjalan: status `running`, `stage`, `progress` = indeks tahap / 8 ditulis ke
`job.json` (`seq` naik) dan callback `job.progress` diantrekan. Akhir: `job.succeeded` atau
`job.failed` dengan kode galat kontrak.

Pemicu gagal untuk tes: judul rapat berawalan `[fail:<tahap>]` gagal di tahap itu pada
percobaan pertama saja.
"""

from __future__ import annotations

import logging
import re
import time
from collections.abc import Callable
from typing import Any

from sinora_ai import gpu
from sinora_ai.jobs.store import JobState, now_iso
from sinora_ai.pipeline.stages import STAGE_ERROR, STAGE_FUNCS, RunContext, StageError
from sinora_ai.schemas import STAGES

log = logging.getLogger(__name__)

Notify = Callable[[JobState, str], None]
PIPELINE_STAGES = STAGES[:-1]
_LAST = len(STAGES) - 1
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
    try:
        for index, stage in enumerate(PIPELINE_STAGES):
            checkpoint = store.read_checkpoint(ctx.job_id, stage)
            if checkpoint is not None:
                log.info("job %s: tahap %s dilewati (checkpoint ada)", ctx.job_id, stage)
                output, timing = checkpoint["output"], int(checkpoint.get("timing_ms", 0))
            else:
                state.stage = stage
                state.progress = round(index / _LAST, 3)
                store.save(state)
                emit(state, "job.progress")
                _forced_failure(ctx, state, stage)
                gpu.log_vram(f"sebelum {stage}")
                started = time.monotonic()
                output = await STAGE_FUNCS[stage](ctx)
                timing = int((time.monotonic() - started) * 1000)
                gpu.release()
                gpu.log_vram(f"setelah {stage}")
                store.write_checkpoint(ctx.job_id, stage, output, timing)
            ctx.outputs[stage] = output
            timings[stage] = timing
            if stage == "normalize":
                state.playback_etag = output.get("playback_etag")
            if stop_after == stage:
                return None
        result: dict[str, Any] = ctx.outputs["validate"]["result"]
        result["timings_ms"] = timings
        store.write_result(ctx.job_id, result)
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
        gpu.release()
    return None
