from __future__ import annotations

import math

import pytest

from sinora_ai.textproc.merge import TopicSpan
from sinora_ai.textproc.topics import (
    Boundary,
    LengthConfig,
    agenda_assignments,
    agenda_boundaries,
    agenda_path,
    cosine,
    depth_scores,
    enforce_lengths,
    gap_similarities,
    group_revisited,
    texttiling_boundaries,
    topic_spans,
)

MIN = 60_000
A, B, C = [1.0, 0.0, 0.0], [0.0, 1.0, 0.0], [0.0, 0.0, 1.0]


def noisy(v: list[float], k: int) -> list[float]:
    """Vektor dengan sedikit variasi deterministik agar tidak identik."""
    return [x + 0.05 * math.sin(k + i) for i, x in enumerate(v)]


def starts(n: int) -> list[int]:
    return [i * MIN for i in range(n)]


def test_cosine() -> None:
    assert cosine(A, A) == pytest.approx(1.0)
    assert cosine(A, B) == 0.0
    assert cosine([0.0, 0.0], [1.0, 1.0]) == 0.0
    with pytest.raises(ValueError):
        cosine([1.0], [1.0, 2.0])


# ---------- agenda ----------


def test_agenda_batas_saat_butir_dominan_berganti() -> None:
    windows = [noisy(A, k) for k in range(5)] + [noisy(B, k) for k in range(5, 12)]
    bs = agenda_boundaries(windows, [A, B], starts(12))
    assert bs == [Boundary(5 * MIN, 1.0)]


def test_agenda_derau_satu_jendela_diabaikan() -> None:
    windows = [A, A, A, B, A, A, B, B, B]
    assert agenda_assignments(windows, [A, B]) == [0, 0, 0, 1, 0, 0, 1, 1, 1]
    bs = agenda_boundaries(windows, [A, B], starts(9))
    assert [b.time_ms for b in bs] == [6 * MIN]
    # tanpa perataan setiap pergantian menjadi batas
    raw = agenda_boundaries(windows, [A, B], starts(9), min_run=1)
    assert [b.time_ms for b in raw] == [3 * MIN, 4 * MIN, 6 * MIN]


def test_agenda_run_pertama_pendek_ikut_berikutnya() -> None:
    bs = agenda_boundaries([B, A, A, A, C, C, C], [A, B, C], starts(7))
    assert [b.time_ms for b in bs] == [4 * MIN]


def test_agenda_kembali_ke_butir_lama() -> None:
    windows = [A] * 3 + [B] * 3 + [A] * 3
    bs = agenda_boundaries(windows, [A, B], starts(9))
    assert [b.time_ms for b in bs] == [3 * MIN, 6 * MIN]


def test_agenda_validasi() -> None:
    with pytest.raises(ValueError):
        agenda_assignments([A], [])
    with pytest.raises(ValueError):
        agenda_boundaries([A, A], [A], [0])
    assert agenda_boundaries([], [A], []) == []


# ---------- TextTiling ----------


def test_gap_dan_kedalaman() -> None:
    sims = gap_similarities([A, A, B, B], block=1)
    assert sims == pytest.approx([1.0, 0.0, 1.0])
    assert depth_scores([1.0, 0.0, 1.0]) == pytest.approx([0.0, 2.0, 0.0])
    assert depth_scores([0.9, 0.5, 0.7, 0.2, 0.8]) == pytest.approx([0.0, 0.6, 0.0, 1.1, 0.0])
    with pytest.raises(ValueError):
        gap_similarities([A, B], block=0)


def test_texttiling_tiga_topik() -> None:
    windows = (
        [noisy(A, k) for k in range(6)]
        + [noisy(B, k) for k in range(6, 12)]
        + [noisy(C, k) for k in range(12, 18)]
    )
    bs = texttiling_boundaries(windows, starts(18))
    assert [b.time_ms for b in bs] == [6 * MIN, 12 * MIN]
    assert all(b.strength > 0 for b in bs)


def test_texttiling_satu_topik_tanpa_batas() -> None:
    windows = [noisy(A, k) for k in range(10)]
    assert texttiling_boundaries(windows, starts(10)) == []
    # tanpa lantai kedalaman, riak kecil ikut menjadi batas
    assert texttiling_boundaries(windows, starts(10), min_depth=0.0) != []


def test_texttiling_terlalu_sedikit_jendela() -> None:
    assert texttiling_boundaries([A, B], starts(2)) == []
    with pytest.raises(ValueError):
        texttiling_boundaries([A, B, C], starts(2))


# ---------- batas panjang ----------


