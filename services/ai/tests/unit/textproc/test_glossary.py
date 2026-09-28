from __future__ import annotations

import pytest

from sinora_ai.textproc.glossary import (
    DEFAULT_EXCEPTIONS,
    GlossaryConfig,
    GlossaryEntry,
    correct_terms,
)

GLOSARIUM = [
    GlossaryEntry("Brida", ("berida", "b rida")),
    GlossaryEntry("Kota Makassar"),
    GlossaryEntry("Bappeda"),
    GlossaryEntry("SIPD", ("es i pe de",)),
    GlossaryEntry("e-Planning"),
    GlossaryEntry("Wali Kota"),
]


def test_tanpa_glosarium_atau_teks_kosong() -> None:
    assert correct_terms("iye pak", []).text == "iye pak"
    assert correct_terms("", GLOSARIUM).corrections == ()
    assert correct_terms("iye", [GlossaryEntry("  ")]).corrections == ()


def test_salah_ketik_kecil_diganti_bentuk_baku() -> None:
    res = correct_terms("di kota makasar bapeda mi yang atur", GLOSARIUM)
    assert res.text == "di Kota Makassar Bappeda mi yang atur"
    assert [(c.original, c.replacement) for c in res.corrections] == [
        ("kota makasar", "Kota Makassar"),
        ("bapeda", "Bappeda"),
    ]


def test_daftar_perubahan_untuk_audit() -> None:
    text = "iye, laporan dari berida ji sudah masuk"
    res = correct_terms(text, GLOSARIUM)
    (c,) = res.corrections
    assert c.original == "berida"
    assert c.replacement == "Brida"
    assert text[c.start : c.end] == "berida"
    assert c.score == 100.0
    assert c.matched_form == "berida"
    assert res.text == "iye, laporan dari Brida ji sudah masuk"


def test_huruf_besar_kecil_diabaikan_dan_dirapikan() -> None:
    res = correct_terms("Laporan BRIDA dan brida", GLOSARIUM)
    assert res.text == "Laporan Brida dan Brida"
    assert len(res.corrections) == 2


def test_istilah_sudah_benar_tidak_dicatat() -> None:
    res = correct_terms("Laporan Brida untuk Kota Makassar", GLOSARIUM)
    assert res.text == "Laporan Brida untuk Kota Makassar"
    assert res.corrections == ()


def test_istilah_terpecah_asr_digabung() -> None:
    res = correct_terms("data bri da sudah dikirim", [GlossaryEntry("Brida")])
    assert res.text == "data Brida sudah dikirim"
    assert res.corrections[0].original == "bri da"


def test_ngram_tiga_kata_dan_tanda_hubung() -> None:
    res = correct_terms("input lewat e planing saja", GLOSARIUM)
    assert res.text == "input lewat e-Planning saja"


def test_varian_lebih_panjang_dari_max_ngram_cocok_persis() -> None:
    res = correct_terms("masukkan ke es i pe de dulu", GLOSARIUM)
    assert res.text == "masukkan ke SIPD dulu"


def test_logat_makassar_tidak_diubah() -> None:
    text = "iye pak, sudah mi itu, tidak ji, di sini ki toh"
    glos = [GlossaryEntry("Iyem"), GlossaryEntry("Jika"), GlossaryEntry("Mimika"), *GLOSARIUM]
    res = correct_terms(text, glos)
    assert res.text == text
    assert res.corrections == ()


def test_kata_umum_mirip_tidak_diubah() -> None:
    # "dana" dan "data" mirip "Dina", "rapat" mirip "Rapak": dilindungi daftar pengecualian
    glos = [GlossaryEntry("Dina"), GlossaryEntry("Rapak"), GlossaryEntry("Kita Bisa")]
    text = "rapat soal data dan dana, kita bisa"
    res = correct_terms(text, glos)
    assert res.corrections == ()
    assert res.text == text


def test_istilah_baku_yang_juga_kata_umum_tidak_dirapikan() -> None:
    res = correct_terms("rapat soal data", [GlossaryEntry("Data")])
    assert res.text == "rapat soal data"


def test_varian_eksplisit_menembus_pengaman() -> None:
    # "ji" ada di daftar pengecualian dan lebih pendek dari min_length, tetapi varian eksplisit
    res = correct_terms("laporan ji", [GlossaryEntry("JI Center", ("ji",))])
    assert res.text == "laporan JI Center"


