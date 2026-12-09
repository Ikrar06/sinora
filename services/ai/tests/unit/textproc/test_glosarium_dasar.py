"""Varian glosarium dasar di configs/default.yaml terhadap istilah Pemkot dari glosarium job."""

import pytest

from sinora_ai.config import DEFAULT_CONFIG_DIR
from sinora_ai.pipeline.clean import merged_glossary
from sinora_ai.pipeline.config import load_pipeline_config
from sinora_ai.schemas import GlossaryTerm
from sinora_ai.textproc.glossary import GlossaryConfig, correct_terms

CFG = load_pipeline_config(DEFAULT_CONFIG_DIR, environ={})
# Sebagian glosarium seeder web (GlossarySeeder) yang dikirim bersama setiap job.
JOB = [GlossaryTerm(term=t) for t in ("Brida", "Disdukcapil", "Renstra", "Bappeda")]
GLOSARIUM = merged_glossary(CFG.glossary, JOB)
AMBANG = GlossaryConfig(threshold=float(CFG.clean.glossary_fuzzy_threshold))


def koreksi(teks: str) -> str:
    return correct_terms(teks, GLOSARIUM, AMBANG).text


@pytest.mark.parametrize(
    ("raw", "expected"),
    [
        ("Data dari duk capil belum ada.", "Data dari Dukcapil belum ada."),
        ("Kantor duk capilnya tutup.", "Kantor Dukcapilnya tutup."),
        ("Dinas duk capil sudah kirim.", "Dinas Dukcapil sudah kirim."),
        ("Ditjen dukcapil pusat.", "Ditjen Dukcapil pusat."),
        ("Ke dis duk capil kemarin.", "Ke Disdukcapil kemarin."),
        ("Disdukcapil kota.", "Disdukcapil kota."),
        ("Sesuai rensra lima tahun.", "Sesuai Renstra lima tahun."),
        ("Bapeda sudah koordinasi.", "Bappeda sudah koordinasi."),
    ],
)
def test_salah_dengar_istilah_pemkot(raw: str, expected: str) -> None:
    assert koreksi(raw) == expected


@pytest.mark.parametrize(
    "raw",
    [
        "Brita acaranya sudah ditandatangani.",  # "brita" bukan varian Brida
        "Ibu Prida dari bagian umum.",  # nama orang
    ],
)
def test_varian_yang_ditolak_tidak_mengubah_teks(raw: str) -> None:
    assert koreksi(raw) == raw


def test_varian_dasar_tidak_memuat_bentuk_yang_ditolak() -> None:
    varian = {v.lower() for g in CFG.glossary for v in g.variants}
    assert varian.isdisjoint({"brita", "prida", "dukcapil"})
