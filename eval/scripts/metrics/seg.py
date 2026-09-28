"""Pk dan WindowDiff segmentasi topik (C9.4), dengan vs tanpa agenda.

Unit urutan = segmen transkrip AiResult (urut waktu). Tanda batas '1' diberikan pada segmen
pertama tiap topik; topik acuan dari eval/annotations/<id>/topics_ref.json.
"""

from __future__ import annotations

from typing import Any

from nltk.metrics.segmentation import pk, windowdiff


def boundaries(seg_starts: list[int], topics: list[dict[str, Any]]) -> str:
    """String '0'/'1' sepanjang jumlah segmen; '1' = segmen membuka topik baru (kecuali yang pertama)."""
    starts = sorted(int(t["start_ms"]) for t in topics)[1:]
    marks = ["0"] * len(seg_starts)
    for boundary in starts:
        idx = next((i for i, s in enumerate(seg_starts) if s >= boundary), None)
        if idx is not None and idx > 0:
            marks[idx] = "1"
    return "".join(marks)


def evaluate(result: dict[str, Any], topics_ref: list[dict[str, Any]]) -> dict[str, float]:
    seg_starts = [int(s["start_ms"]) for s in sorted(result.get("segments", []), key=lambda s: s["start_ms"])]
    if len(seg_starts) < 2:
        raise ValueError("Butuh paling sedikit dua segmen untuk Pk/WindowDiff.")
    ref = boundaries(seg_starts, topics_ref)
    hyp = boundaries(seg_starts, result.get("topics", []))
    # k = separuh rata-rata panjang topik acuan (dalam segmen), minimal 2.
    k = max(2, round(len(ref) / (ref.count("1") + 1) / 2))
    k = min(k, len(ref) - 1)
    return {
        "pk": float(pk(ref, hyp, k=k, boundary="1")),
        "windowdiff": float(windowdiff(ref, hyp, k, boundary="1")),
        "k": float(k),
        "topik_acuan": float(ref.count("1") + 1),
        "topik_hasil": float(hyp.count("1") + 1),
    }
