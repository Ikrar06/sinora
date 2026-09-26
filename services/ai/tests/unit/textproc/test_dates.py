from __future__ import annotations

from datetime import date

import pytest

from sinora_ai.textproc.dates import find_spoken_dates, guard_item_fields

RABU = date(2026, 9, 23)  # Rabu


def iso(text: str, meeting: date = RABU) -> list[str]:
    return [d.value.isoformat() for d in find_spoken_dates(text, meeting)]


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("hari ini juga", ["2026-09-23"]),
        ("besok mi", ["2026-09-24"]),
        ("lusa", ["2026-09-25"]),
        ("kemarin", ["2026-09-22"]),
        ("Jumat", ["2026-09-25"]),
        ("hari Jumat ji", ["2026-09-25"]),
        ("Jum'at ini", ["2026-09-25"]),
        ("Senin depan", ["2026-09-28"]),
        ("Rabu ini", ["2026-09-23"]),
        ("Rabu depan", ["2026-09-30"]),
        ("Jumat minggu depan", ["2026-10-02"]),
        ("Senin pekan depan", ["2026-09-28"]),
        ("hari Minggu", ["2026-09-27"]),
        ("minggu depan", ["2026-09-30"]),
        ("pekan depan", ["2026-09-30"]),
        ("dua hari lagi", ["2026-09-25"]),
        ("3 minggu ke depan", ["2026-10-14"]),
        ("dua bulan lagi", ["2026-11-23"]),
        ("seminggu lagi", ["2026-09-30"]),
        ("sebulan kedepan", ["2026-10-23"]),
        ("sehari lagi", ["2026-09-24"]),
        ("akhir bulan", ["2026-09-30"]),
        ("akhir bulan depan", ["2026-10-31"]),
        ("awal bulan depan", ["2026-10-01"]),
        ("tanggal dua Oktober", ["2026-10-02"]),
        ("2 Oktober 2027", ["2027-10-02"]),
        ("02/10/2026", ["2026-10-02"]),
        ("tanggal lima", ["2026-10-05"]),
        ("tanggal dua puluh lima", ["2026-09-25"]),
        ("2 Januari", ["2027-01-02"]),
        ("1 September", ["2026-09-01"]),
    ],
)
def test_ungkapan_tanggal(text: str, expected: list[str]) -> None:
    assert iso(text) == expected


def test_hari_diikuti_tanggal_eksplisit_tidak_dobel() -> None:
    assert iso("kita tetap Jumat tanggal dua Oktober") == ["2026-10-02"]
    assert iso("Jumat 2 Oktober") == ["2026-10-02"]


@pytest.mark.parametrize(
    "text",
    [
        "secepatnya",
        "bulan depan saja",
        "minggu ini sibuk",
        "dua minggu",
        "tanggal 45",
        "31 Februari",
        "rapat selama tiga jam",
    ],
)
def test_ungkapan_kabur_tidak_menghasilkan_tanggal(text: str) -> None:
    assert iso(text) == []


def test_akhir_bulan_desember_pindah_tahun() -> None:
    assert iso("akhir bulan depan", date(2026, 12, 10)) == ["2027-01-31"]
    assert iso("tanggal tiga", date(2026, 12, 10)) == ["2027-01-03"]
    assert iso("sebulan lagi", date(2027, 1, 31)) == ["2027-02-28"]


def test_tanggal_tanpa_bulan_tidak_ada_di_bulan_rapat_pindah_bulan() -> None:
    assert iso("tanggal tiga puluh satu", date(2026, 9, 5)) == ["2026-10-31"]
    assert iso("tanggal tiga puluh satu", date(2026, 4, 5)) == ["2026-05-31"]


def test_beberapa_tanggal_diurutkan() -> None:
    assert iso("lusa atau besok") == ["2026-09-24", "2026-09-25"]


# ---------- penjaga assignee / due_date ----------

BUKTI = ["iye, SPK_2 yang siapkan daftarnya, kita tetap Jumat tanggal dua Oktober"]


def test_due_date_yang_diucapkan_diterima() -> None:
    g = guard_item_fields(None, "2026-10-02", BUKTI, RABU)
    assert (g.due_date, g.warnings) == ("2026-10-02", ())


def test_due_date_karangan_dikosongkan() -> None:
    g = guard_item_fields(None, "2026-10-09", BUKTI, RABU)
    assert g.due_date is None
    assert "due_date" in g.warnings[0]


def test_due_date_relatif_dari_tanggal_rapat() -> None:
    g = guard_item_fields(None, "2026-09-25", ["selesaikan Jumat depan ji"], RABU)
    assert g.due_date == "2026-09-25"


def test_assignee_label_pembicara_bukti() -> None:
    g = guard_item_fields("SPK_2", None, BUKTI, RABU, evidence_speakers=["SPK_2"])
    assert g.assignee == "SPK_2"
    g = guard_item_fields("SPK_3", None, BUKTI, RABU, evidence_speakers=["SPK_2", None])
    assert g.assignee is None


def test_assignee_nama_atau_jabatan_harus_diucapkan() -> None:
    bukti = ["nanti Kabid Verifikasi yang tangani, Pak Andiji yang koordinasi"]
    assert guard_item_fields("Kabid Verifikasi", None, bukti, RABU).assignee == "Kabid Verifikasi"
    assert guard_item_fields("Andi", None, bukti, RABU).assignee == "Andi"
    g = guard_item_fields("Sekretaris", None, bukti, RABU)
    assert g.assignee is None
    assert g.warnings == ("assignee 'Sekretaris' tidak diucapkan di bukti; dikosongkan",)
    assert guard_item_fields("  ", None, bukti, RABU).assignee is None


def test_nilai_kosong_tetap_kosong() -> None:
    assert guard_item_fields(None, None, BUKTI, RABU) == guard_item_fields(None, None, [], RABU)
