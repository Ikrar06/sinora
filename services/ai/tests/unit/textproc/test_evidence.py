from __future__ import annotations

from dataclasses import dataclass

import pytest

from sinora_ai.textproc.evidence import (
    Evidence,
    EvidenceConfig,
    Segment,
    check_evidence,
    index_segments,
    validate_block,
)
from sinora_ai.textproc.facts import FactConfig

SEGMENTS = index_segments(
    [
        Segment(
            1,
            "iye pak, jadi anggaranta itu seratus tujuh puluh empat juta ji",
            "Iye pak, jadi anggarannya itu seratus tujuh puluh empat juta.",
        ),
        Segment(2, "brida mi yang koordinasi dengan kota makassar", "Brida yang berkoordinasi."),
        Segment(3, "iye", "Iye."),
        Segment(4, "", ""),
    ]
)


def test_kutipan_persis() -> None:
    c = check_evidence(Evidence(1, "seratus tujuh puluh empat juta"), SEGMENTS)
    assert (c.status, c.score, c.matched_field, c.valid) == ("exact", 100.0, "text_raw", True)


def test_normalisasi_spasi_tanda_baca_huruf() -> None:
    c = check_evidence(Evidence(1, "  Iye   PAK... jadi anggaranta!! "), SEGMENTS)
    assert c.status == "exact"


def test_cocok_ke_text_clean() -> None:
    c = check_evidence(Evidence(2, "Brida yang berkoordinasi"), SEGMENTS)
    assert (c.status, c.matched_field) == ("exact", "text_clean")


def test_kutipan_salah_ketik_kecil_fuzzy() -> None:
    c = check_evidence(Evidence(1, "seratus tujuh pulu empat jta"), SEGMENTS)
    assert c.status == "fuzzy"
    assert 85 <= c.score < 100
    assert c.matched_field in ("text_raw", "text_clean")


def test_fuzzy_bisa_dimatikan() -> None:
    cfg = EvidenceConfig(allow_fuzzy=False)
    c = check_evidence(Evidence(1, "seratus tujuh pulu empat jta"), SEGMENTS, cfg)
    assert (c.status, c.score, c.valid) == ("not_found", 0.0, False)


def test_ambang_bisa_diatur() -> None:
    ev = Evidence(1, "seratus tujuh pulu empat jta")
    assert check_evidence(ev, SEGMENTS, EvidenceConfig(threshold=99)).status == "not_found"


def test_kutipan_tidak_ada() -> None:
    c = check_evidence(Evidence(1, "rapat ditunda sampai minggu depan"), SEGMENTS)
    assert c.status == "not_found"
    assert c.score < 85
    assert c.matched_field is None


def test_segmen_tidak_ada() -> None:
    c = check_evidence(Evidence(99, "iye"), SEGMENTS)
    assert (c.status, c.valid) == ("segment_missing", False)


def test_kutipan_kosong() -> None:
    assert check_evidence(Evidence(1, "  ...  "), SEGMENTS).status == "empty_quote"


def test_segmen_kosong() -> None:
    assert check_evidence(Evidence(4, "iye"), SEGMENTS).status == "not_found"


def test_kutipan_lebih_panjang_dari_segmen_tidak_lolos() -> None:
    # partial ratio simetris akan memberi 100 karena "iye" termuat di kutipan; harus ditolak
    c = check_evidence(Evidence(3, "iye pak, anggaran 174 juta disetujui"), SEGMENTS)
    assert c.status == "not_found"


# ---------- keputusan per blok ----------


def test_blok_valid_tanpa_fakta_baru() -> None:
    res = validate_block(
        "SPK_1 menyampaikan anggaran sebesar 174 juta.",
        [Evidence(1, "anggaranta itu seratus tujuh puluh empat juta")],
        SEGMENTS,
    )
    assert (res.flagged, res.flag_reason, res.new_facts) == (False, None, ())
    assert res.checks[0].status == "exact"


