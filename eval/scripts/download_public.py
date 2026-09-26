"""Unduh audio sumber publik (DPR) dari manifest ke eval/data/raw/, lalu potong ke WAV mono 16 kHz.

Pemakaian:
  python eval/scripts/download_public.py --dry-run      # tampilkan rencana saja
  python eval/scripts/download_public.py [--only ID]    # butuh yt-dlp dan ffmpeg di PATH

Hanya sumber `dpr` yang diunduh; sumber lain (simulasi, mitra, brida) disalin manual
ke eval/data/raw/ oleh tim dan tidak pernah diunggah ke cloud.
"""

from __future__ import annotations

import argparse
import shutil
import subprocess
import sys
from pathlib import Path
from typing import Any

sys.path.insert(0, str(Path(__file__).resolve().parent))
from manifest import DEFAULT_MANIFEST, EVAL_DIR, load, parse_time

RAW_DIR = EVAL_DIR / "data" / "raw"


def plan(recordings: list[dict[str, Any]], only: str | None = None) -> list[dict[str, Any]]:
    """Susun langkah unduh untuk rekaman sumber publik."""
    steps = []
    for rec in recordings:
        if rec["source"] != "dpr" or (only and rec["id"] != only):
            continue
        clip = rec.get("clip")
        steps.append(
            {
                "id": rec["id"],
                "url": rec["url"],
                "download": RAW_DIR / f"{rec['id']}.src",
                "output": RAW_DIR / f"{rec['id']}.wav",
                "start_s": parse_time(str(clip["start"])) if clip else None,
                "end_s": parse_time(str(clip["end"])) if clip else None,
            }
        )
    return steps


def ffmpeg_args(step: dict[str, Any]) -> list[str]:
    """Argumen ffmpeg: potong (bila ada clip) lalu WAV PCM 16-bit mono 16 kHz."""
    args = ["ffmpeg", "-y", "-loglevel", "error"]
    if step["start_s"] is not None:
        args += ["-ss", str(step["start_s"]), "-to", str(step["end_s"])]
    args += ["-i", str(step["download"]), "-ac", "1", "-ar", "16000", "-c:a", "pcm_s16le", str(step["output"])]
    return args


def run(step: dict[str, Any]) -> None:
    RAW_DIR.mkdir(parents=True, exist_ok=True)
    if not step["download"].exists():
        subprocess.run(
            ["yt-dlp", "-f", "bestaudio", "-o", str(step["download"]), step["url"]],
            check=True,
        )
    subprocess.run(ffmpeg_args(step), check=True)


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--manifest", type=Path, default=DEFAULT_MANIFEST)
    parser.add_argument("--only", help="id rekaman tertentu")
    parser.add_argument("--dry-run", action="store_true", help="tampilkan rencana tanpa mengunduh")
    args = parser.parse_args(argv)

    steps = plan(load(args.manifest), args.only)
    if not steps:
        print("Tidak ada rekaman sumber publik yang cocok.")
        return 0
    for step in steps:
        print(f"{step['id']}: {step['url']} -> {step['output'].relative_to(EVAL_DIR)}")
    if args.dry_run:
        return 0

    missing = [tool for tool in ("yt-dlp", "ffmpeg") if shutil.which(tool) is None]
    if missing:
        print(f"Perintah tidak ditemukan: {', '.join(missing)}. Pasang terlebih dahulu.", file=sys.stderr)
        return 1
    for step in steps:
        run(step)
    return 0


if __name__ == "__main__":
    sys.exit(main())
