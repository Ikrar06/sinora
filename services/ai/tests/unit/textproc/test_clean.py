from __future__ import annotations

import pytest

from sinora_ai.textproc.clean import CleanConfig, clean_rules, clean_text
from sinora_ai.textproc.glossary import GlossaryEntry
from sinora_ai.textproc.makassar import (
    CLITICS,
    INTERJECTIONS,
    KEPT_PARTICLES,
    PARTICLE_MEANINGS,
    PARTICLES,
)


def c(text: str, config: CleanConfig | None = None) -> str:
    return clean_rules(text, config).text


# ---------- pengisi ----------


@pytest.mark.parametrize("filler", ["ee", "Ee", "eeee", "eh", "em", "emmm", "ehm", "hmm", "hmmmm"])
def test_pengisi_dibuang(filler: str) -> None:
    assert c(f"{filler}, kita mulai {filler} rapatnya") == "kita mulai rapatnya"


def test_kata_mirip_pengisi_tidak_dibuang() -> None:
    assert c("emas dan hemat") == "emas dan hemat"
    assert c("e-KTP sudah jadi") == "e-KTP sudah jadi"


# ---------- pengulangan ----------


def test_kata_fungsi_diulang_disatukan() -> None:
    assert c("saya saya mau tanya") == "saya mau tanya"
    assert c("kita, kita harus") == "kita harus"


def test_kata_isi_diulang_dua_kali_jadi_reduplikasi() -> None:
    assert c("baik baik saja") == "baik-baik saja"
    assert c("Kerja kerja nyata") == "Kerja-kerja nyata"


def test_reduplikasi_bisa_dimatikan() -> None:
    assert c("baik baik saja", CleanConfig(reduplicate_pairs=False)) == "baik saja"


def test_ulang_tiga_kali_atau_lebih_jadi_sekali() -> None:
    assert c("jadi jadi jadi begini") == "jadi begini"
    assert c("anggaran anggaran anggaran naik") == "anggaran naik"


def test_ngram_diulang() -> None:
    assert c("kita harus kita harus selesaikan") == "kita harus selesaikan"
    assert (
        c("mohon maaf bapak mohon maaf bapak saya terlambat") == "mohon maaf bapak saya terlambat"
    )


def test_pengulangan_lintas_kalimat_tidak_disatukan() -> None:
    assert c("sudah. Sudah kita bahas") == "sudah. Sudah kita bahas"


def test_pengulangan_bisa_dimatikan() -> None:
    assert c("saya saya", CleanConfig(collapse_repeats=False)) == "saya saya"


def test_pengisi_di_antara_pengulangan() -> None:
    # pengisi dibuang, tetapi celahnya tidak dianggap pengulangan langsung
    assert c("saya ee saya mau") == "saya saya mau"


# ---------- partikel logat Makassar ----------


@pytest.mark.parametrize(
    "particle",
    [
        "ji",
        "mi",
        "pi",
        "ki",
        "toh",
        "di'",
        "ki'",
        "mami",
        "pale",
        "ple",
        "jki",
        "meki",
        "mako",
        "tongji",
    ],
)
def test_partikel_akhir_klausa_dibuang(particle: str) -> None:
    assert c(f"sudah dikirim {particle}.") == "sudah dikirim."
    assert c(f"sudah dikirim {particle}, lanjut") == "sudah dikirim, lanjut"
    assert c(f"sudah dikirim {particle}") == "sudah dikirim"


def test_beberapa_partikel_beruntun_di_akhir() -> None:
    assert c("anggaranta seratus juta ji di'") == "anggaranta seratus juta"
    assert c("iya mi toh?") == "iya?"


def test_kata_depan_di_tidak_dibuang() -> None:
    assert c("rapat di kantor Brida") == "rapat di kantor Brida"
    # "di" tanpa apostrof tidak pernah dianggap partikel, juga di akhir klausa.
    assert c("duduk di kursi di.") == "duduk di kursi di."
    assert c("duduk di kursi di'.") == "duduk di kursi."


