"""Progres job berbobot waktu: monoton, tahap panjang berbobot besar, laporan di dalam tahap
(juga dari thread lain), dan laju per tahap dipelajari dari job yang berhasil."""

from __future__ import annotations

import asyncio
import json
from itertools import pairwise
from pathlib import Path
from typing import Any

import pytest

from sinora_ai.engines.base import Engines
from sinora_ai.jobs.store import JobState
from sinora_ai.pipeline import orchestrator, progress, stages
from sinora_ai.pipeline.progress import DEFAULT_RATES, ProgressPlan
from sinora_ai.pipeline.stages import RunContext
from tests.fakes import FakeLlm
from tests.unit.test_transcribe_stage import make_ctx

STAGES = orchestrator.PIPELINE_STAGES


def test_rencana_monoton_dan_tahap_bersambung() -> None:
    plan = ProgressPlan(STAGES)
    values = [plan.at(s, f) for s in STAGES for f in (0, 0.25, 0.5, 0.75, 1)]
    assert values[0] == 0.0
    assert values == sorted(values)
    assert all(v < 1 for v in values)
    for a, b in pairwise(STAGES):
        assert plan.at(a, 1) == pytest.approx(plan.at(b, 0), abs=0.002)


def test_compose_dan_extract_berbobot_terbesar() -> None:
    plan = ProgressPlan(STAGES)
    assert max(STAGES, key=plan.weight) == "compose"
    # Dulu indeks/8: compose dimulai di 0,75. Sekarang mendekati porsi waktunya (± 60%).
    assert 0.5 < plan.at("compose") < 0.7
    assert plan.at("tahap_asing") == 0.0
    assert plan.at("compose", float("nan")) == plan.at("compose")


def test_laju_rusak_atau_asing_diabaikan(tmp_path: Path) -> None:
    assert progress.load_rates(tmp_path) == {}
    (tmp_path / progress.RATES_FILE).write_text("{bukan json", encoding="utf-8")
    assert progress.load_rates(tmp_path) == {}
    (tmp_path / progress.RATES_FILE).write_text(
        json.dumps({"compose": 9.0, "extract": -1, "asing": 3, "diarize": "x"}), encoding="utf-8"
    )
    assert progress.load_rates(tmp_path) == {"compose": 9.0}


def test_laju_dipelajari_dengan_rata_rata_bergerak(tmp_path: Path) -> None:
    rates = progress.updated_rates({}, {"compose": 600_000, "diarize": 0}, duration_ms=3_600_000)
    # 600 s / 60 menit = 10 s/menit; 0,7 x 7,5 + 0,3 x 10 = 8,25
    assert rates["compose"] == pytest.approx(8.25)
    assert rates["diarize"] == DEFAULT_RATES["diarize"]
    assert progress.updated_rates({}, {"compose": 600_000}, duration_ms=30_000) == DEFAULT_RATES
    progress.save_rates(tmp_path, rates)
    assert progress.load_rates(tmp_path)["compose"] == pytest.approx(8.25)


def _pipeline(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> tuple[RunContext, list[tuple[str, str | None, float]]]:
    events: list[tuple[str, str | None, float]] = []
    for name in STAGES:

        def make(stage: str) -> Any:
            async def run(ctx: RunContext) -> dict[str, Any]:
                if stage == "transcribe":  # dari thread, seperti asyncio.to_thread di tahap asli
                    await asyncio.to_thread(lambda: [ctx.report_progress(f) for f in (0.5, 0.9)])
                elif stage == "compose":
                    for f in (0.2, 0.1, 0.6):  # mundur tidak boleh membuat progres turun
                        ctx.report_progress(f)
                if stage == "normalize":
                    return {"duration_ms": 1_200_000}
                return {"result": {"items": []}} if stage == "validate" else {}

            return run

        monkeypatch.setitem(stages.STAGE_FUNCS, name, make(name))
    monkeypatch.setattr(orchestrator, "PROGRESS_MIN_INTERVAL_S", 0.0)
    ctx = make_ctx(tmp_path, Engines(llm=FakeLlm(lambda s, p, schema: {})), wav=False)
    return ctx, events


def test_orchestrator_melaporkan_kemajuan_dalam_tahap_dan_belajar_laju(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    ctx, events = _pipeline(monkeypatch, tmp_path)

    def notify(state: JobState, event: str) -> None:
        events.append((event, state.stage, state.progress))

    asyncio.run(orchestrator.run_pipeline(ctx, notify))

    values = [p for _, _, p in events]
    assert values == sorted(values)
    assert events[-1] == ("job.succeeded", "done", 1.0)
    plan = ProgressPlan(STAGES)
    in_stage = {(s, p) for e, s, p in events if e == "job.progress" and p != plan.at(str(s))}
    assert ("transcribe", plan.at("transcribe", 0.9)) in in_stage
    assert ("compose", plan.at("compose", 0.6)) in in_stage
    assert not any(s == "compose" and p == plan.at("compose", 0.1) for s, p in in_stage)
    learned = progress.load_rates(ctx.store.root.parent)
    assert set(learned) == set(DEFAULT_RATES)


def test_laporan_dibatasi_waktu(monkeypatch: pytest.MonkeyPatch, tmp_path: Path) -> None:
    ctx, events = _pipeline(monkeypatch, tmp_path)
    monkeypatch.setattr(orchestrator, "PROGRESS_MIN_INTERVAL_S", 3600.0)

    def notify(state: JobState, event: str) -> None:
        events.append((event, state.stage, state.progress))

    asyncio.run(orchestrator.run_pipeline(ctx, notify))
    progress_events = [e for e in events if e[0] == "job.progress"]
    assert len(progress_events) == len(STAGES)  # hanya satu per awal tahap
