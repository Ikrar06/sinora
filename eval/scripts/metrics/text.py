"""Normalisasi teks untuk metrik (C9.4): huruf kecil, tanpa tanda baca, spasi tunggal."""

from __future__ import annotations

import re
import unicodedata

_PUNCT = re.compile(r"[^\w\s]", re.UNICODE)
_SPACE = re.compile(r"\s+")


def normalize(text: str) -> str:
    """Huruf kecil, tanda baca dihapus (tanda hubung menjadi spasi), spasi dirapatkan."""
    text = unicodedata.normalize("NFKC", text).lower().replace("-", " ")
    text = _PUNCT.sub(" ", text)
    return _SPACE.sub(" ", text).strip()


def tokens(text: str) -> list[str]:
    return normalize(text).split()
