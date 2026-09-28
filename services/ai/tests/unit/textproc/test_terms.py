from __future__ import annotations

import pytest

from sinora_ai.textproc.terms import map_terms


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("Keluaran berupa copy paste teks.", "Keluaran berupa salin-tempel teks."),
        ("Data di-copy lalu diexport ke PDF.", "Data disalin lalu diekspor ke PDF."),
        ("Informasi acara diinput operator.", "Informasi acara dimasukkan operator."),
        ("Output-nya berupa file PDF.", "Keluarannya berupa berkas PDF."),
        ("Teknologi front-end bukan fokus.", "Teknologi tampilan antarmuka bukan fokus."),
        ("Ada review dan cover undangan.", "Ada tinjauan dan sampul undangan."),
        ("Framework dipilih setelah testing.", "Kerangka kerja dipilih setelah pengujian."),
    ],
)
def test_istilah_inggris_dipetakan(text: str, expected: str) -> None:
    assert map_terms(text)[0] == expected


def test_glosarium_kutipan_dan_kata_lain_tidak_diubah() -> None:
    assert map_terms("Modul Cover dipakai.", known=["Cover"])[0] == "Modul Cover dipakai."
    assert map_terms('Ia menyebut "export" apa adanya.')[0] == 'Ia menyebut "export" apa adanya.'
    # kata yang hanya memuat istilah sebagai bagian tidak diubah
    text = "Formulir informasi dan transformasi data."
    assert map_terms(text) == (text, [])
