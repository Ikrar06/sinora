from __future__ import annotations

import pytest

from sinora_ai.textproc.turns import Chunk, ChunkConfig, Span, Turn, build_chunks

NO_PAD = ChunkConfig(padding_ms=0)


def spans(chunk: Chunk) -> list[tuple[int, int]]:
    return [(p.start_ms, p.end_ms) for p in chunk.parts]


def test_kosong() -> None:
    res = build_chunks([], 10_000)
    assert res.chunks == ()
    assert res.dropped_turn_indices == ()


def test_satu_giliran_dengan_padding() -> None:
    res = build_chunks([Turn(1000, 3000, "A")], 10_000)
    (c,) = res.chunks
    assert c.index == 0
    assert c.speaker == "A"
    assert spans(c) == [(700, 3300)]
    assert (c.start_ms, c.end_ms, c.duration_ms) == (700, 3300, 2600)
    assert c.turn_indices == (0,)


def test_padding_tidak_melewati_batas_audio() -> None:
    res = build_chunks([Turn(100, 1900, "A")], 2000)
    assert spans(res.chunks[0]) == [(0, 2000)]


def test_gabung_giliran_berurutan_pembicara_sama() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2500, 4000, "A"), Turn(6000, 8000, "A")]
    res = build_chunks(turns, 10_000, ChunkConfig(padding_ms=0, merge_gap_ms=1000))
    assert [spans(c) for c in res.chunks] == [[(0, 4000)], [(6000, 8000)]]
    assert [c.turn_indices for c in res.chunks] == [(0, 1), (2,)]


def test_jeda_gabung_bisa_diatur() -> None:
    turns = [Turn(0, 2000, "A"), Turn(4000, 6000, "A")]
    res = build_chunks(turns, 10_000, ChunkConfig(padding_ms=0, merge_gap_ms=2000))
    assert [spans(c) for c in res.chunks] == [[(0, 6000)]]


def test_tidak_gabung_bila_diselingi_pembicara_lain() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2100, 3000, "B"), Turn(3100, 5000, "A")]
    res = build_chunks(turns, 10_000, NO_PAD)
    assert [c.speaker for c in res.chunks] == ["A", "B", "A"]


def test_urutan_masukan_acak_dan_indeks_asal() -> None:
    turns = [Turn(5000, 7000, "B"), Turn(0, 2000, "A"), Turn(2200, 4000, "A")]
    res = build_chunks(turns, 10_000, NO_PAD)
    assert [(c.speaker, c.turn_indices) for c in res.chunks] == [("A", (1, 2)), ("B", (0,))]
    assert [c.index for c in res.chunks] == [0, 1]


def test_drop_default_buang_potongan_pendek() -> None:
    # "iye" 300 ms dari B di tengah pembicaraan A: dibuang secara default (ADR-002)
    turns = [Turn(0, 3000, "A"), Turn(3100, 3400, "B"), Turn(3500, 6000, "A")]
    res = build_chunks(turns, 10_000, NO_PAD)
    assert [c.speaker for c in res.chunks] == ["A", "A"]
    assert res.dropped_turn_indices == (1,)


def test_ambang_pendek_tepat_500_dipertahankan() -> None:
    res = build_chunks([Turn(0, 500, "A"), Turn(1000, 1499, "B")], 5000, NO_PAD)
    assert [c.speaker for c in res.chunks] == ["A"]
    assert res.dropped_turn_indices == (1,)


def test_giliran_pendek_digabung_dulu_sebelum_dinilai() -> None:
    # dua potongan 300 ms berjeda kecil menjadi 800 ms, jadi tidak dibuang
    res = build_chunks([Turn(0, 300, "A"), Turn(500, 800, "A")], 5000, NO_PAD)
    assert [spans(c) for c in res.chunks] == [[(0, 800)]]


def test_merge_tempel_ke_giliran_terdekat_sebagai_bagian_terpisah() -> None:
    turns = [
        Turn(0, 3000, "A"),
        Turn(3100, 5000, "B"),
        Turn(5200, 5500, "A"),  # pendek, 2200 ms setelah A pertama
        Turn(9000, 12000, "A"),  # 3500 ms setelah potongan pendek
    ]
    cfg = ChunkConfig(padding_ms=0, short_segments="merge")
    res = build_chunks(turns, 20_000, cfg)
    first = res.chunks[0]
    assert first.speaker == "A"
    assert spans(first) == [(0, 3000), (5200, 5500)]
    assert first.turn_indices == (0, 2)
    assert first.duration_ms == 3300
    assert res.dropped_turn_indices == ()


