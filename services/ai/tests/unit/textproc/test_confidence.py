from __future__ import annotations

from sinora_ai.textproc.confidence import (
    WordScore,
    low_confidence_spans,
    spans_from_json,
    spans_to_json,
)
from sinora_ai.textproc.speakers import TranscriptSegment


def _w(*pairs: tuple[str, float]) -> list[WordScore]:
    return [WordScore(t, p) for t, p in pairs]


def test_rentang_menunjuk_kata_persis_tanpa_tanda_baca() -> None:
    text = "Sistem di Kemendagri, juga kadang ditutup."
    words = _w((" Sistem", 0.9), (" di", 0.99), (" Kemendagri,", 0.41), (" juga", 0.8))
    spans = low_confidence_spans(text, words, 0.5)
    assert spans == ((10, 20, 0.41),)
    assert text[10:20] == "Kemendagri"


def test_kata_berulang_dicari_berurutan_dan_ambang_eksklusif() -> None:
    text = "dua lima dua lima"
    words = _w((" dua", 0.9), (" lima", 0.5), (" dua", 0.2), (" lima", 0.49999))
    spans = low_confidence_spans(text, words, 0.5)
    # "lima" pertama tepat di ambang (tidak ditandai); "dua" dan "lima" kedua ditandai
    assert [text[s:e] for s, e, _ in spans] == ["dua", "lima"]
    assert spans[0][0] == 9
    assert spans[1][2] == 0.5  # dibulatkan 3 angka


def test_huruf_besar_kecil_dan_kata_tidak_ditemukan() -> None:
    text = "Rapat dibuka"
    words = _w((" rapat", 0.1), (" ditutup", 0.1), (" DIBUKA", 0.3), (" .", 0.0))
    spans = low_confidence_spans(text, words, 0.5)
    assert [text[s:e] for s, e, _ in spans] == ["Rapat", "dibuka"]


def test_indeks_code_point_tetap_benar_dengan_huruf_non_ascii() -> None:
    text = "İzin ke Daéng Sallu"
    spans = low_confidence_spans(text, _w((" izin", 0.9), (" Daéng", 0.2)), 0.5)
    assert [text[s:e] for s, e, _ in spans] == ["Daéng"]


def test_skor_dijepit_0_sampai_1_dan_roundtrip_json() -> None:
    spans = low_confidence_spans("aa bb", _w((" aa", -0.1), (" bb", 0.25)), 0.5)
    assert spans == ((0, 2, 0.0), (3, 5, 0.25))
    data = spans_to_json(spans)
    assert data == [{"start": 0, "end": 2, "score": 0.0}, {"start": 3, "end": 5, "score": 0.25}]
    assert spans_from_json(data) == spans


def test_segmen_to_dict_hanya_mengirim_field_bila_dihitung() -> None:
    plain = TranscriptSegment(1, 0, 10, "SPK_1", "halo", "halo")
    assert "low_confidence" not in plain.to_dict()
    assert TranscriptSegment.from_dict(plain.to_dict()) == plain

    checked = TranscriptSegment(2, 10, 20, "SPK_1", "halo", "halo", ())
    assert checked.to_dict()["low_confidence"] == []
    marked = TranscriptSegment(3, 20, 30, None, "halo dunia", "halo dunia", ((5, 10, 0.3),))
    again = TranscriptSegment.from_dict(marked.to_dict())
    assert again == marked
    assert hash(again) == hash(marked)
