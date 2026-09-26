from __future__ import annotations

import pytest

from sinora_ai.textproc.fuzzy import DEFAULT_SCORER, DifflibScorer, Scorer, resolve_scorer
from sinora_ai.textproc.text import normalize, tokenize

S = DifflibScorer()


def test_ratio_identik_dan_berbeda_total() -> None:
    assert S.ratio("brida", "brida") == 100.0
    assert S.ratio("abc", "xyz") == 0.0
    assert S.ratio("", "") == 100.0
    assert S.ratio("", "abc") == 0.0


def test_ratio_salah_ketik_kecil_tinggi() -> None:
    assert S.ratio("makasar", "makassar") > 90


def test_partial_ratio_substring_seratus() -> None:
    assert S.partial_ratio("anggaran disetujui", "iye anggaran disetujui ji") == 100.0
    # simetris: urutan argumen tidak berpengaruh
    assert S.partial_ratio("iye anggaran disetujui ji", "anggaran disetujui") == 100.0


def test_partial_ratio_salah_ketik_kecil() -> None:
    score = S.partial_ratio("anggaran disetujuiii", "iye anggaran disetujui ji pak")
    assert 85 <= score < 100


def test_partial_ratio_kutipan_di_tepi_teks() -> None:
    # jendela terpotong di awal dan akhir teks ikut dinilai
    assert S.partial_ratio("xxbrida", "brida kota") > 70
    assert S.partial_ratio("kotaxx", "brida kota") > 70


def test_partial_ratio_kosong() -> None:
    assert S.partial_ratio("", "") == 100.0
    assert S.partial_ratio("", "abc") == 0.0


def test_partial_ratio_tidak_mirip_di_bawah_ambang() -> None:
    assert S.partial_ratio("rapat ditunda", "anggaran kegiatan dinas") < 85


def test_resolve_scorer() -> None:
    class Tetap:
        def ratio(self, a: str, b: str) -> float:
            return 42.0

        def partial_ratio(self, a: str, b: str) -> float:
            return 42.0

    custom: Scorer = Tetap()
    assert resolve_scorer(None) is DEFAULT_SCORER
    assert resolve_scorer(custom) is custom


@pytest.mark.parametrize(
    ("raw", "expected"),
    [
        ("  Iye,   PAK!  ", "iye pak"),
        ("di'  Brida…", "di brida"),
        ("e-Planning_2026", "e planning 2026"),
        ("", ""),
    ],
)
def test_normalize(raw: str, expected: str) -> None:
    assert normalize(raw) == expected


def test_tokenize_posisi() -> None:
    text = "iye, kerja-kerja di'a ji"
    toks = tokenize(text)
    assert [t.text for t in toks] == ["iye", "kerja-kerja", "di'a", "ji"]
    assert all(text[t.start : t.end] == t.text for t in toks)
