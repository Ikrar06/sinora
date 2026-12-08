"""Regresi temuan audit 27 September 2026 (T-01, T-02, T-03, R-03, R-04, S-05).

Semua kalimat buatan; tidak memuat transkrip rapat mitra.
"""

import pytest

from sinora_ai.textproc.clean import clean_rules
from sinora_ai.textproc.facts import is_number_token
from sinora_ai.textproc.glossary import GlossaryConfig, GlossaryEntry, correct_terms
from sinora_ai.textproc.hallucination import assess_chunk


def c(text: str) -> str:
    return clean_rules(text).text


# ---------- T-01: kata depan "di" dan leksikon Makassar ----------


@pytest.mark.parametrize(
    ("raw", "expected"),
    [
        (
            "Berkasnya ada di, eh, ruang rapat lantai dua.",
            "Berkasnya ada di, ruang rapat lantai dua.",
        ),
        ("Nanti kita taruh di, di lemari arsip.", "Nanti kita taruh di lemari arsip."),
        ("Dokumennya di, di, di meja pimpinan.", "Dokumennya di meja pimpinan."),
        ("Rapatnya di mana, di?", "Rapatnya di mana, di?"),
        ("Simpan saja di.", "Simpan saja di."),
    ],
)
def test_kata_depan_di_tidak_pernah_dibuang(raw: str, expected: str) -> None:
    assert c(raw) == expected


def test_partikel_di_hanya_dengan_apostrof() -> None:
    assert c("Bagus di'.") == "Bagus."
    assert c("Bagus di\u2019, lanjut") == "Bagus, lanjut"


@pytest.mark.parametrize("particle", ["ka", "ko", "ta", "kah"])
def test_partikel_penanya_atau_sapaan_tidak_dibuang(particle: str) -> None:
    assert c(f"Siapa yang datang {particle}?") == f"Siapa yang datang {particle}?"


def test_partikel_mami_dibuang_di_akhir_klausa() -> None:
    assert c("Sudah dikirim mami.") == "Sudah dikirim."
    assert c("Tinggal tanda tangan mami, lanjut") == "Tinggal tanda tangan, lanjut"


def test_anu_tidak_dibuang_dan_um_uh_pengisi() -> None:
    assert c("Uh, anu, berkasnya belum lengkap.") == "anu, berkasnya belum lengkap."
    assert c("Um, um, jadi begini.") == "jadi begini."
    assert c("Umm, kita lanjut uhm ke agenda dua") == "kita lanjut ke agenda dua"


# ---------- T-02: angka dan pengulangan lintas koma ----------


@pytest.mark.parametrize(
    "raw",
    [
        "Nomor teleponnya nol nol nol satu.",
        "Kamarnya nomor dua dua tiga.",
        "Totalnya seratus seratus lima puluh ribu.",
        "Tahun dua ribu dua ribu dua puluh.",
        "Kodenya 22 22 lima.",
    ],
)
def test_angka_berulang_tidak_diubah(raw: str) -> None:
    assert c(raw) == raw


def test_token_angka() -> None:
    for word in ("nol", "dua", "puluh", "belas", "ratus", "seribu", "sejuta", "setengah", "174"):
        assert is_number_token(word)
    for word in ("notula", "sepakat", "di"):
        assert not is_number_token(word)


@pytest.mark.parametrize(
    ("raw", "expected"),
    [
        ("Kita sepakat, sepakat semua ya.", "Kita sepakat semua ya."),
        ("Ada lima notula, notula itu isinya undangan.", "Ada lima notula itu isinya undangan."),
        ("Notulen, notulen itu bukan sekadar catatan.", "Notulen itu bukan sekadar catatan."),
    ],
)
def test_pengulangan_dipisah_koma_dibuang_satu_tanpa_tanda_hubung(raw: str, expected: str) -> None:
    assert c(raw) == expected
    assert "-" not in c(raw)


def test_reduplikasi_bertanda_hubung_hanya_bila_dipisah_spasi() -> None:
    assert c("Semua baik baik saja.") == "Semua baik-baik saja."
    assert c("Semua baik, baik saja.") == "Semua baik saja."


# ---------- T-03: jawaban singkat dan penutupan ----------


@pytest.mark.parametrize("text", ["Iya, Pak.", "Oke.", "ya", "Baik.", "Iya.", "Sip."])
def test_kata_persetujuan_pendek_tidak_dibuang(text: str) -> None:
    v = assess_chunk(text, 900)
    assert not v.drop
    assert v.reasons == ()


def test_terima_kasih_tanpa_sinyal_audio_hanya_ditandai() -> None:
    v = assess_chunk("Terima kasih.", 1500)
    assert not v.drop
    assert v.flags and "tanpa sinyal audio" in v.flags[0]


@pytest.mark.parametrize(
    "signal", [{"no_speech_prob": 0.8}, {"speech_ratio": 0.1}, {"speech_ratio": 0.0}]
)
def test_terima_kasih_dengan_sinyal_audio_lemah_dibuang(signal: dict[str, float]) -> None:
    v = assess_chunk("Terima kasih.", 1500, **signal)
    assert v.drop
    assert "sinyal audio lemah" in v.reasons[0]


