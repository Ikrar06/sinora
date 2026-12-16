"""Benchmark ASR lokal di PC GPU (ADR-002): faster-whisper turbo vs Qwen3-ASR, dengan dan tanpa
hotwords glosarium, serta `short_segments` drop vs merge.

Pemakaian (dari `services/ai`, venv dengan `uv sync --extra gpu`):

    uv run python scripts/bench/asr_bench.py run AUDIO... --out DIR [--ref AUDIO=REF.txt]...
        [--variants fw,fw_hot,fw_merge,qwen] [--diarization pyannote|single] [--glossary FILE]
    uv run python scripts/bench/asr_bench.py report --out DIR [--baseline fw --challenger qwen]

- `run` menormalkan audio (ffmpeg → WAV 16 kHz mono), mendiarisasi sekali per berkas (disimpan
  di `DIR/<berkas>/turns.json`), lalu untuk setiap varian memuat mesin sekali, mentranskripsi
  semua berkas lewat `pipeline.transcribe.transcribe_chunks` yang sama dengan layanan (gerbang
  energi + Silero VAD, filter halusinasi, tanpa konteks antar-potongan), mencatat waktu tahap
  ASR, RTF, dan puncak VRAM (NVML), dan menulis `DIR/<berkas>/<varian>.json`.
- `report` menghitung WER/CER terhadap pembanding (bila ada), sisipan/hapusan/ganti, istilah
  glosarium yang tepat, lalu menerapkan **aturan ganti ADR-002**: penantang menggantikan default
  bila WER ≥ 10% relatif lebih rendah **dan** waktu proses ≤ 1,5 kali default. Hasil:
  `DIR/report.md` dan `DIR/report.json`.
- Varian dengan mesin yang tidak terpasang (misalnya `qwen-asr`) dilewati dengan pesan; jalankan
  `run` lagi dari venv lain dengan `--out` yang sama, lalu `report` menggabungkan semuanya.

`DIR` harus di luar repo: audio, transkrip, dan hasil rapat tidak boleh di-commit (CLAUDE.md
aturan 7). WER/CER di sini untuk membandingkan varian di PC GPU; angka resmi T8/T9 dari `eval/`
milik C. Penyelarasan memakai difflib lalu Levenshtein persis di setiap celah, jadi nilainya
batas atas yang sangat dekat dengan Levenshtein penuh.
"""

from __future__ import annotations

import argparse
import difflib
import json
import os
import re
import shutil
import subprocess
import sys
import threading
import time
from collections.abc import Iterable, Sequence
from dataclasses import dataclass
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[4]
SERVICE_ROOT = Path(__file__).resolve().parents[2]

# Varian: mesin, kandidat konfigurasi (relatif ke configs/), dan timpaan kunci.
VARIANTS: dict[str, dict[str, Any]] = {
    "fw": {
        "desc": "faster-whisper large-v3-turbo tanpa hotwords (pembanding)",
        "overrides": {"asr": {"hotwords_from_glossary": False}},
    },
    "fw_hot": {
        "desc": "faster-whisper + hotwords glosarium (default sejak 0.3.0)",
        "overrides": {"asr": {"hotwords_from_glossary": True}},
    },
    "fw_merge": {
        "desc": "faster-whisper + short_segments merge (potongan sendiri disaring)",
        "overrides": {
            "asr": {"hotwords_from_glossary": False},
            "chunks": {"short_segments": "merge", "short_standalone": "transcribe"},
        },
    },
    "fw_hot_merge": {
        "desc": "faster-whisper + hotwords + merge",
        "overrides": {
            "asr": {"hotwords_from_glossary": True},
            "chunks": {"short_segments": "merge", "short_standalone": "transcribe"},
        },
    },
    "qwen": {
        "desc": "Qwen3-ASR-1.7B",
        "candidate": "candidates/asr_qwen3.yaml",
        "overrides": {"asr": {"hotwords_from_glossary": False}},
    },
    "qwen_merge": {
        "desc": "Qwen3-ASR-1.7B + short_segments merge",
        "candidate": "candidates/asr_qwen3.yaml",
        "overrides": {
            "asr": {"hotwords_from_glossary": False},
            "chunks": {"short_segments": "merge", "short_standalone": "transcribe"},
        },
    },
}
DEFAULT_VARIANTS = ("fw", "fw_hot", "fw_merge", "qwen")
ADR_WER_GAIN = 0.10
"""Penantang harus ≥ 10% relatif lebih rendah WER-nya (ADR-002)."""
ADR_TIME_FACTOR = 1.5
"""... dan waktu prosesnya ≤ 1,5 kali default (ADR-002)."""


