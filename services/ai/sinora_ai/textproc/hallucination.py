"""Filter halusinasi ASR per potongan (ADR-002, syarat `short_segments: merge` jadi default).

Uji asap ADR-002: pada hening atau derau Whisper menulis "Terima kasih." dan Qwen menulis kalimat
utuh. Filter ini melengkapi gerbang VAD dan hanya memakai teks, durasi, dan (bila ada) skor dari
mesin ASR. Aturan, dari yang paling pasti:

1. **teks kosong** → buang.
2. **frasa khas halusinasi** (frasa penutup video/terjemahan: "terima kasih telah menonton",
   "subtitle oleh", "jangan lupa subscribe", ...) di mana pun → buang.
3. **skor ASR**: `no_speech_prob` > 0,6 dan `avg_logprob` < -1,0 (ambang Whisper) → buang.
4. **pengulangan**: rasio kompresi zlib > 2,4 (ambang Whisper) → buang.
5. **terlalu padat**: lebih dari 6 kata per detik → buang (kalimat utuh pada potongan pendek).
6. **potongan pendek yang berdiri sendiri** (< `short_ms`, 2 detik) yang teksnya hanya frasa
   sopan umum ("terima kasih", "baik", "iya", "oke") → buang. Frasa yang sama pada potongan
   panjang atau yang ditempel ke giliran lain dibiarkan, karena memang sering diucapkan di rapat.

Ambang perlu dikalibrasi C dengan data berlabel sebelum `merge` dijadikan default.
"""

from __future__ import annotations

import re
import zlib
from dataclasses import dataclass, field

from sinora_ai.textproc.text import normalize

DEFAULT_BLOCKLIST: tuple[str, ...] = (
    "terima kasih telah menonton",
    "terima kasih sudah menonton",
    "terima kasih untuk menonton",
    "selamat menonton",
    "jangan lupa subscribe",
    "jangan lupa like",
    "like dan subscribe",
    "like comment",
    "silakan subscribe",
    "subscribe channel",
    "subtitle oleh",
    "subtitle by",
    "terjemahan oleh",
    "diterjemahkan oleh",
    "teks oleh",
    "sampai jumpa di video",
    "thanks for watching",
    "thank you for watching",
    "amara org",
)
DEFAULT_STANDALONE_PHRASES: frozenset[str] = frozenset(
    {
        "terima kasih", "terimakasih", "terima kasih banyak", "makasih", "baik",
        "baik terima kasih", "iya", "ya", "oke", "ok", "sip", "mohon maaf", "maaf",
        "sampai jumpa", "halo", "selamat pagi", "selamat siang", "selamat sore", "selamat malam",
    }
)  # fmt: skip


@dataclass(frozen=True)
class HallucinationConfig:
    short_ms: int = 2000
    max_words_per_s: float = 6.0
    max_compression_ratio: float = 2.4
    no_speech_threshold: float = 0.6
    logprob_threshold: float = -1.0
    blocklist: tuple[str, ...] = DEFAULT_BLOCKLIST
    standalone_phrases: frozenset[str] = field(default=DEFAULT_STANDALONE_PHRASES)


@dataclass(frozen=True)
class Verdict:
    drop: bool
    reasons: tuple[str, ...]


def compression_ratio(text: str) -> float:
    raw = text.encode("utf-8")
    if not raw:
        return 0.0
    return len(raw) / len(zlib.compress(raw))


def assess_chunk(
    text: str,
    duration_ms: int,
    standalone: bool = True,
    no_speech_prob: float | None = None,
    avg_logprob: float | None = None,
    config: HallucinationConfig | None = None,
) -> Verdict:
    """Putuskan apakah teks ASR satu potongan dibuang. `standalone=False` untuk potongan pendek
    yang ditempel ke giliran lain (kebijakan `merge`) atau potongan biasa yang panjang."""
    cfg = config or HallucinationConfig()
    norm = normalize(text)
    if not norm:
        return Verdict(True, ("teks kosong",))
    reasons: list[str] = []
    padded = f" {norm} "
    for phrase in cfg.blocklist:
        if f" {normalize(phrase)} " in padded:
            reasons.append(f"frasa halusinasi: {phrase}")
            break
    if (
        no_speech_prob is not None
        and avg_logprob is not None
        and no_speech_prob > cfg.no_speech_threshold
        and avg_logprob < cfg.logprob_threshold
    ):
        reasons.append("skor ASR: kemungkinan tanpa ucapan")
    ratio = compression_ratio(norm)
    if ratio > cfg.max_compression_ratio:
        reasons.append(f"pengulangan (rasio kompresi {ratio:.2f})")
    words = len(norm.split())
    if duration_ms > 0 and words / (duration_ms / 1000) > cfg.max_words_per_s:
        reasons.append(f"terlalu padat ({words} kata dalam {duration_ms} ms)")
    if duration_ms <= 0:
        reasons.append("durasi potongan nol")
    if standalone and duration_ms < cfg.short_ms:
        stripped = re.sub(r"\b(pak|bu|ibu|bapak|semua|ya)\b", " ", norm).split()
        if " ".join(stripped) in cfg.standalone_phrases or norm in cfg.standalone_phrases:
            reasons.append("frasa umum pada potongan pendek yang berdiri sendiri")
    return Verdict(bool(reasons), tuple(reasons))
