from __future__ import annotations

import asyncio
from datetime import date
from pathlib import Path
from typing import Any

import pytest

from sinora_ai.engines.base import Engines, LlmUnavailable
from sinora_ai.pipeline import stages
from sinora_ai.pipeline.compose import (
    PLACEHOLDER,
    ComposeParams,
    ComposeStats,
    Group,
    compose_group,
    groups_for,
    rewrite_items,
)
from sinora_ai.pipeline.extract import EvidenceOut, repair_evidence
from sinora_ai.pipeline.stages import StageError
from sinora_ai.textproc.evidence import Evidence, locate_quote
from sinora_ai.textproc.merge import DraftItem, TopicSpan
from sinora_ai.textproc.speakers import TranscriptSegment
from tests.fakes import FakeLlm, ScriptedLlm

SEGS = [
    TranscriptSegment(1, 0, 10_000, "SPK_1", "iye pak, berkas sudah seratus tujuh puluh empat ji",
                      "Iye Pak, berkas sudah seratus tujuh puluh empat."),
    TranscriptSegment(2, 10_000, 20_000, "SPK_2", "kita koordinasi dengan camat", ""),
    TranscriptSegment(3, 400_000, 410_000, "SPK_1", "lanjut anggaran kegiatan", ""),
]  # fmt: skip
BY_ID = {s.id: s for s in SEGS}
PARAMS = ComposeParams("Rapat", date(2026, 9, 23), "per_topic", 15 * 60_000, 20, 85.0)


def test_locate_quote_persis_dan_meleset() -> None:
    texts = [SEGS[0].text_clean, SEGS[0].text_raw]
    assert locate_quote("berkas sudah seratus tujuh puluh empat", texts) == (
        "berkas sudah seratus tujuh puluh empat"
    )
    assert locate_quote("IYE PAK berkas", texts) == "Iye Pak, berkas"
    assert locate_quote("berkas sudah seratus tujuh puluh lima", texts) == (
        "berkas sudah seratus tujuh puluh empat"
    )
    assert locate_quote("rapat ditunda sampai minggu depan", texts) is None
    assert locate_quote("  ", texts) is None


def test_repair_evidence() -> None:
    evidence = [
        EvidenceOut(segment_id=1, quote="Berkas sudah seratus tujuh puluh empat"),
        EvidenceOut(segment_id=1, quote="berkas sudah seratus tujuh puluh empat"),
        EvidenceOut(segment_id=2, quote="kita rapat lagi besok"),
        EvidenceOut(segment_id=99, quote="tidak ada"),
        EvidenceOut(segment_id=2, quote=" ".join(["camat"] * 30)),
    ]
    out = repair_evidence(evidence, BY_ID, 20, 85)
    assert out[0] == Evidence(1, "berkas sudah seratus tujuh puluh empat")
    assert len([e for e in out if e.segment_id == 1]) == 1  # duplikat setelah perbaikan disatukan
    assert Evidence(2, "kita rapat lagi besok") in out  # tidak ditemukan: dipertahankan
    assert Evidence(99, "tidak ada") in out  # segmen tidak ada: dipertahankan
    assert len(out[-1].quote.split()) == 20


def item(i: int, topic: str | None, seg: int, text: str = "Butir") -> DraftItem:
    return DraftItem("pokok_pembahasan", text, (Evidence(seg, "x"),), ("SPK_1",), None, None,
                     topic, f"I{i}")  # fmt: skip


def test_groups_per_topik_dan_sekali_jalan() -> None:
    topics = [TopicSpan("T1", 0, 300_000), TopicSpan("T2", 300_000, 420_000)]
    items = [item(1, "T2", 3), item(2, "T1", 1), item(3, None, 2)]
    groups = groups_for(SEGS, items, topics, {"T1": "Satu", "T2": "Dua"}, PARAMS)
    assert [(g.title, [s.id for s in g.segments], [i.id for i in g.items]) for g in groups] == [
        ("Satu", [1, 2], ["I2", "I3"]),
        ("Dua", [3], ["I1"]),
    ]
    single = ComposeParams("Rapat", date(2026, 9, 23), "single_pass", 15 * 60_000, 20, 85.0)
    (g,) = groups_for(SEGS, items, topics, {}, single)
    assert g.title == "Rapat" and len(g.segments) == 3
    long_single = ComposeParams("Rapat", date(2026, 9, 23), "single_pass", 60_000, 20, 85.0)
    assert len(groups_for(SEGS, items, topics, {}, long_single)) == 2


