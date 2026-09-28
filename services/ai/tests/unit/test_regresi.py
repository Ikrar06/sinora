"""Tes regresi pipeline (R9) dengan respons LLM terekam: keluaran lolos skema kontrak dan aturan
B6.4 (kutipan persis, tanpa fakta baru, penandaan, pembukaan/penutupan tidak dikarang)."""

from __future__ import annotations

from pathlib import Path
from typing import Any

import pytest

from sinora_ai.textproc.text import normalize
from tests.conftest import validate_contract
from tests.fakes import ScriptedLlm
from tests.regresi import cases, load, run_case


@pytest.mark.parametrize("path", cases(), ids=lambda p: p.stem)
def test_regresi(path: Path, tmp_path: Path) -> None:
    case = load(path)
    llm = ScriptedLlm(case["llm"])
    ctx = run_case(case, llm, tmp_path)
    result: dict[str, Any] = ctx.outputs["validate"]["result"]
    exp = case["harapan"]

    validate_contract(result, "ai_result.schema.json")
    assert llm.unloads == 0  # tahap tidak melepas LLM; orchestrator yang melepasnya (R5.9)

    items = result["items"]
    assert [i["section"] for i in items] == exp["sections"]
    assert [i["flagged"] for i in items] == exp["items_flagged"]
    if "item_flag_reasons" in exp:
        assert [i["flag_reason"] for i in items] == exp["item_flag_reasons"]
    for item_id, fields in exp.get("item_fields", {}).items():
        item = next(i for i in items if i["id"] == item_id)
        for key, value in fields.items():
            assert item[key] == value, (item_id, key)

    for item_id, needle in exp.get("item_text_contains", {}).items():
        assert needle in next(i for i in items if i["id"] == item_id)["text"], item_id
    if "near_duplicates" in exp:
        assert ctx.outputs["extract"]["stats"]["near_duplicates"] == exp["near_duplicates"]

    narrative = result["narrative"]
    assert len(narrative) == exp["paragraphs"]
    assert [p["no"] for p in narrative] == list(range(1, len(narrative) + 1))
    assert [p["flag_reason"] for p in narrative] == exp["paragraph_flags"]
    for no, needle in exp.get("paragraph_text_contains", {}).items():
        assert needle in narrative[int(no) - 1]["text"], (no, narrative[int(no) - 1]["text"])
    assert all("review" not in p for p in narrative)  # catatan internal tidak masuk AiResult
    if "first_paragraph_starts" in exp:
        assert narrative[0]["text"].startswith(exp["first_paragraph_starts"])
    if "last_paragraph_starts" in exp:
        assert narrative[-1]["text"].startswith(exp["last_paragraph_starts"])
    if "topic_titles" in exp:
        assert [t["title"] for t in result["topics"]] == exp["topic_titles"]

    # Kutipan bukti paragraf yang tidak ditandai adalah potongan persis teks segmennya.
    segments = {s["id"]: s for s in result["segments"]}
    for p in narrative:
        if p["flagged"]:
            continue
        for ev in p["evidence"]:
            seg = segments[ev["segment_id"]]
            assert ev["quote"] in seg["text_clean"] or ev["quote"] in seg["text_raw"], ev
            assert normalize(ev["quote"])

    for needle in exp["warnings_contains"]:
        assert any(needle in w for w in result["warnings"]), (needle, result["warnings"])
    assert not any(
        "masih stub" in w for w in result["warnings"] if "extract" in w or "compose" in w
    )