def test_merge_seri_pilih_yang_lebih_awal() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2100, 3000, "B"), Turn(3500, 3800, "A"),
             Turn(3900, 4800, "B"), Turn(5300, 7000, "A")]  # fmt: skip
    cfg = ChunkConfig(padding_ms=0, short_segments="merge")
    res = build_chunks(turns, 10_000, cfg)
    a_chunks = [c for c in res.chunks if c.speaker == "A"]
    assert a_chunks[0].turn_indices == (0, 2)
    assert a_chunks[1].turn_indices == (4,)


def test_merge_di_luar_jarak_dibuang() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2100, 9000, "B"), Turn(9100, 9300, "A")]
    cfg = ChunkConfig(padding_ms=0, short_segments="merge", short_merge_max_gap_ms=5000)
    res = build_chunks(turns, 20_000, cfg)
    assert [c.speaker for c in res.chunks] == ["A", "B"]
    assert res.dropped_turn_indices == (2,)


def test_merge_tanpa_pasangan_pembicara_sama_dibuang() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2100, 2400, "C")]
    res = build_chunks(turns, 5000, ChunkConfig(padding_ms=0, short_segments="merge"))
    assert [c.speaker for c in res.chunks] == ["A"]
    assert res.dropped_turn_indices == (1,)


def test_merge_bagian_bertumpuk_setelah_padding_disatukan() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2100, 2300, "B"), Turn(2400, 2700, "A")]
    cfg = ChunkConfig(merge_gap_ms=0, short_segments="merge", padding_ms=300)
    res = build_chunks(turns, 10_000, cfg)
    a = next(c for c in res.chunks if c.speaker == "A")
    assert len(a.parts) == 1
    assert a.turn_indices == (0, 2)


def test_padding_dibatasi_giliran_pembicara_lain() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2050, 4000, "B")]
    cfg = ChunkConfig(padding_ms=300, max_pad_overlap_ms=100)
    res = build_chunks(turns, 10_000, cfg)
    a, b = res.chunks
    # A boleh masuk ke B paling jauh 100 ms setelah B mulai; B masuk ke A paling jauh 100 ms
    assert spans(a) == [(0, 2150)]
    assert spans(b) == [(1900, 4300)]


def test_padding_tanpa_toleransi_tumpang() -> None:
    turns = [Turn(0, 2000, "A"), Turn(2100, 4000, "B")]
    res = build_chunks(turns, 10_000, ChunkConfig(padding_ms=300, max_pad_overlap_ms=0))
    a, b = res.chunks
    assert spans(a) == [(0, 2100)]
    assert spans(b) == [(2000, 4300)]


def test_giliran_bertumpuk_pembicara_berbeda() -> None:
    # pyannote bisa mengeluarkan giliran yang bertumpuk; keduanya tetap jadi potongan sendiri
    turns = [Turn(0, 5000, "A"), Turn(4000, 7000, "B"), Turn(6500, 9000, "A")]
    res = build_chunks(turns, 10_000)
    assert [(c.speaker, c.turn_indices) for c in res.chunks] == [
        ("A", (0,)),
        ("B", (1,)),
        ("A", (2,)),
    ]
    a1, b, _ = res.chunks
    # tumpang tindih asli tidak membatasi padding
    assert spans(a1) == [(0, 5300)]
    assert spans(b) == [(3700, 7300)]


def test_giliran_pembicara_sama_bertumpuk_digabung() -> None:
    res = build_chunks([Turn(0, 4000, "A"), Turn(3000, 6000, "A")], 10_000, NO_PAD)
    assert [spans(c) for c in res.chunks] == [[(0, 6000)]]


def test_giliran_tertanam_di_dalam_giliran_lain() -> None:
    turns = [Turn(0, 10_000, "A"), Turn(3000, 4000, "B")]
    res = build_chunks(turns, 12_000, NO_PAD)
    assert [(c.speaker, spans(c)) for c in res.chunks] == [
        ("A", [(0, 10_000)]),
        ("B", [(3000, 4000)]),
    ]


def test_audio_sangat_pendek_semua_dibuang() -> None:
    res = build_chunks([Turn(0, 300, "A"), Turn(250, 400, "B")], 400)
    assert res.chunks == ()
    assert res.dropped_turn_indices == (0, 1)


def test_audio_sangat_pendek_tapi_cukup() -> None:
    res = build_chunks([Turn(0, 600, "A")], 600)
    assert spans(res.chunks[0]) == [(0, 600)]