# ---------- teks dan metrik (tanpa model; diuji di tests/unit/test_bench.py) ----------

_TIMESTAMP = re.compile(r"\[?\(?\b\d{1,2}:\d{2}(?::\d{2})?(?:[.,]\d+)?\b\)?\]?")
_LABEL = re.compile(r"^\s*[^\s:][^:\n]{0,40}:\s+", re.MULTILINE)
_BRACKETED = re.compile(r"\[[^\]]*\]|\([^)]*\)")
_NON_WORD = re.compile(r"[^\w\s]")


def normalize_text(text: str) -> str:
    """Huruf kecil, tanpa tanda baca, spasi tunggal (untuk WER/CER)."""
    text = _NON_WORD.sub(" ", text.casefold().replace("_", " "))
    return " ".join(text.split())


def clean_reference(text: str, keep_labels: bool = False) -> str:
    """Buang cap waktu, label pembicara di awal baris ("Pak Kabid: ..."), dan catatan dalam
    kurung dari transkrip pembanding sebelum dinormalkan."""
    text = _TIMESTAMP.sub(" ", text)
    if not keep_labels:
        text = _LABEL.sub("", text)
    text = _BRACKETED.sub(" ", text)
    return normalize_text(text)


def _levenshtein_ops(a: Sequence[str], b: Sequence[str]) -> tuple[int, int, int]:
    """(ganti, hapus, sisip) minimal untuk mengubah `a` menjadi `b` (DP penuh, celah kecil)."""
    prev = [(j, 0, 0, j) for j in range(len(b) + 1)]  # (total, sub, del, ins)
    for i in range(1, len(a) + 1):
        cur = [(i, 0, i, 0)]
        for j in range(1, len(b) + 1):
            if a[i - 1] == b[j - 1]:
                cur.append(prev[j - 1])
                continue
            sub, dele, ins = prev[j - 1], prev[j], cur[j - 1]
            best = min(
                (sub[0] + 1, sub[1] + 1, sub[2], sub[3]),
                (dele[0] + 1, dele[1], dele[2] + 1, dele[3]),
                (ins[0] + 1, ins[1], ins[2], ins[3] + 1),
            )
            cur.append(best)
        prev = cur
    _, s, d, n = prev[-1]
    return s, d, n


@dataclass
class ErrorCounts:
    ref: int = 0
    sub: int = 0
    dele: int = 0
    ins: int = 0

    @property
    def errors(self) -> int:
        return self.sub + self.dele + self.ins

    @property
    def rate(self) -> float | None:
        return self.errors / self.ref if self.ref else None

    def add(self, other: ErrorCounts) -> ErrorCounts:
        return ErrorCounts(
            self.ref + other.ref,
            self.sub + other.sub,
            self.dele + other.dele,
            self.ins + other.ins,
        )


