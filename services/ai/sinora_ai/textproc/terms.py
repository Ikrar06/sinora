"""Pemetaan istilah Inggris ke istilah dinas bahasa Indonesia setelah LLM (tahap `compose`).

Prompt sudah meminta istilah dinas, tetapi LLM tetap meloloskan sebagian ("output", "front-end",
"review"). Pemetaan ini deterministik dan hanya mengganti kata, tidak menambah fakta:

- Pencocokan utuh per kata (tanpa peduli huruf besar/kecil); bentuk berimbuhan dan berklitik
  ("di-copy", "diexport", "meng-input", "outputnya") dipetakan ke bentuk Indonesia yang sesuai.
- Istilah yang ada di glosarium rapat atau glosarium dasar (`known`) tidak diganti, begitu juga
  teks di dalam tanda kutip (kutipan langsung).
- Huruf kapital awal dipertahankan ("Output ..." → "Keluaran ...").
"""

from __future__ import annotations

import re
from collections.abc import Iterable
from dataclasses import dataclass

# (pola kata Inggris, pengganti). Urutan penting: frasa dan bentuk berimbuhan lebih dulu.
_TERMS: tuple[tuple[str, str], ...] = (
    (r"(?:di-?)copy[- ]?paste", "disalin-tempel"),
    (r"copy[- ]?paste|copas", "salin-tempel"),
    (r"copy[- ](?:text|teks)", "salin teks"),
    (r"(?:meng-?|me)copy", "menyalin"),
    (r"di-?(?:copy|kopi)", "disalin"),
    (r"copy", "salin"),
    (r"(?:meng-?|me)export", "mengekspor"),
    (r"di-?export", "diekspor"),
    (r"export", "ekspor"),
    (r"di-?import", "diimpor"),
    (r"import", "impor"),
    (r"(?:meng-?)input", "memasukkan"),
    (r"di-?input", "dimasukkan"),
    (r"input", "masukan"),
    (r"output", "keluaran"),
    (r"tampilan front[- ]?end", "tampilan antarmuka"),
    (r"front[- ]?end", "tampilan antarmuka"),
    (r"back[- ]?end", "sisi server"),
    (r"framework", "kerangka kerja"),
    (r"(?:me-?)review", "meninjau"),
    (r"di-?review", "ditinjau"),
    (r"review", "tinjauan"),
    (r"cover", "sampul"),
    (r"(?:meng-?)upload", "mengunggah"),
    (r"di-?upload", "diunggah"),
    (r"upload", "unggahan"),
    (r"(?:men-?)download", "mengunduh"),
    (r"di-?download", "diunduh"),
    (r"download", "unduhan"),
    (r"di-?testing|di-?test", "diuji"),
    (r"testing", "pengujian"),
    (r"di-?update", "diperbarui"),
    (r"update", "pembaruan"),
    (r"feedback", "umpan balik"),
    (r"deadline", "tenggat"),
    (r"meeting", "rapat"),
    (r"online", "daring"),
    (r"offline", "luring"),
    (r"database", "basis data"),
    (r"file", "berkas"),
    (r"user", "pengguna"),
    (r"password", "kata sandi"),
    (r"form", "formulir"),
)
_CLITICS = r"(?:-?(?P<clitic>nya|lah|kah))?"
_QUOTED = re.compile(r"\"[^\"]*\"|“[^”]*”")


@dataclass(frozen=True)
class TermChange:
    original: str
    replacement: str


_COMPILED: tuple[tuple[re.Pattern[str], str], ...] = tuple(
    (re.compile(rf"(?<![\w-])(?:{pattern}){_CLITICS}(?![\w-])", re.IGNORECASE), repl)
    for pattern, repl in _TERMS
)


def map_terms(text: str, known: Iterable[str] = ()) -> tuple[str, list[TermChange]]:
    """Ganti istilah Inggris dengan istilah dinas. Kembalikan teks baru dan daftar perubahan."""
    skip = {k.casefold() for k in known}
    spans = [(m.start(), m.end()) for m in _QUOTED.finditer(text)]
    changes: list[TermChange] = []

    def inside_quote(pos: int) -> bool:
        return any(a <= pos < b for a, b in spans)

    out = text
    for rx, repl in _COMPILED:

        def swap(m: re.Match[str], repl: str = repl) -> str:
            word = m.group(0)
            clitic = m.group("clitic") or ""
            bare = word[: m.start("clitic") - m.start()].rstrip("-") if clitic else word
            if bare.casefold() in skip or inside_quote(m.start()):
                return word
            new = repl + clitic
            if word[:1].isupper():
                new = new[:1].upper() + new[1:]
            changes.append(TermChange(word, new))
            return new

        out = rx.sub(swap, out)
        spans = [(m.start(), m.end()) for m in _QUOTED.finditer(out)]
    return out, changes
