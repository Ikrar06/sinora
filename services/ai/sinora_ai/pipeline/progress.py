"""Progres job berbobot waktu (kontrak: `progress` 0..1, naik monoton).

Sebelumnya `progress` = indeks tahap / 8, padahal `compose` dan `extract` memakan lebih dari
separuh waktu proses: bilah progres melompat cepat lalu tertahan lama di 75%. Sekarang setiap
tahap diberi bobot sebanding laju prosesnya (detik proses per menit audio), dan tahap panjang
melaporkan kemajuan di dalam tahap. Web bisa memperkirakan sisa waktu dari
`lama_berjalan x (1 - progress) / progress`.

Laju awal diukur di PC GPU (RTX 3060, 4 Des 2026: rapat 15 dan 105 menit) lalu diperbarui dari
`timings_ms` setiap job nyata yang berhasil (rata-rata bergerak, berkas `progress_rates.json` di
`SINORA_AI_DATA_DIR`). Berkas rusak atau tidak ada tidak pernah menggagalkan job.
"""

from __future__ import annotations

import json
import logging
import math
import os
import tempfile
from collections.abc import Mapping, Sequence
from pathlib import Path

log = logging.getLogger(__name__)

RATES_FILE = "progress_rates.json"
ALPHA = 0.3
"""Bobot pengukuran baru pada rata-rata bergerak."""
MIN_AUDIO_MS = 60_000
"""Job lebih pendek dari ini tidak dipakai memperbarui laju (biaya tetap terlalu dominan)."""

DEFAULT_RATES: dict[str, float] = {
    "normalize": 0.9,
    "diarize": 2.0,
    "transcribe": 2.5,
    "clean": 0.1,
    "segment": 2.0,
    "extract": 4.5,
    "compose": 7.5,
    "validate": 0.1,
}
"""Detik proses per menit audio, per tahap."""

_MIN_RATE = 0.01
_MAX_RATE = 600.0


class ProgressPlan:
    """Pemetaan (tahap, kemajuan dalam tahap) -> `progress` job 0..1."""

    def __init__(self, stages: Sequence[str], rates: Mapping[str, float] | None = None) -> None:
        merged = {**DEFAULT_RATES, **(rates or {})}
        weights = [max(_MIN_RATE, merged.get(s, _MIN_RATE)) for s in stages]
        total = sum(weights)
        self._start: dict[str, float] = {}
        self._weight: dict[str, float] = {}
        acc = 0.0
        for stage, w in zip(stages, weights, strict=True):
            self._start[stage] = acc / total
            self._weight[stage] = w / total
            acc += w

    def at(self, stage: str, fraction: float = 0.0) -> float:
        """`progress` saat `stage` sudah berjalan `fraction` (0..1); di bawah 1 sampai selesai."""
        if stage not in self._start:
            return 0.0
        f = min(1.0, max(0.0, fraction)) if math.isfinite(fraction) else 0.0
        return min(0.999, round(self._start[stage] + self._weight[stage] * f, 3))

    def weight(self, stage: str) -> float:
        return self._weight.get(stage, 0.0)


def load_rates(data_dir: Path) -> dict[str, float]:
    """Laju tersimpan; kosong bila belum ada atau rusak."""
    path = data_dir / RATES_FILE
    try:
        raw = json.loads(path.read_text(encoding="utf-8"))
    except FileNotFoundError:
        return {}
    except (OSError, ValueError):
        log.warning("%s rusak, memakai laju bawaan", path)
        return {}
    if not isinstance(raw, dict):
        return {}
    return {
        k: float(v)
        for k, v in raw.items()
        if k in DEFAULT_RATES
        and isinstance(v, int | float)
        and math.isfinite(v)
        and _MIN_RATE <= v <= _MAX_RATE
    }


def updated_rates(
    current: Mapping[str, float], timings_ms: Mapping[str, int], duration_ms: int
) -> dict[str, float]:
    """Rata-rata bergerak laju per tahap dari satu job yang berhasil."""
    rates = {**DEFAULT_RATES, **current}
    if duration_ms < MIN_AUDIO_MS:
        return rates
    minutes = duration_ms / 60_000
    for stage, ms in timings_ms.items():
        if stage not in DEFAULT_RATES or ms <= 0:
            continue
        measured = min(_MAX_RATE, max(_MIN_RATE, ms / 1000 / minutes))
        rates[stage] = round((1 - ALPHA) * rates[stage] + ALPHA * measured, 3)
    return rates


def save_rates(data_dir: Path, rates: Mapping[str, float]) -> None:
    """Tulis atomik; galat hanya dicatat."""
    path = data_dir / RATES_FILE
    try:
        fd, tmp = tempfile.mkstemp(dir=data_dir, prefix=".progress_rates.")
        with os.fdopen(fd, "w", encoding="utf-8") as fh:
            json.dump(dict(rates), fh, indent=2, sort_keys=True)
        os.replace(tmp, path)
    except OSError:
        log.exception("gagal menyimpan %s", path)