def test_panjang_minimal() -> None:
    glos = [GlossaryEntry("Sekda")]
    # "seka" (4 huruf) memenuhi panjang minimal default 4
    assert correct_terms("seka", glos).text == "Sekda"
    assert correct_terms("seka", glos, GlossaryConfig(min_length=5)).corrections == ()
    # kata di bawah panjang minimal tidak pernah dikoreksi lewat kemiripan
    assert correct_terms("pap", [GlossaryEntry("PAPP")]).corrections == ()


def test_ambang_bisa_diatur() -> None:
    glos = [GlossaryEntry("Bappeda")]
    assert correct_terms("bapeda", glos, GlossaryConfig(threshold=95)).corrections == ()
    assert correct_terms("bapeda", glos, GlossaryConfig(threshold=80)).text == "Bappeda"


def test_max_ngram_bisa_diatur() -> None:
    glos = [GlossaryEntry("Kota Makassar")]
    assert correct_terms("kota makasar", glos, GlossaryConfig(max_ngram=1)).corrections == ()


def test_pengecualian_bisa_diganti() -> None:
    glos = [GlossaryEntry("Dinas")]
    cfg = GlossaryConfig(exceptions=frozenset())
    assert correct_terms("dinas", glos).text == "dinas"
    assert correct_terms("dinas", glos, cfg).text == "Dinas"
    assert "iye" in DEFAULT_EXCEPTIONS


def test_kandidat_bertumpuk_pilih_skor_tertinggi() -> None:
    glos = [GlossaryEntry("Wali Kota"), GlossaryEntry("Kota Makassar")]
    res = correct_terms("wali kota makassar", glos)
    # "kota makassar" (skor 100) dan "wali kota" (100) bertumpuk di "kota"; yang lebih awal menang
    assert res.text == "Wali Kota makassar"
    assert len(res.corrections) == 1


def test_beberapa_koreksi_posisi_tetap_benar() -> None:
    text = "bapeda, berida, dan kota makasar."
    res = correct_terms(text, GLOSARIUM)
    assert res.text == "Bappeda, Brida, dan Kota Makassar."
    for c in res.corrections:
        assert text[c.start : c.end] == c.original


def test_tanda_baca_di_sekitar_dipertahankan() -> None:
    res = correct_terms("(berida)!", GLOSARIUM)
    assert res.text == "(Brida)!"


@pytest.mark.parametrize(
    "kwargs",
    [{"threshold": -1.0}, {"threshold": 101.0}, {"max_ngram": 0}, {"min_length": 0}],
)
def test_validasi_konfigurasi(kwargs: dict[str, float]) -> None:
    with pytest.raises(ValueError):
        GlossaryConfig(**kwargs)  # type: ignore[arg-type]


def test_scorer_bisa_diganti() -> None:
    class SelaluCocok:
        def ratio(self, a: str, b: str) -> float:
            return 100.0

        def partial_ratio(self, a: str, b: str) -> float:
            return 100.0

    res = correct_terms("bapekka", [GlossaryEntry("Bappeda")], scorer=SelaluCocok())
    assert res.text == "Bappeda"


def test_partikel_dan_sapaan_logat_tidak_jadi_istilah() -> None:
    glos = [
        GlossaryEntry("Pale"),
        GlossaryEntry("Meiki"),
        GlossaryEntry("Deang"),
        GlossaryEntry("Tawwaf"),
    ]
    text = "iyo pale, meki kita pergi daeng, tawwa"
    assert correct_terms(text, glos).text == text


def test_varian_eksplisit_berklitik_diganti_dan_klitik_dipertahankan() -> None:
    glossary = [
        GlossaryEntry("daftar hadir", ("dokter hadir",)),
        GlossaryEntry("notulensi", ("dokulensi",)),
    ]
    out = correct_terms("Ini dokter hadirnya, lalu poin dokulensinya diketik.", glossary)
    assert out.text == "Ini daftar hadirnya, lalu poin notulensinya diketik."
    # tanpa varian eksplisit, klitik tidak memicu penggantian
    plain = correct_terms("dokternya hadir di rapat.", [GlossaryEntry("daftar hadir")])
    assert plain.text == "dokternya hadir di rapat."
    assert correct_terms("dokter hadirkah?", glossary).text == "daftar hadirkah?"
