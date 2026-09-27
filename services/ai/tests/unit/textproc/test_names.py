from __future__ import annotations

from sinora_ai.textproc.names import suggest_names
from sinora_ai.textproc.speakers import TranscriptSegment as T

SEGS = [
    T(1, 0, 1, "SPK_1", "assalamualaikum, nama saya andi dari bidang verifikasi", ""),
    T(2, 1, 2, "SPK_1", "baik, silakan pak kabid", ""),
    T(3, 2, 3, "SPK_2", "iye terima kasih, saya kepala bidang perencanaan mau menyampaikan", ""),
    T(4, 3, 4, "SPK_2", "baik bu sari silakan", ""),
    T(5, 4, 5, "SPK_3", "iye, saya dari bidang anggaran ji", ""),
]


def test_perkenalan_diri_tanpa_daftar_peserta() -> None:
    out = suggest_names(SEGS)
    assert {k: (v.name, v.source, v.segment_id) for k, v in out.items()} == {
        "SPK_1": ("Andi", "perkenalan", 1),
        "SPK_2": ("Kepala Bidang Perencanaan", "perkenalan", 3),
        "SPK_3": ("Bidang Anggaran", "perkenalan", 5),
    }


def test_dicocokkan_ke_peserta_dan_sapaan() -> None:
    out = suggest_names(SEGS, ["Andi Rahman", "Kepala Bidang Perencanaan", "Sari Wulandari"])
    assert {k: (v.name, v.source) for k, v in out.items()} == {
        "SPK_1": ("Andi Rahman", "perkenalan"),
        "SPK_2": ("Kepala Bidang Perencanaan", "perkenalan"),
        "SPK_3": ("Sari Wulandari", "sapaan"),  # perkenalan unit tidak cocok peserta
    }


def test_sapaan_untuk_pembicara_berikutnya_saja() -> None:
    segs = [T(1, 0, 1, "SPK_1", "baik silakan pak kabid", ""), T(2, 1, 2, "SPK_1", "lanjut", "")]
    assert suggest_names(segs) == {}  # pembicara berikutnya sama dengan penyapa
    segs2 = [T(1, 0, 1, "SPK_1", "baik silakan pak kabid", ""),
             T(2, 1, 2, None, "", ""), T(3, 2, 3, "SPK_2", "iye", "")]  # fmt: skip
    assert suggest_names(segs2)["SPK_2"].name == "Pak Kabid"


def test_kandidat_terbanyak_dan_teks_bersih_diutamakan() -> None:
    segs = [
        T(1, 0, 1, "SPK_1", "x", "Nama saya Budi."),
        T(2, 1, 2, "SPK_1", "nama saya budi", ""),
        T(3, 2, 3, "SPK_1", "nama saya andi", ""),
    ]
    assert suggest_names(segs)["SPK_1"].name == "Budi"


def test_tanpa_petunjuk() -> None:
    assert suggest_names([T(1, 0, 1, "SPK_1", "anggaran sudah masuk", "")]) == {}
    assert suggest_names([]) == {}
