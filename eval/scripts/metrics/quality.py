"""Mutu keluaran AiResult yang dapat diukur otomatis (C9.4).

- Bukti (KNF-21): butir dan paragraf narasi dengan bukti valid, bertanda, atau pelanggaran
  (tidak bertanda tetapi tanpa bukti valid).
- Narasi (KNF-22, bagian otomatis): urutan kronologis, cakupan segmen, paragraf bertanda,
  kandidat fakta baru (angka atau nama diri yang tidak ada di segmen bukti; ditinjau manual).
- Kinerja (KNF-13): total timings_ms dan proyeksi per 60 menit audio.
"""

from __future__ import annotations

import re
from itertools import pairwise
from typing import Any

from .text import normalize

_NUMBER = re.compile(r"\d+(?:[.,]\d+)?")
_PROPER = re.compile(r"(?<!^)(?<![.!?]\s)\b([A-Z][a-z]{2,}(?:\s[A-Z][a-z]{2,})*)")
_SPK = re.compile(r"SPK_\d+")


def _segments(result: dict[str, Any]) -> dict[int, dict[str, Any]]:
    return {int(s["id"]): s for s in result.get("segments", [])}


def evidence_valid(entry: dict[str, Any], segments: dict[int, dict[str, Any]]) -> bool:
    for ev in entry.get("evidence") or []:
        seg = segments.get(int(ev.get("segment_id", -1)))
        quote = normalize(str(ev.get("quote", "")))
        if seg and quote and (quote in normalize(seg.get("text_raw", "")) or quote in normalize(seg.get("text_clean", ""))):
            return True
    return False


def evidence_stats(result: dict[str, Any]) -> dict[str, float]:
    segments = _segments(result)
    entries = list(result.get("items", [])) + list(result.get("narrative", []))
    valid = sum(1 for e in entries if evidence_valid(e, segments))
    flagged = sum(1 for e in entries if e.get("flagged"))
    violations = sum(1 for e in entries if not e.get("flagged") and not evidence_valid(e, segments))
    n = len(entries) or 1
    return {
        "entri": float(len(entries)),
        "bukti_valid": valid / n,
        "bertanda": flagged / n,
        "pelanggaran_bukti": float(violations),
    }


def new_fact_candidates(paragraph: dict[str, Any], segments: dict[int, dict[str, Any]]) -> list[str]:
    source = " ".join(
        f"{segments[int(ev['segment_id'])].get('text_raw', '')} {segments[int(ev['segment_id'])].get('text_clean', '')}"
        for ev in paragraph.get("evidence") or []
        if int(ev.get("segment_id", -1)) in segments
    )
    src_norm = f" {normalize(source)} "
    text = _SPK.sub("", paragraph.get("text", ""))
    found = [n for n in _NUMBER.findall(text) if f" {normalize(n)} " not in src_norm]
    found += [p for p in _PROPER.findall(text) if f" {normalize(p)} " not in src_norm]
    return sorted(set(found))


def narrative_stats(result: dict[str, Any]) -> dict[str, float]:
    segments = _segments(result)
    paras = sorted(result.get("narrative", []), key=lambda p: p.get("no", 0))
    firsts = []
    cited: set[int] = set()
    fact_candidates = 0
    for p in paras:
        ids = [int(e["segment_id"]) for e in p.get("evidence") or [] if int(e.get("segment_id", -1)) in segments]
        cited.update(ids)
        if ids:
            firsts.append(min(segments[i]["start_ms"] for i in ids))
        fact_candidates += len(new_fact_candidates(p, segments))
    ordered = sum(1 for a, b in pairwise(firsts) if a <= b)
    return {
        "paragraf": float(len(paras)),
        "kronologis": ordered / (len(firsts) - 1) if len(firsts) > 1 else 1.0,
        "cakupan_segmen": len(cited) / len(segments) if segments else 0.0,
        "paragraf_bertanda": sum(1 for p in paras if p.get("flagged")) / len(paras) if paras else 0.0,
        "kandidat_fakta_baru": float(fact_candidates),
    }


def performance(result: dict[str, Any]) -> dict[str, float]:
    total_ms = float(sum(int(v) for v in (result.get("timings_ms") or {}).values()))
    duration_ms = float((result.get("audio") or {}).get("duration_ms") or 0)
    return {
        "total_proses_menit": total_ms / 60000,
        "durasi_audio_menit": duration_ms / 60000,
        "proses_per_60_menit": (total_ms / duration_ms * 60) if duration_ms else float("nan"),
    }