def align_errors(ref: Sequence[str], hyp: Sequence[str], max_gap: int = 400) -> ErrorCounts:
    """Kesalahan ganti/hapus/sisip `hyp` terhadap `ref`.

    Levenshtein persis bila `len(ref) * len(hyp)` ≤ `max_gap`²; untuk rekaman panjang, blok sama
    dari difflib menjadi jangkar, blok sama yang pendek (≤ 2 token) ikut dilebur ke celah, lalu
    setiap celah dihitung dengan Levenshtein persis."""
    counts = ErrorCounts(ref=len(ref))
    if len(ref) * len(hyp) <= max_gap * max_gap:
        counts.sub, counts.dele, counts.ins = _levenshtein_ops(ref, hyp)
        return counts
    matcher = difflib.SequenceMatcher(None, list(ref), list(hyp), autojunk=False)
    anchors = [b for b in matcher.get_matching_blocks() if b.size > 2 or b.size == 0]
    i = j = 0
    for block in anchors:
        a, b = ref[i : block.a], hyp[j : block.b]
        if a or b:
            if len(a) * len(b) > max_gap * max_gap:  # celah raksasa: perkiraan tanpa DP
                common = min(len(a), len(b))
                counts.sub += common
                counts.dele += len(a) - common
                counts.ins += len(b) - common
            else:
                s, d, n = _levenshtein_ops(a, b)
                counts.sub += s
                counts.dele += d
                counts.ins += n
        i, j = block.a + block.size, block.b + block.size
    return counts


def word_errors(ref_text: str, hyp_text: str) -> ErrorCounts:
    return align_errors(normalize_text(ref_text).split(), normalize_text(hyp_text).split())


def char_errors(ref_text: str, hyp_text: str) -> ErrorCounts:
    """CER per karakter (spasi dihitung), diselaraskan per kata dulu agar cepat pada 60 menit."""
    ref_words = normalize_text(ref_text).split()
    hyp_words = normalize_text(hyp_text).split()
    counts = ErrorCounts(ref=len(" ".join(ref_words)))
    matcher = difflib.SequenceMatcher(None, ref_words, hyp_words, autojunk=False)
    for tag, i1, i2, j1, j2 in matcher.get_opcodes():
        if tag == "equal":
            continue
        a, b = " ".join(ref_words[i1:i2]), " ".join(hyp_words[j1:j2])
        part = align_errors(list(a), list(b), max_gap=2000)
        counts.sub += part.sub
        counts.dele += part.dele
        counts.ins += part.ins
    return counts


def term_hits(ref_text: str, hyp_text: str, terms: Iterable[str]) -> tuple[int, int]:
    """(istilah tepat, istilah di pembanding): per istilah min(jumlah di hyp, jumlah di ref)."""
    ref, hyp = f" {normalize_text(ref_text)} ", f" {normalize_text(hyp_text)} "
    hit = total = 0
    for term in {normalize_text(t) for t in terms if normalize_text(t)}:
        in_ref = ref.count(f" {term} ")
        total += in_ref
        hit += min(in_ref, hyp.count(f" {term} "))
    return hit, total


def adr_decision(baseline: dict[str, Any], challenger: dict[str, Any]) -> tuple[bool | None, str]:
    """Aturan ganti ADR-002 atas ringkasan varian (`wer`, `seconds`)."""
    wer_b, wer_c = baseline.get("wer"), challenger.get("wer")
    t_b, t_c = baseline.get("seconds"), challenger.get("seconds")
    if wer_b is None or wer_c is None:
        return None, "WER tidak dapat dihitung (tidak ada pembanding untuk kedua varian)"
    if not t_b or t_c is None:
        return None, "waktu proses tidak lengkap"
    gain = (wer_b - wer_c) / wer_b if wer_b else 0.0
    ratio = t_c / t_b
    ok = gain >= ADR_WER_GAIN and ratio <= ADR_TIME_FACTOR
    why = (
        f"WER {wer_c:.3f} vs {wer_b:.3f} (turun {gain * 100:.1f}% relatif, syarat ≥ "
        f"{ADR_WER_GAIN * 100:.0f}%), waktu {ratio:.2f}x default (syarat ≤ {ADR_TIME_FACTOR}x)"
    )
    return ok, ("GANTI default: " if ok else "TETAP default: ") + why


# ---------- keluaran dan laporan ----------


def check_out_dir(out: Path) -> Path:
    """Tolak direktori keluaran di dalam repo (audio dan transkrip rapat tidak boleh di-commit)."""
    resolved = out.expanduser().resolve()
    if resolved == REPO_ROOT or REPO_ROOT in resolved.parents:
        raise SystemExit(f"--out harus di luar repo ({REPO_ROOT}); contoh ~/sinora-lab/bench/asr")
    resolved.mkdir(parents=True, exist_ok=True)
    return resolved


