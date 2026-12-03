"""Pra-anotasi dari keluaran AI (C9.3), agar anotator mengoreksi alih-alih mengetik dari nol.

Dua langkah:

1. ``buat``: AiResult (JSON dari layanan AI) -> folder ``<anotasi>/draf/`` berisi berkas label
   Audacity (``transkrip.txt`` untuk jendela potongan, ``pembicara.txt`` dan ``topik.txt`` untuk
   seluruh rekaman), ``notula.json`` (draf notula acuan), dan ``BACA_DULU.md``.
2. ``selesai``: label yang sudah dikoreksi di Audacity -> berkas final C9.3 di ``<anotasi>/``:
   ``transcript_excerpt.json``, ``diarization.rttm``, ``topics_ref.json``, ``reference_notula.json``.

Berkas draf sengaja diberi nama lain agar ``report.py`` tidak pernah menilai AI terhadap
keluarannya sendiri. Draf hanya titik awal: setiap label wajib didengar ulang dan dikoreksi
(bias jangkar), dan laporan evaluasi mencatat bahwa acuan dibuat dari pra-anotasi.

Contoh:
    python eval/scripts/pra_anotasi.py buat --result hasil.json --out eval/annotations/sim01 \\
        --mulai 05:00 --menit 10
    # buka audio + tiga berkas label di Audacity (File > Import > Labels), koreksi, ekspor ulang
    python eval/scripts/pra_anotasi.py selesai --anotasi eval/annotations/sim01 --id sim01
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from pathlib import Path
from typing import Any

DRAF = "draf"
TRANSKRIP = "transkrip.txt"
PEMBICARA = "pembicara.txt"
TOPIK = "topik.txt"
NOTULA = "notula.json"
FINAL = ("transcript_excerpt.json", "diarization.rttm", "topics_ref.json", "reference_notula.json")

Label = tuple[float, float, str]


# ---------- waktu ----------


def parse_waktu(teks: str) -> int:
    """'MM:SS', 'HH:MM:SS', atau detik -> milidetik."""
    bagian = teks.strip().split(":")
    if not 1 <= len(bagian) <= 3 or not all(re.fullmatch(r"\d+(\.\d+)?", b) for b in bagian):
        raise ValueError(f"Waktu tidak valid: {teks!r} (pakai MM:SS, HH:MM:SS, atau detik)")
    detik = 0.0
    for b in bagian:
        detik = detik * 60 + float(b)
    return round(detik * 1000)


# ---------- label Audacity ----------


def tulis_label(path: Path, labels: list[Label]) -> None:
    baris = [f"{a:.3f}\t{b:.3f}\t{' '.join(t.split())}" for a, b, t in labels]
    path.write_text("\n".join(baris) + ("\n" if baris else ""), encoding="utf-8")


def baca_label(path: Path) -> list[Label]:
    """Format ekspor label Audacity: ``mulai<TAB>akhir<TAB>teks`` (detik). Baris spektral
    (diawali backslash) dan baris kosong dilewati."""
    out: list[Label] = []
    for no, baris in enumerate(path.read_text(encoding="utf-8-sig").splitlines(), 1):
        if not baris.strip() or baris.startswith("\\"):
            continue
        kolom = baris.split("\t")
        if len(kolom) < 2:
            raise ValueError(f"{path.name} baris {no}: harus 'mulai<TAB>akhir<TAB>teks'")
        a, b = float(kolom[0]), float(kolom[1])
        if b < a:
            raise ValueError(f"{path.name} baris {no}: akhir sebelum mulai")
        out.append((a, b, kolom[2].strip() if len(kolom) > 2 else ""))
    return sorted(out, key=lambda x: (x[0], x[1]))


# ---------- buat ----------


def buka_bungkus(data: dict[str, Any]) -> dict[str, Any]:
    """AiResult dari `result.json` apa adanya, atau dari checkpoint `stage_validate.json` di PC GPU
    (`{"stage", "output": {"result": AiResult}}`)."""
    for kunci in ("output", "result"):
        if "segments" not in data and isinstance(data.get(kunci), dict):
            data = data[kunci]
    return data


def buat(result: dict[str, Any], out: Path, mulai_ms: int, menit: float) -> Path:
    segments = sorted(result.get("segments", []), key=lambda s: s["start_ms"])
    if not segments:
        raise ValueError("AiResult tidak punya segmen.")
    akhir_ms = mulai_ms + round(menit * 60_000)
    draf = out / DRAF
    draf.mkdir(parents=True, exist_ok=True)

    jendela = [s for s in segments if s["start_ms"] >= mulai_ms and s["end_ms"] <= akhir_ms]
    if not jendela:
        raise ValueError("Tidak ada segmen utuh di jendela potongan; periksa --mulai dan --menit.")
    tulis_label(draf / TRANSKRIP, [(s["start_ms"] / 1000, s["end_ms"] / 1000, s["text_raw"]) for s in jendela])
    tulis_label(
        draf / PEMBICARA,
        [(s["start_ms"] / 1000, s["end_ms"] / 1000, s["speaker"]) for s in segments if s.get("speaker")],
    )
    tulis_label(draf / TOPIK, [(t["start_ms"] / 1000, t["end_ms"] / 1000, t["title"]) for t in result.get("topics", [])])

    notula = {
        "items": [{"id": i["id"], "section": i["section"], "text": i["text"]} for i in result.get("items", [])],
        "narrative": [p["text"] for p in sorted(result.get("narrative", []), key=lambda p: p["no"])],
    }
    (draf / NOTULA).write_text(json.dumps(notula, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    (draf / "BACA_DULU.md").write_text(
        f"""# Draf pra-anotasi (job {result.get("job_id", "-")})

