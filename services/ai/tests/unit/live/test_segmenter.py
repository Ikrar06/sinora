from __future__ import annotations

import math
from array import array

import pytest

from sinora_ai.live.segmenter import (
    EnergyDetector,
    LiveConfig,
    LiveSegmenter,
    TranscriptMessage,
    rms_dbfs,
)
from tests.conftest import validate_contract

FRAME_MS = 250


def tone(ms: int = FRAME_MS, amplitude: int = 8000) -> bytes:
    n = ms * 16
    return array(
        "h", (int(amplitude * math.sin(2 * math.pi * 440 * i / 16000)) for i in range(n))
    ).tobytes()


def silence(ms: int = FRAME_MS) -> bytes:
    return bytes(ms * 32)


class FakeAsr:
    """Setiap 250 ms ucapan menjadi satu kata; mencatat panjang buffer yang diminta."""

    def __init__(self, words: list[str] | None = None) -> None:
        self.words = words or [f"kata{i}" for i in range(1, 200)]
        self.calls: list[int] = []

    def transcribe(self, pcm: bytes) -> str:
        self.calls.append(len(pcm))
        n = len(pcm) // (FRAME_MS * 32)
        return " ".join(self.words[:n])


def run(seg: LiveSegmenter, frames: list[bytes]) -> list[TranscriptMessage]:
    out: list[TranscriptMessage] = []
    for f in frames:
        out += seg.feed(f)
    return out


def test_rms_dan_detektor_energi() -> None:
    assert rms_dbfs(silence()) == -math.inf
    assert rms_dbfs(b"") == -math.inf
    assert -20 < rms_dbfs(tone()) < -10
    det = EnergyDetector()
    assert det.is_speech(tone())
    assert not det.is_speech(silence())
    assert not det.is_speech(tone(amplitude=50))


def test_hening_saja_tidak_memanggil_asr() -> None:
    asr = FakeAsr()
    seg = LiveSegmenter(asr)
    assert run(seg, [silence()] * 20) == []
    assert seg.stop() == []
    assert asr.calls == []
    assert seg.now_ms == 5000


def test_partial_tiap_detik_lalu_final_saat_hening() -> None:
    seg = LiveSegmenter(FakeAsr())
    msgs = run(seg, [silence()] * 2 + [tone()] * 10 + [silence()] * 3)
    assert [m["type"] for m in msgs] == ["partial", "partial", "final"]
    partial1, partial2, final = msgs
    assert partial1 == {
        "type": "partial",
        "text": "kata1 kata2 kata3 kata4",
        "start_ms": 500,
        "end_ms": 1500,
    }
    assert partial2["end_ms"] == 2500
    # hening 750 ms ≥ 700 ms; akhir final = akhir ucapan, bukan akhir hening
    assert final == {
        "type": "final",
        "text": " ".join(f"kata{i}" for i in range(1, 11)),
        "start_ms": 500,
        "end_ms": 3000,
    }
    for m in msgs:
        validate_contract(m, "live_messages.schema.json")


def test_hening_singkat_di_tengah_ucapan_tidak_memutus() -> None:
    seg = LiveSegmenter(FakeAsr())
    msgs = run(seg, [tone()] * 4 + [silence()] * 2 + [tone()] * 4 + [silence()] * 3)
    finals = [m for m in msgs if m["type"] == "final"]
    assert len(finals) == 1
    assert (finals[0]["start_ms"], finals[0]["end_ms"]) == (0, 2500)


def test_partial_yang_sama_tidak_dikirim_ulang() -> None:
    # ASR selalu mengembalikan "iye" berapa pun panjang buffernya
    seg = LiveSegmenter(
        FakeAsr(words=["iye"] + [""] * 200), config=LiveConfig(partial_interval_ms=250)
    )
    msgs = run(seg, [tone()] * 6)
    assert [m["text"] for m in msgs] == ["iye"]


def test_ucapan_panjang_dipaksa_final() -> None:
    seg = LiveSegmenter(
        FakeAsr(), config=LiveConfig(max_utterance_ms=3000, partial_interval_ms=10_000)
    )
    msgs = run(seg, [tone()] * 28)  # 7 detik ucapan tanpa jeda
    finals = [m for m in msgs if m["type"] == "final"]
    assert [(m["start_ms"], m["end_ms"]) for m in finals] == [(0, 3000), (3000, 6000)]
    (tail,) = seg.stop()
    assert (tail["start_ms"], tail["end_ms"]) == (6000, 7000)


def test_stop_mengirim_final_untuk_ucapan_terbuka() -> None:
    seg = LiveSegmenter(FakeAsr())
    run(seg, [tone()] * 3 + [silence()])
    (final,) = seg.stop()
    assert final == {"type": "final", "text": "kata1 kata2 kata3", "start_ms": 0, "end_ms": 750}
    assert seg.stop() == []


def test_ucapan_terlalu_pendek_dan_teks_kosong_tidak_dikirim() -> None:
    seg = LiveSegmenter(FakeAsr(), config=LiveConfig(min_utterance_ms=500))
    assert run(seg, [tone(), silence(), silence(), silence()]) == []
    seg2 = LiveSegmenter(FakeAsr(words=[""] * 10))
    assert run(seg2, [tone()] * 2 + [silence()] * 3) == []


def test_halusinasi_final_dibuang() -> None:
    seg = LiveSegmenter(FakeAsr(words=["Terima kasih telah menonton"] * 10))
    msgs = run(seg, [tone()] * 3 + [silence()] * 3)
    assert [m["type"] for m in msgs] == []
    seg2 = LiveSegmenter(
        FakeAsr(words=["Terima kasih telah menonton"] * 10),
        config=LiveConfig(filter_hallucinations=False, partial_interval_ms=10_000),
    )
    assert [m["type"] for m in run(seg2, [tone()] * 3 + [silence()] * 3)] == ["final"]


def test_frame_tidak_sah() -> None:
    seg = LiveSegmenter(FakeAsr())
    with pytest.raises(ValueError):
        seg.feed(b"\x00")
    assert seg.feed(b"") == []
    assert seg.feed(b"\x00" * 16) == []  # < 1 ms


@pytest.mark.parametrize(
    "kwargs",
    [
        {"partial_interval_ms": 0},
        {"final_silence_ms": 0},
        {"max_utterance_ms": -1},
        {"min_utterance_ms": -1},
    ],
)
def test_validasi_konfigurasi(kwargs: dict[str, int]) -> None:
    with pytest.raises(ValueError):
        LiveConfig(**kwargs)  # type: ignore[arg-type]
