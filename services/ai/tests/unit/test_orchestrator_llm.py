"""Siklus hidup model LLM dalam satu job (R5.9): tetap termuat selama tahap LLM berurutan,
dilepas sebelum tahap GPU lain, setelah tahap LLM terakhir, dan saat job gagal."""

from __future__ import annotations

import asyncio
from pathlib import Path
from typing import Any

import pytest

from sinora_ai.engines.base import Engines
from sinora_ai.pipeline import orchestrator, stages
from sinora_ai.pipeline.stages import RunContext, StageError
from tests.fakes import FakeLlm
from tests.unit.test_transcribe_stage import make_ctx


def _fake_pipeline(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path, fail_at: str | None = None
) -> tuple[RunContext, list[str]]:
    events: list[str] = []

    class Llm(FakeLlm):
        async def unload(self) -> None:
            await super().unload()
            events.append("unload")

    for name in orchestrator.PIPELINE_STAGES:

        def make(stage: str) -> Any:
            async def run(ctx: RunContext) -> dict[str, Any]:
                events.append(stage)
                if stage == fail_at:
                    raise StageError("LLM_UNAVAILABLE", "Ollama tidak dapat dihubungi")
                return {"result": {"items": []}} if stage == "validate" else {}

            return run

        monkeypatch.setitem(stages.STAGE_FUNCS, name, make(name))
    ctx = make_ctx(tmp_path, Engines(llm=Llm(lambda s, p, schema: {})), wav=False)
    return ctx, events


def test_llm_tetap_termuat_antar_tahap_llm_dan_dilepas_setelah_compose(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    ctx, events = _fake_pipeline(monkeypatch, tmp_path)
    assert asyncio.run(orchestrator.run_pipeline(ctx)) is not None
    assert events == [
        "normalize",
        "unload",  # sebelum diarize (GPU)
        "diarize",
        "unload",  # sebelum transcribe (GPU)
        "transcribe",
        "clean",
        "segment",  # embedding di CPU: LLM tetap termuat
        "extract",
        "compose",
        "unload",  # setelah tahap LLM terakhir
        "validate",
        "unload",  # akhir job
    ]


def test_llm_dilepas_sebelum_segment_bila_embedding_di_gpu(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    ctx, events = _fake_pipeline(monkeypatch, tmp_path)
    ctx.config = ctx.config.model_copy(
        update={"embedding": ctx.config.embedding.model_copy(update={"device": "cuda"})}
    )
    asyncio.run(orchestrator.run_pipeline(ctx))
    assert events[events.index("segment") - 1] == "unload"
    assert events[events.index("extract") - 1] == "segment"


def test_llm_dilepas_saat_job_gagal_dan_galat_unload_diabaikan(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    ctx, events = _fake_pipeline(monkeypatch, tmp_path, fail_at="extract")
    assert asyncio.run(orchestrator.run_pipeline(ctx)) is None
    assert events[-2:] == ["extract", "unload"]
    assert ctx.store.load(ctx.job_id).status == "failed"

    async def broken() -> None:
        raise RuntimeError("Ollama mati")

    ctx2, _ = _fake_pipeline(monkeypatch, tmp_path / "b")
    assert ctx2.engines.llm is not None
    monkeypatch.setattr(ctx2.engines.llm, "unload", broken)
    assert asyncio.run(orchestrator.run_pipeline(ctx2)) is not None  # job tetap berhasil


def test_llm_pemeriksa_ikut_dilepas(monkeypatch: pytest.MonkeyPatch, tmp_path: Path) -> None:
    ctx, events = _fake_pipeline(monkeypatch, tmp_path)
    checker = FakeLlm(lambda s, p, schema: {})
    ctx.engines = Engines(llm=ctx.engines.llm, checker=checker)
    asyncio.run(orchestrator.run_pipeline(ctx))
    assert checker.unloads == events.count("unload") == 4