Dibuat otomatis dari keluaran AI. **Ini bukan acuan.** Setiap label wajib didengar ulang dan
dikoreksi; acuan yang hanya disetujui tanpa didengar akan membuat WER dan DER tampak bagus palsu.

1. Audacity: buka audio rekaman, lalu File > Import > Labels untuk `{TRANSKRIP}`, `{PEMBICARA}`, `{TOPIK}`.
2. `{TRANSKRIP}` (jendela {mulai_ms / 1000:.0f} s sampai {akhir_ms / 1000:.0f} s): tulis ulang teks **persis**
   seperti diucapkan (kata ulang, logat, istilah). Geser batas bila perlu; segmen yang terlewat AI ditambah.
3. `{PEMBICARA}` (seluruh rekaman): perbaiki batas dan label pembicara. Nama label bebas (mis. `KETUA`),
   asal konsisten; DER mencari pasangan label terbaik.
4. `{TOPIK}` (seluruh rekaman): satu label per topik, mulai sampai akhir, judul singkat.
5. `{NOTULA}`: hapus butir yang tidak benar, tambah keputusan/tindak lanjut yang terlewat, perbaiki narasi.
6. Ekspor tiap track label kembali ke nama berkas yang sama (File > Export > Export Labels), lalu:
   `python eval/scripts/pra_anotasi.py selesai --anotasi {out.as_posix()} --id <rec_id>`

