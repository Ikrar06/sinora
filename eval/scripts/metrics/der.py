"""DER diarisasi terhadap RTTM acuan (C9.4; collar 0,25 detik di tiap sisi batas).

pyannote.metrics mengartikan `collar` sebagai lebar total (separuh sebelum, separuh sesudah batas),
jadi collar 0,25 detik per sisi dikirim sebagai 0,5.
"""

from __future__ import annotations

from pathlib import Path
from typing import Any

from pyannote.core import Annotation, Segment
from pyannote.metrics.diarization import DiarizationErrorRate


def read_rttm(path: Path) -> Annotation:
    """Baris RTTM: SPEAKER <file> 1 <mulai_s> <durasi_s> <NA> <NA> <pembicara> <NA> <NA>."""
    ann = Annotation()
    for i, line in enumerate(path.read_text(encoding="utf-8").splitlines()):
        cols = line.split()
        if not cols or cols[0] != "SPEAKER":
            continue
        start, dur, speaker = float(cols[3]), float(cols[4]), cols[7]
        ann[Segment(start, start + dur), f"r{i}"] = speaker
    return ann


def result_annotation(result: dict[str, Any]) -> Annotation:
    ann = Annotation()
    for seg in result.get("segments", []):
        if seg.get("speaker"):
            ann[Segment(seg["start_ms"] / 1000, seg["end_ms"] / 1000), f"s{seg['id']}"] = seg["speaker"]
    return ann


def der(reference: Annotation, hypothesis: Annotation, collar_per_side_s: float = 0.25) -> dict[str, float]:
    metric = DiarizationErrorRate(collar=2 * collar_per_side_s, skip_overlap=False)
    detail = metric(reference, hypothesis, detailed=True)
    total = detail["total"] or 1.0
    return {
        "der": float(detail["diarization error rate"]),
        "false_alarm": detail["false alarm"] / total,
        "missed": detail["missed detection"] / total,
        "confusion": detail["confusion"] / total,
    }


def evaluate(result: dict[str, Any], rttm_path: Path) -> dict[str, float]:
    return der(read_rttm(rttm_path), result_annotation(result))