def hypothesis_text(result: dict[str, Any]) -> str:
    segs = sorted(result.get("segments", []), key=lambda s: (s["start_ms"], s["end_ms"]))
    return " ".join(s["text"] for s in segs)


def summarize(out: Path, glossary: Sequence[str], keep_labels: bool = False) -> dict[str, Any]:
    """Ringkasan per varian dari semua `DIR/<berkas>/<varian>.json`."""
    refs: dict[str, str] = {}
    refs_file = out / "refs.json"
    if refs_file.exists():
        refs = json.loads(refs_file.read_text(encoding="utf-8"))
    rows: dict[str, dict[str, Any]] = {}
    files: dict[str, dict[str, Any]] = {}
    for path in sorted(out.glob("*/*.json")):
        if path.name == "turns.json":
            continue
        result = json.loads(path.read_text(encoding="utf-8"))
        name, stem = result["variant"], result["file"]
        row = rows.setdefault(
            name,
            {
                "variant": name,
                "desc": result.get("desc", ""),
                "files": 0,
                "audio_s": 0.0,
                "seconds": 0.0,
                "vram_peak_mib": None,
                "words": ErrorCounts(),
                "chars": ErrorCounts(),
                "terms": [0, 0],
                "segments": 0,
                "dropped": 0,
            },
        )
        row["files"] += 1
        row["audio_s"] += result["audio_s"]
        row["seconds"] += result["seconds"]
        row["segments"] += len(result.get("segments", []))
        stats = result.get("stats", {})
        row["dropped"] += stats.get("hallucination_dropped", 0) + stats.get("pieces_dropped", 0)
        if result.get("vram_peak_mib") is not None:
            row["vram_peak_mib"] = max(row["vram_peak_mib"] or 0, result["vram_peak_mib"])
        per_file: dict[str, Any] = {"seconds": result["seconds"], "rtf": result["rtf"]}
        ref_path = refs.get(stem)
        if ref_path and Path(ref_path).exists():
            ref = clean_reference(Path(ref_path).read_text(encoding="utf-8"), keep_labels)
            hyp = hypothesis_text(result)
            w, c = word_errors(ref, hyp), char_errors(ref, hyp)
            hit, total = term_hits(ref, hyp, glossary)
            row["words"] = row["words"].add(w)
            row["chars"] = row["chars"].add(c)
            row["terms"][0] += hit
            row["terms"][1] += total
            per_file |= {"wer": w.rate, "cer": c.rate, "ins": w.ins, "del": w.dele}
        files.setdefault(stem, {})[name] = per_file
    summary = []
    for row in rows.values():
        words, chars = row.pop("words"), row.pop("chars")
        row |= {
            "wer": words.rate,
            "cer": chars.rate,
            "word_sub": words.sub,
            "word_del": words.dele,
            "word_ins": words.ins,
            "rtf": row["seconds"] / row["audio_s"] if row["audio_s"] else None,
        }
        summary.append(row)
    return {"variants": summary, "files": files}


