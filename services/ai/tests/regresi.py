"""Menjalankan set regresi `tests/data/regresi/*.json` melalui tahap clean → validate (R9)."""

from __future__ import annotations

import asyncio
import json
from pathlib import Path
from typing import Any, cast

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.engines.base import Engines, LlmClient
from sinora_ai.jobs.store import JobStore
from sinora_ai.pipeline import stages
from sinora_ai.pipeline.config import load_pipeline_config
from sinora_ai.pipeline.stages import RunContext
from sinora_ai.schemas import AiJobRequest
from sinora_ai.textproc.turns import Turn
from sinora_ai.uploads.media import Media
from tests.conftest import CONTRACTS, job_request

DATA = Path(__file__).parent / "data" / "regresi"
LLM_STAGES = ("clean", "segment", "extract", "compose", "validate")


def cases() -> list[Path]:
    return sorted(DATA.glob("*.json"))


def load(path: Path) -> dict[str, Any]:
    data: dict[str, Any] = json.loads(path.read_text(encoding="utf-8"))
    return data


def run_case(
    case: dict[str, Any], llm: LlmClient, work: Path, checker: LlmClient | None = None
) -> RunContext:
    request = AiJobRequest.model_validate(
        job_request("upl_regresi", meeting=case["meeting"], glossary=[{"term": "Brida"}])
    )
    store = JobStore(work)
    state = store.create(request)
    config = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    config = config.model_copy(update={"clean": config.clean.model_copy(update={"llm": False})})
    ctx = RunContext(
        job_id=state.job_id,
        request=request,
        config=config,
        store=store,
        media=cast(Media, object()),
        contracts_dir=CONTRACTS,
        resolve_sources=lambda: [],
        engines=Engines(llm=llm, checker=checker),
    )
    segments = case["segments"]
    duration = max(s["end_ms"] for s in segments)
    turns = [Turn(s["start_ms"], s["end_ms"], s["speaker"]) for s in segments]
    ctx.outputs["normalize"] = {"duration_ms": duration}
    ctx.outputs["diarize"] = stages._diarize_output(turns, [])
    ctx.outputs["transcribe"] = {"segments": [dict(s) for s in segments], "warnings": []}

    async def go() -> None:
        for stage in LLM_STAGES:
            ctx.outputs[stage] = await stages.STAGE_FUNCS[stage](ctx)

    asyncio.run(go())
    return ctx
