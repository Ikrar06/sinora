"""Regresi prompt dengan Ollama asli (R9, `.claude/rules/ai.md`): jalankan setiap mengubah prompt
atau model LLM dan lampirkan hasilnya di deskripsi PR.

    SINORA_AI_OLLAMA_URL=http://127.0.0.1:11434 uv run pytest -m llm -s

Keluaran LLM tidak deterministik antarversi model, jadi tes ini memeriksa **aturan** (skema,
kutipan persis, pembukaan tidak dikarang, penandaan), bukan kalimat persis.
"""

from __future__ import annotations

from pathlib import Path

import pytest

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.llm.ollama_client import OllamaClient
from sinora_ai.pipeline.config import load_pipeline_config
from sinora_ai.textproc.narrative import find_closing, find_opening
from sinora_ai.textproc.speakers import TranscriptSegment
from tests.conftest import TEST_OLLAMA_URL, validate_contract
from tests.regresi import cases, load, run_case

pytestmark = pytest.mark.llm


@pytest.mark.parametrize("path", cases(), ids=lambda p: p.stem)
def test_regresi_prompt_ollama(path: Path, tmp_path: Path) -> None:
    config = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
    cfg = config.llm
    llm = OllamaClient(cfg.model, TEST_OLLAMA_URL, temperature=cfg.temperature, num_ctx=cfg.num_ctx)
    judge = config.compose.consistency_model
    checker = (
        OllamaClient(judge, TEST_OLLAMA_URL, temperature=cfg.temperature, num_ctx=cfg.num_ctx)
        if judge and judge != cfg.model
        else None
    )
    case = load(path)
    ctx = run_case(case, llm, tmp_path, checker)
    result = ctx.outputs["validate"]["result"]
    validate_contract(result, "ai_result.schema.json")

    segments = {s["id"]: s for s in result["segments"]}
    segs = [TranscriptSegment.from_dict(s) for s in result["segments"]]
    opening, closing = find_opening(segs), find_closing(segs)
    for p in result["narrative"]:
        if opening is None:
            assert not p["text"].lower().startswith("rapat dibuka"), p["text"]
        if closing is None:
            assert not p["text"].lower().startswith("rapat ditutup"), p["text"]
        if not p["flagged"]:
            for ev in p["evidence"]:
                seg = segments[ev["segment_id"]]
                assert ev["quote"] in seg["text_clean"] or ev["quote"] in seg["text_raw"]
    # Aturan extract_v2: arahan tanpa "sepakat" menjadi tindak_lanjut, peragaan bukan tugas.
    exp = case.get("harapan_llm", {})
    sections = [i["section"] for i in result["items"]]
    for section in exp.get("sections_include", []):
        assert section in sections, sections
    demo = set(exp.get("tindak_lanjut_bukan_dari_segmen", []))
    for item in result["items"]:
        if item["section"] == "tindak_lanjut":
            assert not {e["segment_id"] for e in item["evidence"]} <= demo, item
    for p in result["narrative"]:
        if p["flagged"]:
            print(f"  ditandai P{p['no']} ({p['flag_reason']}): {p['text']}")
    flagged = sum(p["flagged"] for p in result["narrative"])
    print(
        f"\n{path.stem}: {len(result['items'])} butir, {len(result['narrative'])} paragraf, "
        f"{flagged} ditandai, peringatan: {result['warnings']}"
    )