def test_topik_pendek_digabung_dengan_membuang_batas_terlemah() -> None:
    bs = [Boundary(5 * MIN, 0.9), Boundary(6 * MIN, 0.2), Boundary(12 * MIN, 0.8)]
    out = enforce_lengths(bs, 0, 20 * MIN)
    assert [b.time_ms for b in out] == [5 * MIN, 12 * MIN]


def test_topik_panjang_dipecah_sama_rata() -> None:
    out = enforce_lengths([], 0, 40 * MIN)
    assert [b.time_ms for b in out] == [round(40 * MIN / 3), round(80 * MIN / 3)]
    assert all(b.strength == 0.0 for b in out)


def test_rapat_pendek_satu_topik() -> None:
    assert enforce_lengths([Boundary(MIN, 1.0)], 0, 2 * MIN) == []


def test_batas_di_luar_rentang_diabaikan_dan_konfigurasi() -> None:
    bs = [Boundary(0, 1.0), Boundary(4 * MIN, 1.0), Boundary(99 * MIN, 1.0)]
    assert [b.time_ms for b in enforce_lengths(bs, 0, 8 * MIN)] == [4 * MIN]
    cfg = LengthConfig(min_ms=MIN, max_ms=2 * MIN)
    assert [b.time_ms for b in enforce_lengths([], 0, 4 * MIN, cfg)] == [2 * MIN]
    with pytest.raises(ValueError):
        LengthConfig(min_ms=10, max_ms=5)


# ---------- dibahas ulang dan span ----------


def test_group_revisited() -> None:
    summaries = [A, B, noisy(A, 3), C, noisy(B, 7)]
    assert group_revisited(summaries) == [0, 1, 0, 2, 1]
    assert group_revisited([]) == []
    assert group_revisited([A, [0.7, 0.7, 0.0]], threshold=0.5) == [0, 0]


def test_group_revisited_transitif() -> None:
    ab = [1.0, 1.0, 0.0]
    assert group_revisited([A, ab, B], threshold=0.7) == [0, 0, 0]


def test_topic_spans() -> None:
    spans = topic_spans(
        [Boundary(10 * MIN, 1.0), Boundary(5 * MIN, 1.0), Boundary(5 * MIN, 0.1)], 0, 20 * MIN
    )
    assert spans == [
        TopicSpan("T1", 0, 5 * MIN),
        TopicSpan("T2", 5 * MIN, 10 * MIN),
        TopicSpan("T3", 10 * MIN, 20 * MIN),
    ]
    assert topic_spans([], 0, 0) == []


def unit(x: float, y: float) -> list[float]:
    n = math.hypot(x, y)
    return [x / n, y / n, 0.0]


# Butir 1 "Pembukaan" (A) dan butir 2 "Pembahasan" (B). Salam penanya di tengah pembahasan sedikit
# lebih mirip A (unggul tipis); pembahasan ulang butir 1 yang nyata unggul jauh.
TIPIS = unit(0.55, 0.50)


def test_agenda_path_tanpa_penalti_sama_dengan_per_jendela() -> None:
    windows = [A, A, B, TIPIS, B, TIPIS, TIPIS, B]
    assert agenda_path(windows, [A, B]) == agenda_assignments(windows, [A, B])


def test_agenda_path_mengabaikan_unggul_tipis_yang_singkat() -> None:
    windows = [A, A, B, B, TIPIS, B, TIPIS, TIPIS, TIPIS, B, B]
    assert agenda_assignments(windows, [A, B])[4] == 0  # per jendela: pindah ke "Pembukaan"
    assert agenda_path(windows, [A, B], 0.15, 0.10) == [0, 0, 1, 1, 1, 1, 1, 1, 1, 1, 1]
    bs = agenda_boundaries(windows, [A, B], starts(11), 2, 0.15, 0.10)
    assert [b.time_ms for b in bs] == [2 * 60_000]


def test_agenda_path_tetap_mengenali_pembahasan_ulang_yang_nyata() -> None:
    windows = [A, A, B, B, B, A, A, A, B, B]
    assert agenda_path(windows, [A, B], 0.15, 0.10) == [0, 0, 1, 1, 1, 0, 0, 0, 1, 1]


def test_agenda_path_penalti_mundur_hanya_untuk_butir_lebih_awal() -> None:
    # Unggul 0,2 selama satu jendela: cukup untuk maju ke C (biaya 0,15), tidak untuk mundur ke A
    # (biaya 0,25).
    lemah_c = [0.0, 0.6, 0.8]
    lemah_a = [0.8, 0.6, 0.0]
    assert agenda_path([B, lemah_c], [A, B, C], 0.15, 0.10) == [1, 2]
    assert agenda_path([B, lemah_a], [A, B, C], 0.15, 0.10) == [1, 1]


def test_agenda_path_kosong() -> None:
    assert agenda_path([], [A]) == []
    with pytest.raises(ValueError):
        agenda_path([A], [])
