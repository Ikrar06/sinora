"""Memuat dan memvalidasi eval/manifest.yaml.

Pemakaian: python eval/scripts/manifest.py [path-manifest]
Keluar dengan kode 1 dan daftar galat jika manifest tidak valid.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path
from typing import Any

import yaml

EVAL_DIR = Path(__file__).resolve().parent.parent
DEFAULT_MANIFEST = EVAL_DIR / "manifest.yaml"

SOURCES = {"dpr", "simulasi", "mitra", "kampus", "brida"}
SPLITS = {"dev", "test"}
# Anotasi sumber ini tidak boleh di-commit karena repo publik (C9.3).
PRIVATE_SOURCES = {"mitra", "brida"}
ID_PATTERN = re.compile(r"^[a-z0-9_]+$")
TIME_PATTERN = re.compile(r"^(\d{1,2}:)?\d{1,2}:\d{2}$")


def parse_time(value: str) -> int:
    """Ubah "mm:ss" atau "hh:mm:ss" ke detik."""
    if not TIME_PATTERN.match(value):
        raise ValueError(f"format waktu tidak valid: {value!r}")
    seconds = 0
    for part in value.split(":"):
        seconds = seconds * 60 + int(part)
    return seconds


def validate(data: Any) -> list[str]:
    """Kembalikan daftar galat; kosong berarti manifest valid."""
    if not isinstance(data, dict) or not isinstance(data.get("recordings"), list):
        return ["manifest harus berisi daftar 'recordings'"]

    errors: list[str] = []
    seen: set[str] = set()
    for i, rec in enumerate(data["recordings"], start=1):
        where = f"rekaman ke-{i}"
        if not isinstance(rec, dict):
            errors.append(f"{where}: harus berupa objek")
            continue
        rid = rec.get("id")
        if not isinstance(rid, str) or not ID_PATTERN.match(rid):
            errors.append(f"{where}: id wajib, huruf kecil/angka/garis bawah")
        else:
            where = rid
            if rid in seen:
                errors.append(f"{where}: id ganda")
            seen.add(rid)

        source = rec.get("source")
        if source not in SOURCES:
            errors.append(f"{where}: source harus salah satu dari {sorted(SOURCES)}")
        if rec.get("split") not in SPLITS:
            errors.append(f"{where}: split harus dev atau test")
        if not rec.get("permission"):
            errors.append(f"{where}: permission (dasar penggunaan atau izin) wajib diisi")
        if source == "dpr" and not rec.get("url"):
            errors.append(f"{where}: url wajib untuk sumber dpr")
        if source in PRIVATE_SOURCES and rec.get("commit_annotations"):
            errors.append(f"{where}: anotasi sumber {source} tidak boleh di-commit (repo publik)")

        clip = rec.get("clip")
        if clip is not None:
            try:
                if parse_time(str(clip["start"])) >= parse_time(str(clip["end"])):
                    errors.append(f"{where}: clip.start harus sebelum clip.end")
            except (KeyError, TypeError, ValueError) as exc:
                errors.append(f"{where}: clip tidak valid ({exc})")
    return errors


def load(path: Path = DEFAULT_MANIFEST) -> list[dict[str, Any]]:
    """Muat manifest dan lempar ValueError jika tidak valid."""
    data = yaml.safe_load(path.read_text(encoding="utf-8"))
    errors = validate(data)
    if errors:
        raise ValueError("\n".join(errors))
    return list(data["recordings"])


def main(argv: list[str]) -> int:
    path = Path(argv[1]) if len(argv) > 1 else DEFAULT_MANIFEST
    try:
        recordings = load(path)
    except ValueError as exc:
        print(f"Manifest tidak valid:\n{exc}", file=sys.stderr)
        return 1
    print(f"Manifest valid: {len(recordings)} rekaman.")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