def test_partikel_di_tengah_klausa_tidak_dibuang() -> None:
    assert c("laporan ji sudah masuk") == "laporan ji sudah masuk"


def test_partikel_menempel_tidak_dibuang() -> None:
    assert c("sudahmi, biasaji, belumpi") == "sudahmi, biasaji, belumpi"


def test_partikel_sendirian_dibiarkan() -> None:
    assert c("mi.") == "mi."
    assert c("selesaikan, toh?") == "selesaikan, toh?"


def test_partikel_di_akhir_baris() -> None:
    assert c("sudah masuk ji\nlanjut mi") == "sudah masuk\nlanjut"


def test_seruan_bermakna_dipertahankan() -> None:
    text = "iye pak, tawwa bagusnya, kodong kasihan, ededeh lama sekali, iyo"
    assert c(text) == text


def test_partikel_bisa_dimatikan() -> None:
    assert c("sudah mi.", CleanConfig(strip_clause_particles=False)) == "sudah mi."


def test_kalimat_logat_lengkap() -> None:
    raw = "Ee, iye pak, jadi jadi anggaranta itu sudah mi masuk ji, ee, tinggal tunggu pi. Oke mi"
    assert c(raw) == "iye pak, jadi anggaranta itu sudah mi masuk, tinggal tunggu. Oke"


# ---------- catatan perubahan ----------


def test_catatan_perubahan_posisi_teks_asli() -> None:
    raw = "ee saya saya sudah kirim mi."
    res = clean_rules(raw)
    assert [(e.kind, e.original) for e in res.edits] == [
        ("filler", "ee"),
        ("repeat", " saya"),
        ("particle", "mi"),
    ]
    for e in res.edits:
        assert raw[e.start : e.end] == e.original


def test_teks_kosong_dan_tanda_baca_saja() -> None:
    assert c("") == ""
    assert c("ee.") == "."
    assert c("  ,  kita  ,  mulai  ") == "kita, mulai"


# ---------- clean_text ----------


def test_clean_text_aturan_lalu_glosarium() -> None:
    res = clean_text("ee laporan dari berida ji", [GlossaryEntry("Brida", ("berida",))])
    assert res.text == "laporan dari Brida"
    assert res.rules_text == "laporan dari berida"
    assert [e.kind for e in res.edits] == ["filler", "particle"]
    (fix,) = res.corrections
    assert res.rules_text[fix.start : fix.end] == "berida"


def test_clean_text_tanpa_glosarium() -> None:
    assert clean_text("sudah mi.").text == "sudah."


# ---------- leksikon ----------


def test_leksikon_konsisten() -> None:
    assert frozenset(PARTICLE_MEANINGS) == PARTICLES | KEPT_PARTICLES
    assert not PARTICLES & KEPT_PARTICLES
    assert not PARTICLES & INTERJECTIONS
    assert "sallang" not in PARTICLES | INTERJECTIONS
    for p in ("ji", "mi", "pi", "ki", "mo", "toh", "pale", "ple", "jki", "meki", "mako", "tongji"):
        assert p in PARTICLES
    assert "mami" in PARTICLES
    assert "di'" in PARTICLES
    assert "di" not in PARTICLES
    for p in ("ka", "ko", "ta", "kah"):
        assert p in KEPT_PARTICLES
    assert {p.rstrip("'") for p in PARTICLE_MEANINGS} == CLITICS


def test_istilah_glosarium_yang_diulang_tidak_direduplikasi() -> None:
    glos = [GlossaryEntry("Bappeda"), GlossaryEntry("Brida")]
    assert clean_text("bapeda bapeda juga", glos).text == "Bappeda juga"
    assert clean_text("Brida Brida sudah kirim", glos).text == "Brida sudah kirim"
    # kata isi biasa tetap direduplikasi
    assert clean_text("baik baik saja", glos).text == "baik-baik saja"
    assert clean_rules("bapeda bapeda", CleanConfig(no_reduplicate=frozenset({"bapeda"}))).text == (
        "bapeda"
    )
