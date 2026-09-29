"""Skrip benchmark ASR lokal (`scripts/bench/asr_bench.py`): metrik, aturan ganti ADR-002,
laporan, penjaga direktori keluaran, dan alur `run` dengan mesin palsu (tanpa GPU/ffmpeg)."""

from __future__ import annotations

import importlib.util
import json
import shutil
import sys
from pathlib import Path
from types import ModuleType
from typing import Any

import pytest

from tests.fakes import FakeAsr, silence_pcm, tone_pcm, write_wav

SCRIPT = Path(__file__).resolve().parents[2] / "scripts" / "bench" / "asr_bench.py"


def _load() -> ModuleType:
    spec = importlib.util.spec_from_file_location("asr_bench", SCRIPT)
    assert spec is not None and spec.loader is not None
    module = importlib.util.module_from_spec(spec)
    sys.modules["asr_bench"] = module
    spec.loader.exec_module(module)
    return module


bench = _load()


def _brute(a: list[str], b: list[str]) -> int:
    prev = list(range(len(b) + 1))
    for i in range(1, len(a) + 1):
        cur = [i]
        for j in range(1, len(b) + 1):
            cur.append(min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] != b[j - 1])))
        prev = cur
    return prev[-1]


def test_normalisasi_dan_pembersihan_pembanding() -> None:
    assert bench.normalize_text("Baik, Pak!  SPK_1 hadir.") == "baik pak spk 1 hadir"
    ref = "[00:01:02] Pak Kabid: Rapat kita mulai (batuk).\n12:30 SPK_2: Iye, Pak."
    assert bench.clean_reference(ref) == "rapat kita mulai iye pak"
    assert bench.clean_reference("Kabid: halo", keep_labels=True) == "kabid halo"


def test_wer_sama_dengan_levenshtein_penuh() -> None:
    words = ["rapat", "verifikasi", "berkas", "inovasi", "daerah", "tim", "jumat"]
    rng = __import__("random").Random(7)
    for _ in range(200):
        a = [rng.choice(words) for _ in range(rng.randint(0, 12))]
        b = [rng.choice(words) for _ in range(rng.randint(0, 12))]
        counts = bench.align_errors(a, b)
        assert counts.errors == _brute(a, b)  # potongan kecil: Levenshtein persis
        assert counts.ref == len(a)
    # rekaman panjang bergaya nyata (kosakata besar, ±10% salah): jangkar difflib hampir persis
    vocab = [f"kata{i}" for i in range(400)]
    ref = [rng.choice(vocab) for _ in range(900)]
    hyp: list[str] = []
    for w in ref:
        roll = rng.random()
        if roll < 0.04:
            continue  # hapus
        hyp.append(rng.choice(vocab) if roll < 0.08 else w)  # ganti
        if roll > 0.97:
            hyp.append(rng.choice(vocab))  # sisip
    fast, exact_long = bench.align_errors(ref, hyp, max_gap=100), _brute(ref, hyp)
    assert exact_long <= fast.errors <= exact_long * 1.02
    exact = bench.word_errors("satu dua tiga empat", "satu dua lima empat enam")
    assert (exact.sub, exact.dele, exact.ins, exact.rate) == (1, 0, 1, 0.5)
    assert bench.word_errors("", "halo").rate is None


def test_cer_dan_istilah_tepat() -> None:
    c = bench.char_errors("notulensi rapat", "dokulensi rapat")
    assert (c.sub, c.dele, c.ins) == (2, 0, 0)
    assert c.ref == len("notulensi rapat")
    hit, total = bench.term_hits(
        "sigap dan daftar hadir, SIGAP lagi", "sigap dan dokter hadir", ["SIGAP", "daftar hadir"]
    )
    assert (hit, total) == (1, 3)


@pytest.mark.parametrize(
    ("base", "chal", "expected"),
    [
        ({"wer": 0.30, "seconds": 100}, {"wer": 0.26, "seconds": 140}, True),
        ({"wer": 0.30, "seconds": 100}, {"wer": 0.28, "seconds": 100}, False),  # < 10% relatif
        ({"wer": 0.30, "seconds": 100}, {"wer": 0.20, "seconds": 160}, False),  # > 1,5x waktu
        ({"wer": None, "seconds": 100}, {"wer": 0.2, "seconds": 90}, None),
    ],
)
def test_aturan_ganti_adr002(base: dict[str, Any], chal: dict[str, Any], expected: Any) -> None:
    ok, why = bench.adr_decision(base, chal)
    assert ok is expected
    assert why


def test_direktori_keluaran_di_dalam_repo_ditolak(tmp_path: Path) -> None:
    with pytest.raises(SystemExit, match="di luar repo"):
        bench.check_out_dir(bench.REPO_ROOT / "services" / "ai" / "hasil")
    assert bench.check_out_dir(tmp_path / "bench").is_dir()


def test_semua_varian_menghasilkan_konfigurasi_valid() -> None:
    for name in bench.VARIANTS:
        cfg = bench._config(name)
        engine = "qwen3_asr" if name.startswith("qwen") else "faster_whisper"
        assert cfg.asr.engine == engine
        assert cfg.asr.hotwords_from_glossary is ("hot" in name)
        assert cfg.chunks.short_segments == ("merge" if "merge" in name else "drop")


def test_run_lalu_report_dengan_mesin_palsu(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    from sinora_ai.engines import factory

    audio = tmp_path / "rapat_uji.wav"
    write_wav(audio, tone_pcm(3000) + silence_pcm(1000) + tone_pcm(3000, freq=330))
    ref = tmp_path / "rapat_uji.txt"
    ref.write_text("SPK_1: kata1 kata2 kata3 akhir SIGAP", encoding="utf-8")
    monkeypatch.setattr(bench, "normalize_audio", lambda src, dst: shutil.copy(src, dst))
    seen: dict[str, list[Any]] = {}

    def fake_loader(settings: Any, cfg: Any) -> Any:
        asr = FakeAsr()
        seen.setdefault(cfg.asr.engine, []).append(asr)
        return lambda: asr

    monkeypatch.setattr(factory, "asr_loader", fake_loader)
    out = tmp_path / "hasil"
    code = bench.main(
        [
            "run",
            str(audio),
            "--out",
            str(out),
            "--ref",
            f"{audio}={ref}",
            "--variants",
            "fw,fw_hot",
            "--diarization",
            "single",
            "--no-vad",
        ]
    )
    assert code == 0
    fw = json.loads((out / "rapat_uji" / "fw.json").read_text())
    hot = json.loads((out / "rapat_uji" / "fw_hot.json").read_text())
    assert fw["segments"] and fw["rtf"] is not None and fw["hotwords"] is None
    assert hot["hotwords"].startswith("Brida SIGAP")
    assert seen["faster_whisper"][1].hotwords[0] == hot["hotwords"]  # dikirim ke mesin

    assert bench.main(["report", "--out", str(out), "--challenger", "fw_hot"]) == 0
    report = (out / "report.md").read_text(encoding="utf-8")
    assert "`fw_hot` vs `fw`" in report
    summary = json.loads((out / "report.json").read_text())
    rows = {v["variant"]: v for v in summary["variants"]}
    assert rows["fw"]["wer"] is not None and rows["fw"]["files"] == 1
    assert list(summary["files"]) == ["rapat_uji"]
