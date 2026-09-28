"""Laporan evaluasi satu rekaman (C9.4) ke eval/results/<tanggal>_<config>.md.

Pemakaian:
  python eval/scripts/report.py --result hasil.json --annotations eval/annotations/<id> --config default
  python eval/scripts/report.py ... --confirmed eval/results/<id>_items.csv   # recall final setelah konfirmasi

Metrik dihitung sesuai berkas anotasi yang tersedia:
  transcript_excerpt.json -> WER/CER, diarization.rttm -> DER, topics_ref.json -> Pk/WindowDiff,
  reference_notula.json -> recall (CSV kandidat ditulis untuk dikonfirmasi manual).
"""

from __future__ import annotations

import argparse
import json
import math
import sys
from datetime import datetime
from pathlib import Path
from typing import Any
from zoneinfo import ZoneInfo

sys.path.insert(0, str(Path(__file__).resolve().parent))
from metrics import der, items, quality, seg, wer

EVAL_DIR = Path(__file__).resolve().parent.parent
WITA = ZoneInfo("Asia/Makassar")
TARGETS = {"wer": ("<= 0,20", lambda v: v <= 0.20), "recall_total": (">= 0,80", lambda v: v >= 0.80),
           "pelanggaran_bukti": ("= 0", lambda v: v == 0), "proses_per_60_menit": ("<= 20 menit", lambda v: v <= 20)}


def _load(path: Path) -> Any:
    return json.loads(path.read_text(encoding="utf-8"))


def compute(result: dict[str, Any], ann_dir: Path, rec_id: str, confirmed: Path | None, results_dir: Path) -> dict[str, dict[str, float]]:
    sections: dict[str, dict[str, float]] = {}
    if (ann_dir / "transcript_excerpt.json").exists():
        sections["Transkripsi (KNF-19)"] = wer.evaluate(result, _load(ann_dir / "transcript_excerpt.json"))
    if (ann_dir / "diarization.rttm").exists():
        sections["Diarisasi"] = der.evaluate(result, ann_dir / "diarization.rttm")
    if (ann_dir / "topics_ref.json").exists():
        sections["Segmentasi topik"] = seg.evaluate(result, _load(ann_dir / "topics_ref.json"))
    if (ann_dir / "reference_notula.json").exists():
        if confirmed is not None:
            rows = items.read_csv(confirmed)
        else:
            rows = items.match(_load(ann_dir / "reference_notula.json").get("items", []), result.get("items", []))
            items.write_csv(rows, results_dir / f"{rec_id}_items.csv")
        sections["Keputusan dan tindak lanjut (KNF-20)"] = items.recall(rows)
    sections["Bukti (KNF-21)"] = quality.evidence_stats(result)
    sections["Narasi (KNF-22, otomatis)"] = quality.narrative_stats(result)
    sections["Kinerja (KNF-13)"] = quality.performance(result)
    return sections


def _fmt(v: float) -> str:
    if isinstance(v, float) and math.isnan(v):
        return "-"
    return f"{v:.3f}".rstrip("0").rstrip(".") if not float(v).is_integer() else f"{int(v)}"


def render(sections: dict[str, dict[str, float]], rec_id: str, config: str, models: dict[str, Any]) -> str:
    lines = [f"# Laporan evaluasi {rec_id} · konfigurasi `{config}`", "",
             f"- Tanggal: {datetime.now(WITA).date().isoformat()}",
             "- Model: " + ", ".join(f"{k}={v}" for k, v in models.items()), ""]
    for title, values in sections.items():
        lines += [f"## {title}", "", "| Metrik | Nilai | Target |", "|---|---|---|"]
        for key, value in values.items():
            target, ok = TARGETS.get(key, ("", None))
            status = "" if ok is None or (isinstance(value, float) and math.isnan(value)) else (" ✅" if ok(value) else " ❌")
            lines.append(f"| {key} | {_fmt(value)} | {target}{status} |")
        lines.append("")
    if "Keputusan dan tindak lanjut (KNF-20)" in sections and not sections["Keputusan dan tindak lanjut (KNF-20)"].get("final"):
        lines.append("> Recall masih **sementara** (dari kandidat otomatis). Isi kolom `konfirmasi` (ya/tidak) di CSV, lalu jalankan ulang dengan `--confirmed`.")
    lines.append("> Penilaian manusia (rubrik 1–5, KNF-22) dan pemeriksaan halusinasi dilakukan terpisah sesuai C9.4.")
    return "\n".join(lines) + "\n"


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Laporan evaluasi SINORA (C9.4).")
    parser.add_argument("--result", type=Path, required=True, help="AiResult JSON hasil sinora-ai run")
    parser.add_argument("--annotations", type=Path, required=True, help="folder eval/annotations/<id>")
    parser.add_argument("--config", default="default", help="nama konfigurasi model")
    parser.add_argument("--confirmed", type=Path, help="CSV kandidat yang kolom konfirmasinya sudah diisi")
    parser.add_argument("--out-dir", type=Path, default=EVAL_DIR / "results")
    args = parser.parse_args(argv)

    result = _load(args.result)
    rec_id = args.annotations.name
    sections = compute(result, args.annotations, rec_id, args.confirmed, args.out_dir)
    args.out_dir.mkdir(parents=True, exist_ok=True)
    out = args.out_dir / f"{datetime.now(WITA).date().isoformat()}_{rec_id}_{args.config}.md"
    out.write_text(render(sections, rec_id, args.config, result.get("models", {})), encoding="utf-8")
    print(f"Laporan ditulis: {out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