def test_audio_durasi_nol() -> None:
    res = build_chunks([Turn(0, 1000, "A")], 0)
    assert res.chunks == ()
    assert res.dropped_turn_indices == (0,)


def test_giliran_dipotong_ke_batas_audio() -> None:
    turns = [Turn(-500, 1000, "A"), Turn(4000, 9000, "B"), Turn(6000, 7000, "C")]
    res = build_chunks(turns, 5000, NO_PAD)
    assert [(c.speaker, spans(c)) for c in res.chunks] == [
        ("A", [(0, 1000)]),
        ("B", [(4000, 5000)]),
    ]
    assert res.dropped_turn_indices == (2,)


def test_giliran_durasi_nol_dibuang() -> None:
    res = build_chunks([Turn(1000, 1000, "A"), Turn(0, 900, "B")], 5000, NO_PAD)
    assert [c.speaker for c in res.chunks] == ["B"]
    assert res.dropped_turn_indices == (0,)


def test_validasi_masukan() -> None:
    with pytest.raises(ValueError, match="end_ms"):
        build_chunks([Turn(2000, 1000, "A")], 5000)
    with pytest.raises(ValueError, match="audio_duration_ms"):
        build_chunks([], -1)


@pytest.mark.parametrize(
    "kwargs",
    [
        {"padding_ms": -1},
        {"merge_gap_ms": -1},
        {"min_duration_ms": -1},
        {"short_merge_max_gap_ms": -1},
        {"max_pad_overlap_ms": -1},
        {"short_segments": "keep"},
    ],
)
def test_validasi_konfigurasi(kwargs: dict[str, object]) -> None:
    with pytest.raises(ValueError):
        ChunkConfig(**kwargs)  # type: ignore[arg-type]


def test_turn_dan_span_durasi() -> None:
    assert Turn(100, 400, "A").duration_ms == 300
    assert Span(100, 400).duration_ms == 300


def test_rapat_realistis_tiga_pembicara() -> None:
    turns = [
        Turn(0, 4200, "SPK_A"),  # pembukaan
        Turn(4300, 4600, "SPK_B"),  # "iye"
        Turn(4700, 9000, "SPK_A"),
        Turn(9500, 15_000, "SPK_C"),
        Turn(15_200, 15_400, "SPK_A"),  # "mi"
        Turn(15_500, 21_000, "SPK_C"),
    ]
    res = build_chunks(turns, 21_000)
    assert [c.speaker for c in res.chunks] == ["SPK_A", "SPK_A", "SPK_C", "SPK_C"]
    assert res.dropped_turn_indices == (1, 4)
    # batas setiap bagian tetap di dalam audio dan terurut
    for c in res.chunks:
        assert 0 <= c.start_ms < c.end_ms <= 21_000
    assert [c.start_ms for c in res.chunks] == sorted(c.start_ms for c in res.chunks)


def test_merge_potongan_pendek_berdiri_sendiri_bisa_ditranskripsi() -> None:
    # B pendek (300 ms) tanpa giliran B lain: bawaan dibuang, `transcribe` jadi potongan sendiri
    turns = [Turn(0, 3000, "A"), Turn(4100, 4400, "B"), Turn(4500, 4600, "A")]
    base = ChunkConfig(padding_ms=0, short_segments="merge")
    dropped = build_chunks(turns, 6000, base)
    assert [c.speaker for c in dropped.chunks] == ["A"]
    assert dropped.dropped_turn_indices == (1,)
    kept = build_chunks(
        turns,
        6000,
        ChunkConfig(padding_ms=0, short_segments="merge", short_standalone="transcribe"),
    )
    assert [(c.speaker, spans(c)) for c in kept.chunks] == [
        ("A", [(0, 3000), (4500, 4600)]),  # A pendek tetap ditempel ke giliran A
        ("B", [(4100, 4400)]),
    ]
    assert kept.dropped_turn_indices == ()


def test_short_standalone_tidak_berlaku_untuk_drop_dan_nilai_salah_ditolak() -> None:
    turns = [Turn(0, 3000, "A"), Turn(4100, 4400, "B")]
    cfg = ChunkConfig(padding_ms=0, short_segments="drop", short_standalone="transcribe")
    assert [c.speaker for c in build_chunks(turns, 6000, cfg).chunks] == ["A"]
    with pytest.raises(ValueError, match="short_standalone"):
        ChunkConfig(short_standalone="simpan")  # type: ignore[arg-type]