Ringkasan AI: {len(segments)} segmen, {len(jendela)} di jendela, {len(result.get("topics", []))} topik,
{len(notula["items"])} butir, {len(notula["narrative"])} paragraf.
""",
        encoding="utf-8",
    )
    return draf


# ---------- selesai ----------


def selesai(ann: Path, rec_id: str, timpa: bool = False) -> list[Path]:
    draf = ann / DRAF
    ada = [ann / f for f in FINAL if (ann / f).exists()]
    if ada and not timpa:
        raise FileExistsError("Berkas final sudah ada: " + ", ".join(p.name for p in ada) + " (pakai --timpa)")
    if not re.fullmatch(r"[A-Za-z0-9_.-]+", rec_id):
        raise ValueError("--id hanya huruf, angka, titik, garis bawah, atau tanda hubung (dipakai di RTTM).")

    transkrip = [x for x in baca_label(draf / TRANSKRIP) if x[2]]
    if not transkrip:
        raise ValueError(f"{TRANSKRIP} kosong.")
    excerpt = {
        "start_ms": round(transkrip[0][0] * 1000),
        "end_ms": round(max(b for _, b, _ in transkrip) * 1000),
        "text": " ".join(t for _, _, t in transkrip),
    }

    pembicara = baca_label(draf / PEMBICARA)
    kosong = [i for i, (_, _, t) in enumerate(pembicara, 1) if not t or " " in t]
    if kosong:
        raise ValueError(f"{PEMBICARA}: label pembicara kosong atau berspasi di urutan {kosong[:5]}")
    rttm = [
        f"SPEAKER {rec_id} 1 {a:.3f} {b - a:.3f} <NA> <NA> {t} <NA> <NA>" for a, b, t in pembicara if b > a
    ]

    topik = [
        {"start_ms": round(a * 1000), "end_ms": round(b * 1000), "title": t} for a, b, t in baca_label(draf / TOPIK)
    ]
    if not topik:
        raise ValueError(f"{TOPIK} kosong.")

    notula = json.loads((draf / NOTULA).read_text(encoding="utf-8"))
    if not isinstance(notula.get("items"), list) or not isinstance(notula.get("narrative"), list):
        raise TypeError(f"{NOTULA} harus berisi 'items' (list) dan 'narrative' (list).")

    tulis = {
        "transcript_excerpt.json": json.dumps(excerpt, ensure_ascii=False, indent=2) + "\n",
        "diarization.rttm": "\n".join(rttm) + "\n",
        "topics_ref.json": json.dumps(topik, ensure_ascii=False, indent=2) + "\n",
        "reference_notula.json": json.dumps(notula, ensure_ascii=False, indent=2) + "\n",
    }
    paths = []
    for nama, isi in tulis.items():
        (ann / nama).write_text(isi, encoding="utf-8")
        paths.append(ann / nama)
    return paths


# ---------- CLI ----------


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description="Pra-anotasi dari AiResult untuk dikoreksi di Audacity (C9.3).")
    sub = ap.add_subparsers(dest="perintah", required=True)
    b = sub.add_parser("buat", help="AiResult -> draf label Audacity")
    b.add_argument("--result", type=Path, required=True, help="AiResult JSON (GET /v1/jobs/{id}/result) atau checkpoint stage_validate.json")
    b.add_argument("--out", type=Path, required=True, help="folder anotasi, mis. eval/annotations/<id>")
    b.add_argument("--mulai", default="0", help="awal jendela transkrip (MM:SS), bawaan 0")
    b.add_argument("--menit", type=float, default=10.0, help="panjang jendela transkrip, bawaan 10")
    s = sub.add_parser("selesai", help="label terkoreksi -> berkas final C9.3")
    s.add_argument("--anotasi", type=Path, required=True)
    s.add_argument("--id", required=True, help="id rekaman di manifest (dipakai di RTTM)")
    s.add_argument("--timpa", action="store_true", help="timpa berkas final yang sudah ada")
    a = ap.parse_args(argv)

    try:
        if a.perintah == "buat":
            result = json.loads(a.result.read_text(encoding="utf-8"))
            result = buka_bungkus(result)
            draf = buat(result, a.out, parse_waktu(a.mulai), a.menit)
            print(f"Draf dibuat di {draf}. Baca {draf / 'BACA_DULU.md'} sebelum mengoreksi.")
        else:
            for p in selesai(a.anotasi, a.id, a.timpa):
                print(f"Ditulis: {p}")
    except (ValueError, TypeError, FileExistsError, FileNotFoundError, json.JSONDecodeError) as e:
        print(f"Galat: {e}", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
