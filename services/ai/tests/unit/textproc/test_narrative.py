from __future__ import annotations

from sinora_ai.textproc.evidence import Evidence
from sinora_ai.textproc.narrative import (
    Paragraph,
    assemble_narrative,
    check_narrative,
    find_closing,
    find_opening,
)
from sinora_ai.textproc.speakers import TranscriptSegment

MIN = 60_000
STARTS = {1: 0, 2: MIN, 3: 2 * MIN, 4: 10 * MIN, 5: 20 * MIN}
ITEMS = {"I1", "I2", "I3"}


def p(text: str, *seg: int, items: tuple[str, ...] = (), no: int = 0) -> Paragraph:
    return Paragraph(text, tuple(Evidence(s, "k") for s in seg), items, no)


def test_rakit_per_topik_urut_kronologis_dan_nomor_ulang() -> None:
    topik2 = [p("Pembahasan anggaran.", 4, items=("I2",))]
    topik1 = [p("Rapat dibuka oleh SPK_1.", 1), p("SPK_2 memaparkan data.", 2, items=("I1",))]
    res = assemble_narrative([topik2, topik1], STARTS, ITEMS)
    assert [(x.no, x.text) for x in res.paragraphs] == [
        (1, "Rapat dibuka oleh SPK_1."),
        (2, "SPK_2 memaparkan data."),
        (3, "Pembahasan anggaran."),
    ]
    assert res.warnings == ()


def test_paragraf_tanpa_bukti_mengikuti_paragraf_sebelumnya() -> None:
    topik1 = [p("A", 3), p("tanpa bukti")]
    topik2 = [p("B", 2), p("C", 4)]
    res = assemble_narrative([topik1, topik2], STARTS, ITEMS)
    assert [x.text for x in res.paragraphs] == ["B", "A", "tanpa bukti", "C"]


def test_paragraf_tanpa_bukti_di_awal_bagian_ke_akhir() -> None:
    res = assemble_narrative([[p("tanpa bukti"), p("A", 1)]], STARTS, ITEMS)
    assert [x.text for x in res.paragraphs] == ["A", "tanpa bukti"]


def test_item_ids_tidak_dikenal_dibuang_dan_diperingatkan() -> None:
    res = assemble_narrative([[p("A", 1, items=("I1", "I9", "I1"))]], STARTS, ITEMS)
    assert res.paragraphs[0].item_ids == ("I1",)
    assert res.warnings == ("paragraf 1: item_ids tidak dikenal dibuang: I9",)


def test_rakit_kosong() -> None:
    res = assemble_narrative([], STARTS, ITEMS)
    assert res.paragraphs == ()


def seg(i: int, start: int, text: str) -> TranscriptSegment:
    return TranscriptSegment(i, start, start + 30_000, "SPK_1", text, text)


def test_temukan_pembukaan_dan_penutupan() -> None:
    segs = [
        seg(1, 0, "assalamualaikum warahmatullahi"),
        seg(2, MIN, "baik, rapat ini saya buka"),
        seg(3, 30 * MIN, "lanjut ke anggaran"),
        seg(4, 58 * MIN, "baik, rapat kita tutup, wassalamualaikum"),
        seg(5, 59 * MIN, "iye terima kasih"),
    ]
    assert find_opening(segs) == 1
    assert find_closing(segs) == 4


def test_pembukaan_di_luar_batas_waktu_tidak_dihitung() -> None:
    segs = [seg(1, 0, "iye mulai mi"), seg(2, 20 * MIN, "kita buka rapat")]
    assert find_opening(segs) is None
    assert find_opening(segs, within_ms=30 * MIN) == 2


def test_rekaman_terpotong_tanpa_pembukaan_penutupan() -> None:
    segs = [seg(1, 0, "lanjut ke poin dua"), seg(2, MIN, "iye sudah mi")]
    assert find_opening(segs) is None
    assert find_closing(segs) is None
    assert find_opening([]) is None
    assert find_closing([]) is None


def test_penutupan_di_awal_tidak_dihitung() -> None:
    segs = [seg(1, 0, "terima kasih atas kehadiran"), seg(2, 30 * MIN, "lanjut")]
    assert find_closing(segs) is None


def test_ungkapan_pembukaan_variasi() -> None:
    for text in [
        "bismillah kita mulai",
        "saya membuka rapat koordinasi",
        "kita mulai saja rapatnya",
        "pertemuan dimulai",
    ]:
        assert find_opening([seg(1, 0, text)]) == 1, text
    for text in [
        "kita cukupkan sampai di sini",
        "saya menutup rapat",
        "rapat selesai",
        "terima kasih atas perhatiannya",
    ]:
        assert find_closing([seg(1, 0, text)]) == 1, text


def test_check_narrative_lolos() -> None:
    paras = [
        p("Rapat dibuka oleh SPK_1.", 1, no=1),
        p("B", 2, items=("I1",), no=2),
        p("Rapat ditutup.", 5, no=3),
    ]
    assert check_narrative(paras, STARTS, ITEMS, opening_segment=1, closing_segment=5) == []


def test_check_narrative_masalah() -> None:
    paras = [
        p("Rapat dibuka oleh SPK_1.", 4, no=1),
        p("B", 2, items=("I7",), no=3),
        p("Rapat ditutup oleh SPK_1.", 5, no=4),
    ]
    problems = check_narrative(paras, STARTS, ITEMS)
    assert problems == [
        "nomor paragraf harus berurutan mulai 1, didapat [1, 3, 4]",
        "paragraf 3 lebih awal dari paragraf 1 (tidak kronologis)",
        "paragraf 1: pembukaan rapat tidak terekam",
        "paragraf 3: item_ids tidak valid ['I7']",
        "paragraf 4: penutupan rapat tidak terekam",
    ]
