"""Segmentasi topik tahap `segment` (R5.5, KF-22), bagian yang tidak butuh model.

Masukan berupa vektor embedding per jendela waktu (default 60 detik) yang dihitung pipeline
(BGE-M3 atau multilingual-e5). Modul ini hanya berhitung:

- `agenda_boundaries`: dengan agenda, setiap jendela diberi butir agenda paling mirip; batas topik
  ada di tempat butir dominan berganti (`source = "agenda"`).
- `texttiling_boundaries`: tanpa agenda, gaya TextTiling. Kemiripan antarblok jendela di setiap
  celah → skor kedalaman lembah → batas di lembah dengan kedalaman > rata-rata - ½ simpangan baku
  dan ≥ `min_depth` (lantai agar riak kecil pada topik tunggal tidak menjadi batas).
- `enforce_lengths`: topik < 3 menit digabung ke tetangga (batas terlemah dibuang), topik
  > 15 menit dipecah sama rata.
- `group_revisited`: topik yang dibahas ulang (kemiripan ringkasan ≥ 0,85) dikelompokkan.
- `topic_spans`: batas → `TopicSpan` berid `T1..Tn`.
"""

from __future__ import annotations

import math
import statistics
from collections.abc import Callable, Sequence
from dataclasses import dataclass
from itertools import pairwise

from sinora_ai.textproc.merge import TopicSpan

Vector = Sequence[float]


@dataclass(frozen=True)
class Boundary:
    time_ms: int
    strength: float
    """Kekuatan batas (skor kedalaman, atau 1.0 untuk batas agenda); dipakai saat menggabung."""


@dataclass(frozen=True)
class LengthConfig:
    min_ms: int = 3 * 60_000
    max_ms: int = 15 * 60_000

    def __post_init__(self) -> None:
        if not 0 < self.min_ms <= self.max_ms:
            raise ValueError("harus 0 < min_ms <= max_ms")


def cosine(a: Vector, b: Vector) -> float:
    if len(a) != len(b):
        raise ValueError("panjang vektor berbeda")
    na = math.sqrt(sum(x * x for x in a))
    nb = math.sqrt(sum(y * y for y in b))
    if na == 0 or nb == 0:
        return 0.0
    return sum(x * y for x, y in zip(a, b, strict=True)) / (na * nb)


def _mean_vector(vectors: Sequence[Vector]) -> list[float]:
    n = len(vectors)
    return [sum(v[i] for v in vectors) / n for i in range(len(vectors[0]))]


# ---------- dengan agenda ----------


def agenda_assignments(windows: Sequence[Vector], agenda: Sequence[Vector]) -> list[int]:
    """Indeks butir agenda paling mirip untuk setiap jendela (seri: butir lebih awal)."""
    if not agenda:
        raise ValueError("agenda kosong")
    return [max(range(len(agenda)), key=lambda k: (cosine(w, agenda[k]), -k)) for w in windows]


def agenda_path(
    windows: Sequence[Vector],
    agenda: Sequence[Vector],
    switch_penalty: float = 0.0,
    backward_penalty: float = 0.0,
) -> list[int]:
    """Butir agenda per jendela untuk seluruh rapat sekaligus (Viterbi): jumlah kemiripan
    dikurangi `switch_penalty` setiap pindah butir dan tambahan `backward_penalty` bila pindah ke
    butir yang lebih awal (rapat umumnya mengikuti urutan agenda). Kemenangan tipis yang singkat,
    misalnya salam pembuka setiap penanya yang mirip butir "Pembukaan", tidak memindahkan butir;
    pembahasan ulang yang nyata (kemiripan unggul cukup lama) tetap terdeteksi. Dengan kedua
    penalti 0 hasilnya sama dengan `agenda_assignments`."""
    if not agenda:
        raise ValueError("agenda kosong")
    if not windows:
        return []
    k_items = range(len(agenda))

    def cost(prev: int, cur: int) -> float:
        if prev == cur:
            return 0.0
        return switch_penalty + (backward_penalty if cur < prev else 0.0)

    score = [cosine(windows[0], a) for a in agenda]
    back: list[list[int]] = []
    for w in windows[1:]:
        sims = [cosine(w, a) for a in agenda]
        prev_best = [_best_previous(score, k, cost) for k in k_items]
        score = [score[prev_best[k]] - cost(prev_best[k], k) + sims[k] for k in k_items]
        back.append(prev_best)
    last = max(k_items, key=lambda k: (score[k], -k))
    path = [last]
    for pointers in reversed(back):
        path.append(pointers[path[-1]])
    return path[::-1]


def _best_previous(score: Sequence[float], cur: int, cost: Callable[[int, int], float]) -> int:
    """Butir sebelumnya terbaik untuk butir `cur`; seri: tetap di butir sama, lalu lebih awal."""
    return max(range(len(score)), key=lambda j: (score[j] - cost(j, cur), j == cur, -j))


def agenda_boundaries(
    windows: Sequence[Vector],
    agenda: Sequence[Vector],
    window_starts_ms: Sequence[int],
    min_run: int = 2,
    switch_penalty: float = 0.0,
    backward_penalty: float = 0.0,
) -> list[Boundary]:
    """Batas saat butir agenda dominan berganti (`agenda_path`). Pergantian yang bertahan kurang
    dari `min_run` jendela dianggap derau dan ditempelkan ke butir sebelumnya."""
    _check_windows(windows, window_starts_ms)
    labels = agenda_path(windows, agenda, switch_penalty, backward_penalty)
    smoothed = _smooth(labels, min_run)
    return [
        Boundary(window_starts_ms[i], 1.0)
        for i in range(1, len(smoothed))
        if smoothed[i] != smoothed[i - 1]
    ]