def test_sinyal_audio_kuat_tidak_membuang() -> None:
    assert not assess_chunk("Terima kasih.", 1500, speech_ratio=0.9, no_speech_prob=0.1).drop


def test_terima_kasih_di_akhir_rapat_tidak_dibuang() -> None:
    v = assess_chunk("terima kasih", 600, speech_ratio=0.05, position_ratio=0.95)
    assert not v.drop
    assert "akhir rapat" in v.flags[0]
    assert assess_chunk("terima kasih", 600, speech_ratio=0.05, position_ratio=0.5).drop


@pytest.mark.parametrize(
    "previous",
    ["Kalau tidak ada lagi, saya akhiri, Pak.", "Rapat ditutup.", "Sebagai penutup, begitu saja."],
)
def test_terima_kasih_setelah_penanda_penutupan_tidak_dibuang(previous: str) -> None:
    v = assess_chunk("terima kasih banyak", 800, no_speech_prob=0.9, previous_text=previous)
    assert not v.drop
    assert "penanda penutupan" in v.flags[0]


def test_ambang_sinyal_bisa_diatur() -> None:
    from sinora_ai.textproc.hallucination import HallucinationConfig

    cfg = HallucinationConfig(min_speech_ratio=0.5, closing_tail=0.3)
    assert assess_chunk("Terima kasih.", 1500, speech_ratio=0.4, config=cfg).drop
    assert not assess_chunk(
        "Terima kasih.", 1500, speech_ratio=0.4, position_ratio=0.75, config=cfg
    ).drop


# ---------- R-04: frasa blocklist ----------


def test_blocklist_di_kalimat_rapat_panjang_dibiarkan() -> None:
    text = "Tadi disusun teks oleh tim verifikasi dan sudah dibagikan ke semua OPD minggu lalu"
    v = assess_chunk(text, 9000, standalone=False)
    assert not v.drop
    assert "teks oleh" in v.flags[0]


def test_blocklist_pada_potongan_pendek_atau_mayoritas_dibuang() -> None:
    assert assess_chunk("Terima kasih telah menonton", 3000).drop
    assert assess_chunk("Terima kasih telah menonton, sampai jumpa", 9000, standalone=False).drop


# ---------- S-05: glosarium ----------

GLOSARIUM = [GlossaryEntry(t) for t in ("Brida", "SIGAP", "notulensi", "notula", "Laravel", "OPD")]


@pytest.mark.parametrize(
    ("raw", "expected"),
    [
        ("Catatan notulen itu penting.", "Catatan notulen itu penting."),
        ("Tugas notulis mencatat.", "Tugas notulis mencatat."),
        ("Catatan notulen sih begitu.", "Catatan notulen sih begitu."),
        ("Notula itu isinya undangan.", "Notula itu isinya undangan."),
        ("Nutulensi rapat sudah dibuat.", "Notulensi rapat sudah dibuat."),
        ("Masuk lewat aplikasi sigap.", "Masuk lewat aplikasi SIGAP."),
        ("Tampilannya pakai kelar avel.", "Tampilannya pakai Laravel."),
    ],
)
def test_glosarium_tidak_mengganti_kata_baku_dan_menjaga_kapital(raw: str, expected: str) -> None:
    assert correct_terms(raw, GLOSARIUM).text == expected


def test_varian_eksplisit_tetap_mengganti_kata_baku() -> None:
    glos = [GlossaryEntry("notulensi", variants=("notulen",))]
    assert correct_terms("catatan notulen", glos).text == "catatan notulensi"


# Varian salah dengar hanya berlaku bila cocok persis. Kemiripan terhadap varian pernah mengubah
# nama orang ("dokter Hadi") menjadi istilah ("daftar hadir").
GLOSARIUM_VARIAN = [
    GlossaryEntry("daftar hadir", ("dokter hadir",)),
    GlossaryEntry("notula", ("notulah", "matulah")),
]


@pytest.mark.parametrize(
    "raw",
    [
        "dokter Hadi sudah datang",
        "Dokter Hadi hadir tadi pagi.",
        "Pak Matula yang memimpin.",
        "mau tulah itu",
    ],
)
def test_kata_yang_hanya_mirip_varian_tidak_diganti(raw: str) -> None:
    assert correct_terms(raw, GLOSARIUM_VARIAN, GlossaryConfig(threshold=90)).text == raw


@pytest.mark.parametrize(
    ("raw", "expected"),
    [
        ("Ini dokter hadirnya.", "Ini daftar hadirnya."),
        ("Nah ini notulahnya.", "Nah ini notulanya."),
        ("satu rangkuman untuk matulah rapat", "satu rangkuman untuk notula rapat"),
        ("Notulah rapat.", "Notula rapat."),
    ],
)
def test_varian_yang_cocok_persis_tetap_diganti(raw: str, expected: str) -> None:
    assert correct_terms(raw, GLOSARIUM_VARIAN, GlossaryConfig(threshold=90)).text == expected