def render_report(summary: dict[str, Any], baseline: str, challengers: Sequence[str]) -> str:
    by_name = {v["variant"]: v for v in summary["variants"]}

    def fmt(x: Any, pattern: str = "{:.3f}") -> str:
        return "-" if x is None else pattern.format(x)

    lines = [
        "# Benchmark ASR lokal (ADR-002)",
        "",
        "Hasil PC GPU, di luar repo. Angka resmi T8/T9 tetap dari evaluasi C (`eval/`).",
        "",
        "| Varian | Berkas | WER | CER | Sub/Hapus/Sisip | Istilah tepat | Waktu ASR (s) | RTF "
        "| Puncak VRAM (MiB) | Teks dibuang filter |",
        "|---|---|---|---|---|---|---|---|---|---|",
    ]
    for v in sorted(summary["variants"], key=lambda v: v["variant"]):
        terms = f"{v['terms'][0]}/{v['terms'][1]}" if v["terms"][1] else "-"
        lines.append(
            f"| `{v['variant']}` {v['desc']} | {v['files']} | {fmt(v['wer'])} | {fmt(v['cer'])} "
            f"| {v['word_sub']}/{v['word_del']}/{v['word_ins']} | {terms} "
            f"| {fmt(v['seconds'], '{:.1f}')} | {fmt(v['rtf'])} "
            f"| {fmt(v['vram_peak_mib'], '{:.0f}')} | {v['dropped']} |"
        )
    lines += ["", "## Aturan ganti ADR-002", ""]
    base = by_name.get(baseline)
    for name in challengers:
        chal = by_name.get(name)
        if base is None or chal is None:
            lines.append(f"- `{name}` vs `{baseline}`: tidak ada hasil untuk salah satu varian.")
            continue
        _, why = adr_decision(base, chal)
        lines.append(f"- `{name}` vs `{baseline}`: {why}")
    lines += [
        "",
        "Varian opsi (`fw_hot`, `fw_merge`) bukan penantang mesin: layak dijadikan default bila "
        "WER tidak naik, sisipan tidak naik berarti, dan (untuk hotwords) istilah tepat naik. "
        "Keputusan final bersama C setelah benchmark pada split dev (ADR-002).",
        "",
        "## Per berkas",
        "",
    ]
    for stem, variants in sorted(summary["files"].items()):
        parts = ", ".join(
            f"`{name}` WER {fmt(r.get('wer'))} RTF {fmt(r['rtf'])}"
            for name, r in sorted(variants.items())
        )
        lines.append(f"- {stem}: {parts}")
    return "\n".join(lines) + "\n"


# ---------- menjalankan mesin (PC GPU) ----------


class VramSampler:
    """Puncak memori GPU 0 terpakai (NVML) selama blok berjalan, dikurangi nilai awal."""

    def __init__(self, interval_s: float = 0.2) -> None:
        self.interval_s = interval_s
        self.peak_mib: float | None = None
        self._stop = threading.Event()
        self._thread: threading.Thread | None = None
        self._nvml: Any = None
        self._handle: Any = None
        self._base = 0

    def _used(self) -> int:
        return int(self._nvml.nvmlDeviceGetMemoryInfo(self._handle).used)

    def __enter__(self) -> VramSampler:
        try:
            import pynvml  # type: ignore[import-not-found]

            pynvml.nvmlInit()
            self._nvml, self._handle = pynvml, pynvml.nvmlDeviceGetHandleByIndex(0)
            self._base = self._used()
        except Exception:  # tanpa GPU/NVML: VRAM dicatat "-"
            return self

        def loop() -> None:
            peak = 0
            while not self._stop.is_set():
                peak = max(peak, self._used() - self._base)
                self.peak_mib = peak / 2**20
                time.sleep(self.interval_s)

        self._thread = threading.Thread(target=loop, daemon=True)
        self._thread.start()
        return self

    def __exit__(self, *_: Any) -> None:
        self._stop.set()
        if self._thread is not None:
            self._thread.join()


def normalize_audio(src: Path, dst: Path) -> None:
    if dst.exists():
        return
    if shutil.which("ffmpeg") is None:
        raise SystemExit("ffmpeg tidak ditemukan (sudo apt install ffmpeg)")
    cmd = ["ffmpeg", "-nostdin", "-v", "error", "-y", "-i", str(src)]
    cmd += ["-ac", "1", "-ar", "16000", "-af", "loudnorm", "-c:a", "pcm_s16le", str(dst)]
    subprocess.run(cmd, check=True)


def _config(name: str) -> Any:
    from sinora_ai.config import DEFAULT_CONFIG_DIR
    from sinora_ai.pipeline.config import PipelineConfig, deep_merge, load_pipeline_config

    spec = VARIANTS[name]
    candidate = DEFAULT_CONFIG_DIR / spec["candidate"] if "candidate" in spec else None
    base = load_pipeline_config(DEFAULT_CONFIG_DIR, candidate, environ={})
    if not spec["overrides"]:
        return base
    data = deep_merge(base.model_dump(by_alias=True), spec["overrides"])
    return PipelineConfig.model_validate(data)


