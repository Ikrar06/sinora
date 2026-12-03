from __future__ import annotations

import pytest

from sinora_ai.textproc.speakers import (
    SampleConfig,
    TranscriptSegment,
    check_speaker_labels,
    relabel_turns,
    renumber_segments,
    speaker_labels,
    speaker_summaries,
)
from sinora_ai.textproc.turns import Span, Turn


def test_label_menurut_kemunculan_pertama() -> None:
    turns = [
        Turn(5000, 6000, "SPEAKER_00"),
        Turn(0, 1000, "SPEAKER_02"),
        Turn(2000, 3000, "SPEAKER_01"),
        Turn(7000, 8000, "SPEAKER_02"),
    ]
    assert speaker_labels(turns) == {
        "SPEAKER_02": "SPK_1",
        "SPEAKER_01": "SPK_2",
        "SPEAKER_00": "SPK_3",
    }


def test_label_seri_waktu_ikut_urutan_masukan() -> None:
    assert speaker_labels([Turn(0, 10, "B"), Turn(0, 10, "A")]) == {"B": "SPK_1", "A": "SPK_2"}


def test_label_kosong_dan_prefix() -> None:
    assert speaker_labels([]) == {}
    assert speaker_labels([Turn(0, 1, "X")], prefix="P") == {"X": "P1"}


def test_relabel_turns() -> None:
    turns = [Turn(0, 1000, "A"), Turn(1000, 2000, "B")]
    out = relabel_turns(turns, {"A": "SPK_1"})
    assert [t.speaker for t in out] == ["SPK_1", "B"]


def test_talk_time_tanpa_hitung_ganda() -> None:
    turns = [Turn(0, 4000, "A"), Turn(3000, 6000, "A"), Turn(10_000, 11_000, "A")]
    (a,) = speaker_summaries(turns)
    assert a.talk_time_ms == 7000


def test_sampel_wilayah_eksklusif_terpanjang_dipotong_ke_tengah() -> None:
    turns = [
        Turn(0, 20_000, "A"),
        Turn(2000, 4000, "B"),  # memotong A menjadi 0-2000 dan 4000-20000
        Turn(30_000, 34_000, "B"),
    ]
    a, b = speaker_summaries(turns)
    assert a.label == "A"
    assert a.sample == Span(9500, 14_500)  # tengah dari 4000-20000, lebar 5000
    assert a.sample_exclusive is True
    assert b.sample == Span(30_000, 34_000)
    assert b.talk_time_ms == 6000


def test_sampel_jatuh_ke_wilayah_bertumpuk_bila_eksklusif_terlalu_pendek() -> None:
    turns = [Turn(0, 10_000, "A"), Turn(1000, 9500, "B")]
    a, b = speaker_summaries(turns)
    # B selalu bertumpuk dengan A
    assert b.sample == Span(2750, 7750)
    assert b.sample_exclusive is False
    # A punya wilayah eksklusif 0-1000 dan 9500-10000, keduanya < 3 detik
    assert a.sample == Span(2500, 7500)
    assert a.sample_exclusive is False


def test_sampel_pendek_tetap_dipakai_bila_hanya_itu() -> None:
    (a,) = speaker_summaries([Turn(0, 1200, "A")])
    assert a.sample == Span(0, 1200)
    assert a.sample_exclusive is True


def test_sampel_seri_pilih_yang_lebih_awal() -> None:
    (a,) = speaker_summaries([Turn(10_000, 14_000, "A"), Turn(0, 4000, "A")])
    assert a.sample == Span(0, 4000)


def test_konfigurasi_sampel() -> None:
    (a,) = speaker_summaries([Turn(0, 10_000, "A")], SampleConfig(min_ms=1000, max_ms=2000))
    assert a.sample == Span(4000, 6000)
    with pytest.raises(ValueError):
        SampleConfig(min_ms=0)
    with pytest.raises(ValueError):
        SampleConfig(min_ms=5000, max_ms=3000)


def test_giliran_durasi_nol_diabaikan() -> None:
    out = speaker_summaries([Turn(0, 0, "A"), Turn(100, 2000, "B")])
    assert [s.label for s in out] == ["B"]


def test_urutan_ringkasan_ikut_kemunculan() -> None:
    turns = [Turn(5000, 9000, "X"), Turn(0, 4000, "Y")]
    assert [s.label for s in speaker_summaries(turns)] == ["Y", "X"]


def seg(i: int, start: int, end: int) -> TranscriptSegment:
    return TranscriptSegment(i, start, end, "SPK_1", f"teks {i}", f"Teks {i}.")


def test_renumber_urut_waktu_dan_peta_id() -> None:
    segs = [seg(7, 3000, 4000), seg(3, 0, 1000), seg(5, 1000, 2000)]
    out, id_map = renumber_segments(segs)
    assert [(s.id, s.start_ms) for s in out] == [(1, 0), (2, 1000), (3, 3000)]
    assert [s.text_raw for s in out] == ["teks 3", "teks 5", "teks 7"]
    assert id_map == {3: 1, 5: 2, 7: 3}


def test_renumber_setelah_pemecahan_id_ganda() -> None:
    # segmen 2 dipecah menjadi dua bagian yang sama-sama berid 2
    segs = [seg(1, 0, 1000), seg(2, 1000, 1500), seg(2, 1500, 2000)]
    out, id_map = renumber_segments(segs)
    assert [s.id for s in out] == [1, 2, 3]
    assert id_map == {1: 1, 2: 2}


def test_renumber_kosong() -> None:
    assert renumber_segments([]) == ([], {})


KNOWN = {"SPK_1", "SPK_2"}


@pytest.mark.parametrize(
    ("teks", "hasil"),
    [
        (
            "SPK_n: Pemerintah mengusulkan penghapusan DIM 437.",
            "Pemerintah mengusulkan penghapusan DIM 437.",
        ),
        ("SPK_?: pemerintah setuju.", "Pemerintah setuju."),
        ("  SPK_9 : Rapat ditutup.", "Rapat ditutup."),
    ],
)
def test_awalan_label_asing_dibuang(teks: str, hasil: str) -> None:
    check = check_speaker_labels(teks, KNOWN)
    assert check.text == hasil
    assert check.unknown == ()


def test_label_sah_dibiarkan() -> None:
    teks = "SPK_1: Pimpinan membuka rapat, lalu SPK_2 menanggapi."
    assert check_speaker_labels(teks, KNOWN) == check_speaker_labels(teks, KNOWN)
    assert check_speaker_labels(teks, KNOWN).text == teks
    assert check_speaker_labels(teks, KNOWN).unknown == ()


def test_label_asing_di_tengah_dilaporkan_tanpa_mengubah_teks() -> None:
    teks = "Menanggapi hal itu, SPK_n dan SPK_7 menyampaikan keberatan, SPK_n menambahkan."
    check = check_speaker_labels(teks, KNOWN)
    assert check.text == teks
    assert check.unknown == ("SPK_n", "SPK_7")


def test_teks_tanpa_label_tidak_berubah() -> None:
    check = check_speaker_labels("Forum sepakat dengan reposisi.", KNOWN)
    assert check.text == "Forum sepakat dengan reposisi."
    assert check.unknown == ()
