"""Normalisasi dan tokenisasi teks bersama untuk modul `textproc`."""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass

# Kata: huruf/angka, boleh bersambung tanda hubung atau apostrof di tengah ("kerja-kerja", "di'a").
WORD_RE = re.compile(r"[^\W_]+(?:[-'\u2019][^\W_]+)*")
_NON_WORD_RE = re.compile(r"[\W_]+")


@dataclass(frozen=True)
class Token:
    text: str
    start: int
    end: int


def normalize(text: str) -> str:
    """Huruf kecil, NFKC, tanda baca menjadi spasi, spasi dirapatkan."""
    folded = unicodedata.normalize("NFKC", text).casefold()
    return _NON_WORD_RE.sub(" ", folded).strip()


def tokenize(text: str) -> list[Token]:
    """Kata beserta posisi karakter di teks asli."""
    return [Token(m.group(), m.start(), m.end()) for m in WORD_RE.finditer(text)]