def _turns(wav: Path, cache: Path, mode: str, cfg: Any, speakers: tuple[int | None, ...]) -> Any:
    from sinora_ai.pipeline.audio import WavReader
    from sinora_ai.textproc.speakers import relabel_turns, speaker_labels
    from sinora_ai.textproc.turns import Turn

    if cache.exists():
        return [
            Turn(t["start_ms"], t["end_ms"], t["speaker"]) for t in json.loads(cache.read_text())
        ]
    if mode == "single":
        turns = [Turn(0, WavReader(wav).duration_ms, "SPK_1")]
    else:
        from sinora_ai import gpu
        from sinora_ai.engines.pyannote_diarizer import PyannoteDiarizer

        with gpu.loaded(lambda: PyannoteDiarizer(cfg.diarization.pipeline), "diarisasi") as d:
            raw = d.diarize(wav, speakers[0], speakers[1])
        turns = relabel_turns(raw, speaker_labels(raw))
    cache.write_text(json.dumps([t.__dict__ for t in turns]), encoding="utf-8")
    return turns


def _glossary_terms(path: Path | None) -> list[str]:
    if path is not None:
        return [ln.strip() for ln in path.read_text(encoding="utf-8").splitlines() if ln.strip()]
    from sinora_ai.config import DEFAULT_CONFIG_DIR
    from sinora_ai.pipeline.config import load_pipeline_config

    return [g.term for g in load_pipeline_config(DEFAULT_CONFIG_DIR, environ={}).glossary]


def cmd_run(args: argparse.Namespace) -> int:
    sys.path.insert(0, str(SERVICE_ROOT))
    from sinora_ai import gpu
    from sinora_ai.config import Settings
    from sinora_ai.engines.base import EngineUnavailable
    from sinora_ai.engines.factory import asr_loader, probe_loader
    from sinora_ai.pipeline.audio import WavReader
    from sinora_ai.pipeline.transcribe import hotword_text, transcribe_chunks

    out = check_out_dir(Path(args.out))
    names = [n.strip() for n in args.variants.split(",") if n.strip()]
    unknown = [n for n in names if n not in VARIANTS]
    if unknown:
        raise SystemExit(
            f"Varian tidak dikenal: {', '.join(unknown)} (pilih {', '.join(VARIANTS)})"
        )
    refs_file = out / "refs.json"
    refs = json.loads(refs_file.read_text(encoding="utf-8")) if refs_file.exists() else {}
    for item in args.ref or []:
        audio, _, ref = item.partition("=")
        refs[Path(audio).stem] = str(Path(ref).expanduser().resolve())
    refs_file.write_text(json.dumps(refs, indent=2, ensure_ascii=False), encoding="utf-8")

    terms = _glossary_terms(Path(args.glossary) if args.glossary else None)
    # Hanya `model_dir` yang dipakai pemuat ASR; rahasia layanan tidak dibutuhkan di benchmark.
    model_dir = os.environ.get("SINORA_MODEL_DIR")
    settings = Settings.model_construct(model_dir=Path(model_dir) if model_dir else None)
    base_cfg = _config("fw")
    files = []
    for src in map(Path, args.audio):
        work = out / src.stem
        work.mkdir(exist_ok=True)
        wav = work / "audio.wav"
        normalize_audio(src.expanduser(), wav)
        speakers = (args.min_speakers, args.max_speakers)
        turns = _turns(wav, work / "turns.json", args.diarization, base_cfg, speakers)
        files.append((src.stem, wav, turns))
        minutes = WavReader(wav).duration_ms / 60000
        print(f"[siap] {src.name}: {minutes:.1f} menit, {len(turns)} giliran")

    for name in names:
        cfg = _config(name)
        hotwords = hotword_text(cfg.asr.hotwords, terms) if cfg.asr.hotwords_from_glossary else None
        try:
            with gpu.loaded(asr_loader(settings, cfg), f"ASR {name}") as asr:
                probe = None if args.no_vad else probe_loader()()
                for stem, wav, turns in files:
                    reader = WavReader(wav)
                    with VramSampler() as vram:
                        start = time.perf_counter()
                        outcome = transcribe_chunks(
                            reader, turns, cfg.chunks, cfg.vad, asr, probe, hotwords
                        )
                        seconds = time.perf_counter() - start
                    audio_s = reader.duration_ms / 1000
                    result = {
                        "variant": name,
                        "desc": VARIANTS[name]["desc"],
                        "file": stem,
                        "engine": cfg.asr.engine,
                        "model": cfg.asr.model,
                        "hotwords": hotwords,
                        "chunks": cfg.chunks.model_dump(),
                        "audio_s": audio_s,
                        "seconds": round(seconds, 2),
                        "rtf": round(seconds / audio_s, 4) if audio_s else None,
                        "vram_peak_mib": None if vram.peak_mib is None else round(vram.peak_mib),
                        "stats": outcome.stats.as_dict(),
                        "segments": [
                            {
                                "start_ms": s.start_ms,
                                "end_ms": s.end_ms,
                                "speaker": s.speaker,
                                "text": s.text_raw,
                            }
                            for s in outcome.segments
                        ],
                    }
                    target = out / stem / f"{name}.json"
                    target.write_text(json.dumps(result, ensure_ascii=False, indent=1), "utf-8")
                    print(f"[{name}] {stem}: {seconds:.1f} s, RTF {result['rtf']}")
        except EngineUnavailable as exc:
            print(f"[lewati] {name}: {exc}")
    print(f"Selesai. Laporan: uv run python {Path(__file__).name} report --out {out}")
    return 0