def test_rewrite_items_tolak_fakta_baru() -> None:
    items = [
        item(1, "T1", 1, "Berkas berjumlah 174."),
        item(2, "T1", 2, "Koordinasi dengan camat."),
    ]

    def respond(system: str, prompt: str, schema: Any) -> Any:
        return {"items": [
            {"id": "I1", "text": "Berkas yang masuk berjumlah 174 buah."},
            {"id": "I2", "text": "Koordinasi dengan camat pada 5 Oktober."},
            {"id": "I9", "text": "tidak dikenal"},
        ]}  # fmt: skip

    stats, warnings = ComposeStats(), []
    out = asyncio.run(rewrite_items(FakeLlm(respond), items, BY_ID, stats, warnings))
    assert [i.text for i in out] == [
        "Berkas yang masuk berjumlah 174 buah.",
        "Koordinasi dengan camat.",
    ]
    assert (stats.items_rewritten, stats.items_rejected) == (1, 1)


def test_compose_group_tulis_ulang_berhasil() -> None:
    llm = ScriptedLlm({
        "NarrativeOutput": [{"paragraphs": [
            {"text": "SPK_1 melaporkan 175 berkas.", "evidence": [
                {"segment_id": 1, "quote": "berkas sudah seratus tujuh puluh empat"}]},
            {"text": "  ", "evidence": []},
        ]}],
        "RewriteOutput": [{"text": "SPK_1 melaporkan 174 berkas."}],
    })  # fmt: skip
    stats, warnings = ComposeStats(), []
    group = Group("Topik", SEGS[:2], [])
    paras = asyncio.run(compose_group(llm, group, PARAMS, None, None, stats, warnings))
    assert [p.text for p in paras] == ["SPK_1 melaporkan 174 berkas."]
    assert stats.rewritten == 1


def test_compose_group_kosong_diganti_placeholder() -> None:
    llm = ScriptedLlm({"NarrativeOutput": [{"paragraphs": []}]})
    stats, warnings = ComposeStats(), []
    paras = asyncio.run(compose_group(llm, Group("T", SEGS[:1], []), PARAMS, None, None, stats,
                                      warnings))  # fmt: skip
    assert paras[0].text == PLACEHOLDER
    assert paras[0].evidence[0].segment_id == 1
    assert "kosong" in warnings[0]


def test_prompt_pembukaan_mengikuti_rekaman() -> None:
    calls: list[str] = []

    def respond(system: str, prompt: str, schema: Any) -> Any:
        calls.append(system)
        return {"paragraphs": []}

    llm = FakeLlm(respond)
    stats: ComposeStats = ComposeStats()
    asyncio.run(compose_group(llm, Group("T", SEGS[:2], []), PARAMS, 1, None, stats, []))
    asyncio.run(compose_group(llm, Group("T", SEGS[2:], []), PARAMS, 1, None, stats, []))
    assert "terekam di segmen 1" in calls[0]
    assert "JANGAN menulis 'Rapat dibuka" in calls[1]
    assert "JANGAN menulis 'Rapat ditutup" in calls[0]


def _ctx_after_segment(tmp_path: Path, llm: Any) -> Any:
    from tests.unit.test_transcribe_stage import make_ctx

    ctx = make_ctx(tmp_path, Engines(llm=llm), wav=False)
    ctx.outputs["clean"] = {"segments": [dict(s.__dict__) for s in SEGS]}
    ctx.outputs["segment"] = {
        "topics": [{"id": "T1", "title": "T", "start_ms": 0, "end_ms": 420_000,
                    "source": "detected"}]
    }  # fmt: skip
    return ctx


@pytest.mark.parametrize("stage", ["extract", "compose"])
def test_llm_mati_jadi_llm_unavailable(tmp_path: Path, stage: str) -> None:
    llm = FakeLlm(lambda s, p, schema: LlmUnavailable("Ollama tidak dapat dihubungi"))
    ctx = _ctx_after_segment(tmp_path, llm)
    ctx.outputs["extract"] = {"items": []}
    with pytest.raises(StageError) as exc:
        asyncio.run(stages.STAGE_FUNCS[stage](ctx))
    assert exc.value.code == "LLM_UNAVAILABLE"
    assert llm.unloads == 0  # dilepas orchestrator, bukan tahap


def test_tahap_extract_nyata_mencatat_prompt(tmp_path: Path) -> None:
    llm = ScriptedLlm({"ExtractionOutput": [{"items": []}, {"items": []}]})
    ctx = _ctx_after_segment(tmp_path, llm)
    out = asyncio.run(stages.extract(ctx))
    assert out["items"] == []
    assert out["prompt"] == "extract_v2"
    assert out["stats"] == {"windows": 2, "failed_windows": 0}
