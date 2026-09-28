from __future__ import annotations

import pytest

from sinora_ai.textproc.evidence import Evidence
from sinora_ai.textproc.merge import (
    DraftItem,
    TopicSpan,
    assign_topics,
    chrono_key,
    dedup_items,
    dedup_near,
    first_evidence_ms,
    number_items,
)

STARTS = {1: 0, 2: 60_000, 3: 120_000, 4: 400_000, 5: 700_000}


def item(text: str, *seg: int, section: str = "keputusan", **kw: str | None) -> DraftItem:
    ev = tuple(Evidence(s, f"kutipan {s}") for s in seg)
    return DraftItem(section, text, ev, **kw)  # type: ignore[arg-type]


def test_dedup_teks_mirip_section_sama_disatukan() -> None:
    a = item("Verifikasi berkas diselesaikan paling lambat Jumat.", 1)
    b = item("Verifikasi berkas diselesaikan paling lambat Jumat", 2)
    res = dedup_items([a, b])
    (m,) = res.items
    assert [e.segment_id for e in m.evidence] == [1, 2]
    assert res.merged_from == ((0, 1),)
    assert res.warnings == ()


def test_dedup_section_berbeda_tidak_disatukan() -> None:
    a = item("Tim verifikator dibagi per OPD.", 1, section="usulan")
    b = item("Tim verifikator dibagi per OPD.", 2, section="keputusan")
    assert len(dedup_items([a, b]).items) == 2


def test_dedup_teks_berbeda_tidak_disatukan() -> None:
    a = item("Verifikasi berkas diselesaikan Jumat.", 1)
    b = item("Tim verifikator dibagi per OPD.", 2)
    assert len(dedup_items([a, b]).items) == 2


def test_dedup_bukti_ganda_tidak_diulang_dan_pembicara_digabung() -> None:
    a = DraftItem(
        "keputusan", "Anggaran disetujui.", (Evidence(1, "Anggaran disetujui"),), ("SPK_1",)
    )
    b = DraftItem(
        "keputusan",
        "Anggaran disetujui",
        (Evidence(1, "anggaran  disetujui!"),),
        ("SPK_2", "SPK_1"),
    )
    (m,) = dedup_items([a, b]).items
    assert m.evidence == (Evidence(1, "Anggaran disetujui"),)
    assert m.speakers == ("SPK_1", "SPK_2")


def test_dedup_isian_pertama_dipakai() -> None:
    a = item("SPK_2 menyiapkan daftar berkas.", 1, section="tindak_lanjut")
    b = item(
        "SPK_2 menyiapkan daftar berkas",
        2,
        section="tindak_lanjut",
        assignee="SPK_2",
        due_date="2026-10-02",
    )
    (m,) = dedup_items([a, b]).items
    assert (m.assignee, m.due_date) == ("SPK_2", "2026-10-02")


def test_dedup_isian_berbeda_dikosongkan_dan_diperingatkan() -> None:
    a = item(
        "Daftar berkas disiapkan.",
        1,
        section="tindak_lanjut",
        assignee="SPK_2",
        due_date="2026-10-02",
    )
    b = item(
        "Daftar berkas disiapkan",
        2,
        section="tindak_lanjut",
        assignee="SPK_3",
        due_date="2026-10-02",
    )
    c = item("Daftar berkas disiapkan!", 3, section="tindak_lanjut", assignee="SPK_2")
    res = dedup_items([a, b, c])
    (m,) = res.items
    assert (m.assignee, m.due_date) == (None, "2026-10-02")
    assert len(res.warnings) == 1
    assert "assignee" in res.warnings[0]


def test_dedup_ambang_bisa_diatur() -> None:
    a = item("Anggaran kegiatan disetujui rapat.", 1)
    b = item("Anggaran kegiatan disetujui.", 2)
    # kemiripan keduanya tepat 0,9
    assert len(dedup_items([a, b], threshold=0.95).items) == 2
    assert len(dedup_items([a, b], threshold=0.9).items) == 1
    with pytest.raises(ValueError):
        dedup_items([a], threshold=1.5)


def test_dedup_kosong() -> None:
    assert dedup_items([]).items == ()


def test_first_evidence_ms() -> None:
    assert first_evidence_ms([Evidence(3, "x"), Evidence(2, "y")], STARTS) == 60_000
    assert first_evidence_ms([Evidence(99, "x")], STARTS) is None
    assert first_evidence_ms([], STARTS) is None


TOPICS = [TopicSpan("T1", 0, 300_000), TopicSpan("T2", 300_000, 600_000)]


def test_assign_topics() -> None:
    items = [item("a", 2), item("b", 4, 1), item("c", 5), item("d"), item("e", 99)]
    out = assign_topics(items, TOPICS, STARTS)
    # b: bukti paling awal segmen 1 (T1)
    # c: 700 detik, di luar semua topik → topik terakhir yang sudah dimulai
    assert [i.topic_id for i in out] == ["T1", "T1", "T2", None, None]


def test_assign_topics_tanpa_topik_atau_sebelum_topik_pertama() -> None:
    assert assign_topics([item("a", 1)], [], STARTS)[0].topic_id is None
    late = [TopicSpan("T1", 100_000, 200_000)]
    assert assign_topics([item("a", 1)], late, STARTS)[0].topic_id == "T1"


def test_number_items_kronologis() -> None:
    items = [item("c", 5), item("tanpa bukti"), item("a", 1), item("b", 3, 2)]
    out = number_items(items, STARTS)
    assert [(i.id, i.text) for i in out] == [
        ("I1", "a"),
        ("I2", "b"),
        ("I3", "c"),
        ("I4", "tanpa bukti"),
    ]


def test_chrono_key() -> None:
    assert chrono_key(5, [Evidence(2, "x")], STARTS) == (0, 60_000, 5)
    assert chrono_key(5, [], STARTS) == (1, 0, 5)


# ---------- butir hampir sama dalam satu jendela ----------


def _d(section: str, text: str, *segs: int) -> DraftItem:
    return DraftItem(section, text, tuple(Evidence(s, f"kutipan {s}") for s in segs), ("SPK_1",))


def test_dedup_near_menyatukan_pokok_yang_ditulis_dua_kali() -> None:
    items = [
        _d("usulan", "Usulan agar aplikasi pelaporan dipisah dari sistem kepegawaian.", 7),
        _d("pokok_pembahasan", "Pembicara menyarankan aplikasi pelaporan dipisahkan dari sistem "
           "kepegawaian dan cukup memakai salin-tempel.", 7),
        _d("pokok_pembahasan", "Operator mengisi informasi kegiatan secara manual.", 7),
    ]  # fmt: skip
    out = dedup_near(items)
    assert [i.section for i in out.items] == ["usulan", "pokok_pembahasan"]
    assert "salin-tempel" in out.items[0].text  # teks yang kata isinya lebih banyak
    assert out.merged_from == ((0, 1), (2,))


def test_dedup_near_tidak_menyatukan_pokok_berbeda_atau_section_lain() -> None:
    items = [
        _d("pokok_pembahasan", "Formulir memuat nama kegiatan dan kanvas tanda tangan.", 3),
        _d("pokok_pembahasan", "Hasil laporan bisa diekspor menjadi berkas PDF.", 3),
        _d("tindak_lanjut", "Bidang teknis menyiapkan formulir nama kegiatan.", 3),
        _d("pokok_pembahasan", "Formulir memuat nama kegiatan dan tanda tangan.", 9),  # bukti lain
    ]
    assert len(dedup_near(items).items) == 4
    assert len(dedup_near(items[:1] * 2, min_word_overlap=1.0).items) == 2  # 1 = mati