def _smooth(labels: list[int], min_run: int) -> list[int]:
    if min_run <= 1 or not labels:
        return list(labels)
    runs: list[list[int]] = []  # [label, panjang]
    for lab in labels:
        if runs and runs[-1][0] == lab:
            runs[-1][1] += 1
        else:
            runs.append([lab, 1])
    merged: list[list[int]] = []
    for lab, length in runs:
        if merged and (length < min_run or merged[-1][0] == lab):
            merged[-1][1] += length
        else:
            merged.append([lab, length])
    # run pertama yang terlalu pendek ikut run berikutnya
    if len(merged) > 1 and merged[0][1] < min_run:
        merged[1][1] += merged[0][1]
        merged.pop(0)
    return [lab for lab, length in merged for _ in range(length)]


# ---------- tanpa agenda: TextTiling ----------


def gap_similarities(windows: Sequence[Vector], block: int = 2) -> list[float]:
    """Kemiripan di setiap celah i (antara jendela i dan i+1): rata-rata `block` jendela kiri
    dibanding rata-rata `block` jendela kanan."""
    if block < 1:
        raise ValueError("block minimal 1")
    sims = []
    for i in range(len(windows) - 1):
        left = windows[max(0, i - block + 1) : i + 1]
        right = windows[i + 1 : i + 1 + block]
        sims.append(cosine(_mean_vector(left), _mean_vector(right)))
    return sims


def depth_scores(sims: Sequence[float]) -> list[float]:
    """Kedalaman lembah: (puncak kiri - s) + (puncak kanan - s), puncak dicari selama naik."""
    depths = []
    for i, s in enumerate(sims):
        left = s
        for j in range(i - 1, -1, -1):
            if sims[j] < left:
                break
            left = sims[j]
        right = s
        for j in range(i + 1, len(sims)):
            if sims[j] < right:
                break
            right = sims[j]
        depths.append((left - s) + (right - s))
    return depths


def texttiling_boundaries(
    windows: Sequence[Vector],
    window_starts_ms: Sequence[int],
    block: int = 2,
    min_depth: float = 0.1,
) -> list[Boundary]:
    _check_windows(windows, window_starts_ms)
    if len(windows) < 3:
        return []
    sims = gap_similarities(windows, block)
    depths = depth_scores(sims)
    cutoff = statistics.fmean(depths) - statistics.pstdev(depths) / 2
    out = []
    for i, d in enumerate(depths):
        is_valley = (i == 0 or sims[i] <= sims[i - 1]) and (
            i == len(sims) - 1 or sims[i] <= sims[i + 1]
        )
        if is_valley and d > cutoff and d >= min_depth and d > 0:
            out.append(Boundary(window_starts_ms[i + 1], d))
    return out


def _check_windows(windows: Sequence[Vector], starts: Sequence[int]) -> None:
    if len(windows) != len(starts):
        raise ValueError("jumlah jendela dan waktu mulai berbeda")


# ---------- batas panjang topik ----------


def enforce_lengths(
    boundaries: Sequence[Boundary],
    start_ms: int,
    end_ms: int,
    config: LengthConfig | None = None,
) -> list[Boundary]:
    """Gabung topik terlalu pendek, lalu pecah topik terlalu panjang."""
    cfg = config or LengthConfig()
    bs = sorted((b for b in boundaries if start_ms < b.time_ms < end_ms), key=lambda b: b.time_ms)
    # gabung: selama ada topik < min, buang batas terlemah di sisinya
    while bs:
        edges = [start_ms, *(b.time_ms for b in bs), end_ms]
        lengths = [edges[i + 1] - edges[i] for i in range(len(edges) - 1)]
        short = [i for i, length in enumerate(lengths) if length < cfg.min_ms]
        if not short:
            break
        i = min(short, key=lambda k: (lengths[k], k))
        candidates = [k for k in (i - 1, i) if 0 <= k < len(bs)]
        drop = min(candidates, key=lambda k: (bs[k].strength, k))
        bs.pop(drop)
    # pecah: topik > max dibagi sama rata
    edges = [start_ms, *(b.time_ms for b in bs), end_ms]
    out = list(bs)
    for a, b in pairwise(edges):
        length = b - a
        if length > cfg.max_ms:
            parts = math.ceil(length / cfg.max_ms)
            step = length / parts
            out += [Boundary(a + round(step * k), 0.0) for k in range(1, parts)]
    return sorted(out, key=lambda x: x.time_ms)


# ---------- topik dibahas ulang dan hasil akhir ----------


def group_revisited(summaries: Sequence[Vector], threshold: float = 0.85) -> list[int]:
    """Nomor kelompok per topik (0-based, menurut kemunculan pertama). Topik dengan kemiripan
    ringkasan ≥ `threshold` berada di kelompok yang sama (transitif)."""
    n = len(summaries)
    parent = list(range(n))

    def find(x: int) -> int:
        while parent[x] != x:
            parent[x] = parent[parent[x]]
            x = parent[x]
        return x

    for i in range(n):
        for j in range(i + 1, n):
            if cosine(summaries[i], summaries[j]) >= threshold:
                ri, rj = find(i), find(j)
                parent[max(ri, rj)] = min(ri, rj)
    groups: dict[int, int] = {}
    return [groups.setdefault(find(i), len(groups)) for i in range(n)]


def topic_spans(boundaries: Sequence[Boundary], start_ms: int, end_ms: int) -> list[TopicSpan]:
    if end_ms <= start_ms:
        return []
    times = sorted({b.time_ms for b in boundaries if start_ms < b.time_ms < end_ms})
    edges = [start_ms, *times, end_ms]
    return [TopicSpan(f"T{i + 1}", edges[i], edges[i + 1]) for i in range(len(edges) - 1)]
