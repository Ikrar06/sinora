"""Recall keputusan dan tindak lanjut terhadap notula acuan (KNF-20, target >= 80%).

Alur C9.4: kandidat pasangan otomatis -> dikonfirmasi manual di lembar CSV -> recall final.
Sementara (tanpa sentence-transformers) kemiripan dihitung leksikal: rata-rata rasio
SequenceMatcher dan Dice token atas teks yang dinormalisasi. Ambang bawaan 0,5; semua
kandidat tetap wajib dikonfirmasi manusia.
"""

from __future__ import annotations

import csv
from difflib import SequenceMatcher
from pathlib import Path
from typing import Any

from .text import normalize, tokens

SECTIONS = ("keputusan", "tindak_lanjut")
CSV_FIELDS = ["ref_id", "ref_section", "ref_text", "hyp_id", "hyp_section", "hyp_text", "skor", "kandidat", "konfirmasi"]


def similarity(a: str, b: str) -> float:
    na, nb = normalize(a), normalize(b)
    if not na or not nb:
        return 0.0
    ratio = SequenceMatcher(None, na, nb).ratio()
    ta, tb = set(tokens(a)), set(tokens(b))
    dice = 2 * len(ta & tb) / (len(ta) + len(tb))
    return (ratio + dice) / 2


def match(reference: list[dict[str, Any]], hypothesis: list[dict[str, Any]], threshold: float = 0.5) -> list[dict[str, Any]]:
    """Pasangan satu-lawan-satu, rakus dari skor tertinggi. Semua butir acuan muncul di keluaran."""
    refs = [r for r in reference if r.get("section") in SECTIONS]
    hyps = [h for h in hypothesis if h.get("section") in SECTIONS]
    scores = sorted(
        ((similarity(r["text"], h["text"]), ri, hi) for ri, r in enumerate(refs) for hi, h in enumerate(hyps)),
        reverse=True,
    )
    used_r: set[int] = set()
    used_h: set[int] = set()
    pairs: dict[int, tuple[float, int]] = {}
    for score, ri, hi in scores:
        if ri in used_r or hi in used_h:
            continue
        used_r.add(ri)
        used_h.add(hi)
        pairs[ri] = (score, hi)

    rows = []
    for ri, r in enumerate(refs):
        score, hi = pairs.get(ri, (0.0, -1))
        h = hyps[hi] if hi >= 0 else {}
        rows.append({
            "ref_id": r.get("id", ""), "ref_section": r["section"], "ref_text": r["text"],
            "hyp_id": h.get("id", ""), "hyp_section": h.get("section", ""), "hyp_text": h.get("text", ""),
            "skor": round(score, 3), "kandidat": "ya" if score >= threshold else "tidak", "konfirmasi": "",
        })
    return rows


def write_csv(rows: list[dict[str, Any]], path: Path) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8-sig", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=CSV_FIELDS)
        writer.writeheader()
        writer.writerows(rows)


def read_csv(path: Path) -> list[dict[str, Any]]:
    with path.open(encoding="utf-8-sig", newline="") as f:
        return list(csv.DictReader(f))


def recall(rows: list[dict[str, Any]]) -> dict[str, float]:
    """Recall per bagian. Bila kolom `konfirmasi` sudah diisi (ya/tidak) dipakai sebagai final;
    bila belum, dipakai kolom `kandidat` dan hasilnya ditandai sementara."""
    confirmed = any(str(r.get("konfirmasi", "")).strip() for r in rows)
    col = "konfirmasi" if confirmed else "kandidat"
    out: dict[str, float] = {"final": 1.0 if confirmed else 0.0}
    for section in (*SECTIONS, "total"):
        sel = [r for r in rows if section == "total" or r["ref_section"] == section]
        hit = sum(1 for r in sel if str(r.get(col, "")).strip().lower() == "ya")
        out[f"recall_{section}"] = hit / len(sel) if sel else float("nan")
        out[f"acuan_{section}"] = float(len(sel))
    return out