def test_blok_tanpa_bukti_evidence_empty() -> None:
    res = validate_block("Rapat dibuka.", [], SEGMENTS)
    assert (res.flagged, res.flag_reason) == (True, "evidence_empty")


def test_blok_semua_kutipan_kosong_evidence_empty() -> None:
    res = validate_block("Rapat dibuka.", [Evidence(1, ""), Evidence(2, " ")], SEGMENTS)
    assert res.flag_reason == "evidence_empty"


def test_blok_kutipan_tidak_ditemukan() -> None:
    res = validate_block(
        "Rapat ditunda.",
        [Evidence(1, "rapat ditunda"), Evidence(99, "iye"), Evidence(2, "")],
        SEGMENTS,
    )
    assert (res.flagged, res.flag_reason) == (True, "evidence_not_found")
    assert [c.status for c in res.checks] == ["not_found", "segment_missing", "empty_quote"]


def test_blok_sebagian_bukti_valid_tidak_ditandai() -> None:
    res = validate_block(
        "Brida berkoordinasi dengan Kota Makassar.",
        [Evidence(99, "hilang"), Evidence(2, "brida mi yang koordinasi")],
        SEGMENTS,
    )
    assert (res.flagged, res.flag_reason) == (False, None)


def test_blok_fakta_baru_new_fact_in_text() -> None:
    res = validate_block(
        "SPK_1 menyampaikan anggaran sebesar 175 juta untuk Kabupaten Gowa.",
        [Evidence(1, "seratus tujuh puluh empat juta")],
        SEGMENTS,
    )
    assert (res.flagged, res.flag_reason) == (True, "new_fact_in_text")
    assert [f.value for f in res.new_facts] == ["175000000", "kabupaten gowa"]


def test_fakta_hanya_dari_segmen_bukti_yang_valid() -> None:
    # "Kota Makassar" ada di segmen 2, tetapi kutipan untuk segmen 2 tidak valid
    res = validate_block(
        "Anggaran 174 juta untuk Kota Makassar.",
        [Evidence(1, "seratus tujuh puluh empat juta"), Evidence(2, "tidak pernah diucapkan")],
        SEGMENTS,
    )
    assert res.flag_reason == "new_fact_in_text"
    assert [f.value for f in res.new_facts] == ["kota makassar"]


def test_fakta_dari_beberapa_segmen_bukti() -> None:
    res = validate_block(
        "Anggaran 174 juta untuk Kota Makassar.",
        [Evidence(1, "seratus tujuh puluh empat juta"), Evidence(2, "kota makassar")],
        SEGMENTS,
    )
    assert (res.flagged, res.flag_reason) == (False, None)


def test_cek_fakta_bisa_dimatikan() -> None:
    res = validate_block(
        "Anggaran 999 juta.",
        [Evidence(1, "seratus tujuh puluh empat juta")],
        SEGMENTS,
        EvidenceConfig(check_new_facts=False),
    )
    assert (res.flagged, res.flag_reason) == (False, None)


def test_konfigurasi_fakta_diteruskan() -> None:
    cfg = EvidenceConfig(facts=FactConfig(kinds=frozenset({"number"})))
    res = validate_block(
        "Anggaran 174 juta untuk Kabupaten Gowa.",
        [Evidence(1, "seratus tujuh puluh empat juta")],
        SEGMENTS,
        cfg,
    )
    assert res.flagged is False


def test_menerima_objek_lain_yang_sesuai_protokol() -> None:
    @dataclass
    class SegmenLain:
        id: int
        text_raw: str
        text_clean: str
        start_ms: int = 0

    @dataclass
    class BuktiLain:
        segment_id: int
        quote: str

    segs = index_segments([SegmenLain(7, "iye sudah mi", "Iye, sudah.")])
    res = validate_block("Sudah.", [BuktiLain(7, "sudah mi")], segs)
    assert res.flagged is False


@pytest.mark.parametrize("threshold", [-0.1, 100.1])
def test_validasi_konfigurasi(threshold: float) -> None:
    with pytest.raises(ValueError):
        EvidenceConfig(threshold=threshold)
