from __future__ import annotations

import pytest

from sinora_ai.textproc.speakers import TranscriptSegment
from sinora_ai.textproc.windows import (
    Window,
    WindowConfig,
    build_windows,
    clip_quote,
    format_segments,
    quote_word_count,
)

MIN = 60_000


def seg(
    i: int, start: int, end: int, speaker: str | None = "SPK_1", clean: str = ""
) -> TranscriptSegment:
    return TranscriptSegment(i, start, end, speaker, f"teks mentah {i}", clean or f"Teks {i}.")


def test_tanpa_segmen() -> None:
    assert build_windows([]) == []


def test_rapat_pendek_satu_jendela() -> None:
    segs = [seg(1, 0, 30_000), seg(2, 30_000, 90_000)]
    assert build_windows(segs) == [Window(0, 0, 90_000, (1, 2))]


def test_jendela_enam_menit_tumpang_satu_menit() -> None:
    segs = [seg(i + 1, i * MIN, (i + 1) * MIN) for i in range(13)]  # 13 menit
    ws = build_windows(segs)
    assert [(w.start_ms // MIN, w.end_ms // MIN) for w in ws] == [(0, 6), (5, 11), (10, 13)]
    assert ws[0].segment_ids == (1, 2, 3, 4, 5, 6)
    # segmen menit ke-5 (id 6) ada di dua jendela
    assert ws[1].segment_ids[0] == 6
    assert ws[2].segment_ids == (11, 12, 13)


def test_segmen_melintasi_batas_masuk_kedua_jendela() -> None:
    segs = [seg(1, 0, 5 * MIN), seg(2, 5 * MIN + 30_000, 7 * MIN)]
    cfg = WindowConfig(window_ms=6 * MIN, overlap_ms=0)
    ws = build_windows(segs, cfg)
    assert [w.segment_ids for w in ws] == [(1, 2), (2,)]


def test_celah_panjang_tanpa_segmen_tidak_jadi_jendela_kosong() -> None:
    segs = [seg(1, 0, MIN), seg(2, 20 * MIN, 21 * MIN)]
    ws = build_windows(segs)
    assert all(w.segment_ids for w in ws)
    assert [w.index for w in ws] == list(range(len(ws)))
    assert ws[-1].segment_ids == (2,)


def test_masukan_tidak_urut() -> None:
    ws = build_windows([seg(2, MIN, 2 * MIN), seg(1, 0, MIN)])
    assert ws[0].segment_ids == (1, 2)


@pytest.mark.parametrize(("window", "overlap"), [(0, 0), (MIN, MIN), (MIN, -1)])
def test_validasi_konfigurasi(window: int, overlap: int) -> None:
    with pytest.raises(ValueError):
        WindowConfig(window_ms=window, overlap_ms=overlap)


def test_format_segmen() -> None:
    segs = [
        seg(1, 0, 1000, "SPK_1", "Iye pak,  anggaran\nsudah masuk."),
        seg(2, 1000, 2000, None, "  "),
    ]
    assert format_segments(segs) == (
        "[1] SPK_1: Iye pak, anggaran sudah masuk.\n[2] SPK_?: teks mentah 2"
    )
    assert format_segments(segs, use_clean=False).splitlines()[0] == "[1] SPK_1: teks mentah 1"


def test_clip_quote() -> None:
    quote = " ".join(f"kata{i}" for i in range(30))
    clipped = clip_quote(quote, 20)
    assert quote_word_count(clipped) == 20
    assert quote.startswith(clipped)
    assert clip_quote("  iye pak  ", 20) == "iye pak"
    assert clip_quote("a  b   c", 2) == "a  b"
    with pytest.raises(ValueError):
        clip_quote("x", 0)
