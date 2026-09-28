"""WER dan CER transkripsi terhadap potongan transkrip manual (KNF-19, target WER <= 20%).

Acuan: eval/annotations/<id>/transcript_excerpt.json = {"start_ms", "end_ms", "text"}.
Hipotesis: segmen AiResult yang titik tengahnya berada di rentang potongan acuan.
"""

from __future__ import annotations

from typing import Any

import jiwer

from .text import normalize


def hypothesis_text(result: dict[str, Any], start_ms: int, end_ms: int, field: str = "text_raw") -> str:
    parts = []
    for seg in sorted(result.get("segments", []), key=lambda s: s["start_ms"]):
        mid = (seg["start_ms"] + seg["end_ms"]) / 2
        if start_ms <= mid <= end_ms:
            parts.append(seg.get(field) or seg.get("text_raw", ""))
    return " ".join(parts)


def wer_cer(reference: str, hypothesis: str) -> dict[str, float]:
    ref, hyp = normalize(reference), normalize(hypothesis)
    if not ref:
        raise ValueError("Transkrip acuan kosong setelah normalisasi.")
    words = jiwer.process_words(ref, hyp)
    return {
        "wer": words.wer,
        "cer": jiwer.cer(ref, hyp),
        "substitutions": float(words.substitutions),
        "deletions": float(words.deletions),
        "insertions": float(words.insertions),
        "ref_words": float(len(ref.split())),
    }


def evaluate(result: dict[str, Any], excerpt: dict[str, Any], field: str = "text_raw") -> dict[str, float]:
    hyp = hypothesis_text(result, int(excerpt["start_ms"]), int(excerpt["end_ms"]), field)
    return wer_cer(excerpt["text"], hyp)