def cmd_report(args: argparse.Namespace) -> int:
    out = check_out_dir(Path(args.out))
    if args.glossary:
        terms = _glossary_terms(Path(args.glossary))
    else:
        sys.path.insert(0, str(SERVICE_ROOT))
        terms = _glossary_terms(None)
    summary = summarize(out, terms, keep_labels=args.keep_labels)
    challengers = [c.strip() for c in args.challenger.split(",") if c.strip()]
    report = render_report(summary, args.baseline, challengers)
    (out / "report.md").write_text(report, encoding="utf-8")
    (out / "report.json").write_text(json.dumps(summary, indent=2, ensure_ascii=False), "utf-8")
    print(report)
    return 0


def parser() -> argparse.ArgumentParser:
    p = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    sub = p.add_subparsers(dest="cmd", required=True)
    run = sub.add_parser("run", help="transkripsi berkas dengan tiap varian")
    run.add_argument("audio", nargs="+", help="berkas audio (format apa pun yang dibaca ffmpeg)")
    run.add_argument("--out", required=True, help="direktori hasil di luar repo")
    run.add_argument("--ref", action="append", help="AUDIO=PEMBANDING.txt (boleh berulang)")
    run.add_argument("--variants", default=",".join(DEFAULT_VARIANTS))
    run.add_argument("--diarization", choices=["pyannote", "single"], default="pyannote")
    run.add_argument("--min-speakers", type=int, default=None)
    run.add_argument("--max-speakers", type=int, default=None)
    run.add_argument("--glossary", help="berkas istilah (satu per baris); bawaan glosarium dasar")
    run.add_argument("--no-vad", action="store_true", help="tanpa Silero VAD (gerbang energi saja)")
    run.set_defaults(func=cmd_run)
    rep = sub.add_parser("report", help="WER/CER, waktu, VRAM, dan aturan ganti ADR-002")
    rep.add_argument("--out", required=True)
    rep.add_argument("--baseline", default="fw")
    rep.add_argument("--challenger", default="qwen", help="dipisah koma, misalnya qwen,qwen_merge")
    rep.add_argument("--glossary", help="berkas istilah untuk kolom istilah tepat")
    rep.add_argument("--keep-labels", action="store_true", help="jangan buang label pembicara")
    rep.set_defaults(func=cmd_report)
    return p


def main(argv: Sequence[str] | None = None) -> int:
    args = parser().parse_args(argv)
    result: int = args.func(args)
    return result


if __name__ == "__main__":
    raise SystemExit(main())
