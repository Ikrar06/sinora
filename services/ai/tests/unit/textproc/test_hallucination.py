from __future__ import annotations

import pytest

from sinora_ai.textproc.hallucination import (
    HallucinationConfig,
    assess_chunk,
    compression_ratio,
)


@pytest.mark.parametrize(
    "text",
    [
        "Terima kasih telah menonton!",
        "Jangan lupa like dan subscribe ya",
        "Subtitle oleh tim kami",
        "Diterjemahkan oleh Amara.org",
        "Thanks for watching.",
    ],
)
def test_frasa_halusinasi_selalu_dibuang(text: str) -> None:
    v = assess_chunk(text, 20_000, standalone=False)
    assert v.drop
    assert v.reasons[0].startswith("frasa halusinasi")


def test_teks_kosong() -> None:
    assert assess_chunk("  ...  ", 1000).reasons == ("teks kosong",)


@pytest.mark.parametrize("text", ["Terima kasih.", "Baik, terima kasih, Pak.", "Selamat pagi, Bu"])
def test_frasa_sopan_pendek_dibuang_bila_sinyal_audio_lemah(text: str) -> None:
    v = assess_chunk(text, 800, standalone=True, speech_ratio=0.05)
    assert v.drop
    assert "sinyal audio lemah" in v.reasons[-1]
    assert assess_chunk(text, 800, no_speech_prob=0.9).drop


def test_frasa_umum_dibiarkan_bila_panjang_atau_ditempel() -> None:
    assert not assess_chunk("Terima kasih.", 800, standalone=False).drop
    assert not assess_chunk("Terima kasih.", 2500, standalone=True).drop


def test_ucapan_logat_pendek_yang_bermakna_tidak_dibuang() -> None:
    assert not assess_chunk("iye, sudah mi", 900).drop
    assert not assess_chunk("tawwa", 600).drop


def test_skor_asr_tanpa_ucapan() -> None:
    v = assess_chunk(
        "Ya sudah kalau begitu kita lanjut", 5000, no_speech_prob=0.9, avg_logprob=-1.5
    )
    assert v.drop
    assert v.reasons == ("skor ASR: kemungkinan tanpa ucapan",)
    assert not assess_chunk("kita lanjut", 5000, no_speech_prob=0.9, avg_logprob=-0.3).drop
    assert not assess_chunk("kita lanjut", 5000, no_speech_prob=0.2, avg_logprob=-1.5).drop


def test_pengulangan_berlebihan() -> None:
    text = "kita kita kita kita " * 20
    v = assess_chunk(text, 60_000, standalone=False)
    assert v.drop
    assert any(r.startswith("pengulangan") for r in v.reasons)
    assert compression_ratio("") == 0.0
    assert compression_ratio("anggaran verifikasi berkas") < 2.4


def test_terlalu_padat_untuk_durasi() -> None:
    text = "Rapat koordinasi verifikasi berkas inovasi daerah dilaksanakan hari ini di kantor"
    v = assess_chunk(text, 1000, standalone=False)
    assert v.drop
    assert v.reasons == ("terlalu padat (11 kata dalam 1000 ms)",)
    assert not assess_chunk(text, 4000, standalone=False).drop


def test_durasi_nol() -> None:
    assert "durasi potongan nol" in assess_chunk("iye", 0).reasons


def test_ucapan_normal_lolos() -> None:
    v = assess_chunk("Iye pak, anggarannya sudah masuk ke Brida kemarin", 4000)
    assert (v.drop, v.reasons) == (False, ())


def test_konfigurasi() -> None:
    cfg = HallucinationConfig(short_ms=500, blocklist=("halo semua",), max_words_per_s=100)
    assert not assess_chunk("Terima kasih.", 800, config=cfg).drop
    assert assess_chunk("halo semua", 5000, config=cfg).drop
    assert not assess_chunk("Terima kasih telah menonton", 5000, config=cfg).drop
