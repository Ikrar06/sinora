"""Filter halusinasi ASR per potongan (ADR-002, syarat `short_segments: merge` jadi default).

Uji asap ADR-002: pada hening atau derau Whisper menulis "Terima kasih." dan Qwen menulis kalimat
utuh. Filter ini melengkapi gerbang VAD dan memakai teks, durasi, dan (bila ada) sinyal audio:
skor mesin ASR (`no_speech_prob`, `avg_logprob`) dan rasio ucapan VAD (`speech_ratio`). Aturan:

1. **teks kosong** → buang.
2. **frasa khas halusinasi** (frasa penutup video/terjemahan: "terima kasih telah menonton",
   "subtitle oleh", "jangan lupa subscribe", ...) → buang, **hanya bila** potongan pendek
   (< `blocklist_short_ms`) atau frasa itu mencakup sebagian besar teks potongan
   (≥ `blocklist_majority`). Kalimat rapat panjang yang kebetulan memuat frasa itu dibiarkan.
3. **skor ASR**: `no_speech_prob` > 0,6 dan `avg_logprob` < -1,0 (ambang Whisper) → buang.
4. **pengulangan**: rasio kompresi zlib > 2,4 (ambang Whisper) → buang.
5. **terlalu padat**: lebih dari 6 kata per detik → buang (kalimat utuh pada potongan pendek).
6. **frasa sopan pada potongan pendek yang berdiri sendiri** (< `short_ms`, 2 detik; "terima
   kasih", "makasih", "mohon maaf", "selamat pagi", ...) → buang **hanya bila sinyal audio lemah**:
   `no_speech_prob` > `no_speech_threshold` atau `speech_ratio` < `min_speech_ratio`. Tanpa sinyal
   audio, potongan dibiarkan dan `Verdict.flags` berisi penanda untuk `warnings`. Potongan tidak
   pernah dibuang oleh aturan ini bila berada di `closing_tail` akhir rapat (10%) atau tepat
   setelah penanda penutupan ("akhiri", "tutup"). Kata persetujuan ("iya", "ya", "oke", "baik")
   tidak termasuk, karena jawaban singkat peserta adalah bukti kesepakatan.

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
# Frasa sopan yang sering dihalusinasikan pada hening. Kata persetujuan ("iya", "ya", "oke", "baik",
# "sip") sengaja tidak dimasukkan: jawaban singkat peserta adalah bukti kesepakatan (R5.6).
DEFAULT_STANDALONE_PHRASES: frozenset[str] = frozenset(
    {
        "terima kasih", "terimakasih", "terima kasih banyak", "makasih", "baik terima kasih",
        "mohon maaf", "maaf", "sampai jumpa", "halo", "selamat pagi", "selamat siang",
        "selamat sore", "selamat malam",
    }
)  # fmt: skip
DEFAULT_CLOSING_MARKERS: tuple[str, ...] = ("akhiri", "tutup", "penutup")


@dataclass(frozen=True)
class HallucinationConfig:
    short_ms: int = 2000
    max_words_per_s: float = 6.0
    max_compression_ratio: float = 2.4
    no_speech_threshold: float = 0.6
    logprob_threshold: float = -1.0
    min_speech_ratio: float = 0.2
    """Aturan 6: rasio ucapan VAD di bawah ini dianggap sinyal audio lemah."""
    closing_tail: float = 0.1
    """Aturan 6 tidak berlaku pada bagian akhir rapat sepanjang rasio ini."""
    blocklist_short_ms: int = 5000
    blocklist_majority: float = 0.5
    blocklist: tuple[str, ...] = DEFAULT_BLOCKLIST
    standalone_phrases: frozenset[str] = field(default=DEFAULT_STANDALONE_PHRASES)
    closing_markers: tuple[str, ...] = DEFAULT_CLOSING_MARKERS


@dataclass(frozen=True)
class Verdict:
    drop: bool
    reasons: tuple[str, ...]
    flags: tuple[str, ...] = ()
    """Penanda tanpa membuang (untuk `warnings`), misalnya frasa sopan tanpa sinyal audio."""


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
    speech_ratio: float | None = None,
    position_ratio: float | None = None,
    previous_text: str | None = None,
) -> Verdict:
    """Putuskan apakah teks ASR satu potongan dibuang.

    `standalone=False` untuk potongan pendek yang ditempel ke giliran lain (kebijakan `merge`) atau
    potongan biasa yang panjang. Sinyal opsional untuk aturan 6: `speech_ratio` (rasio ucapan VAD
    0..1), `position_ratio` (awal potongan / durasi rapat, 0..1), dan `previous_text` (teks potongan
    sebelumnya, untuk penanda penutupan).
    """
    cfg = config or HallucinationConfig()
    norm = normalize(text)
    if not norm:
        return Verdict(True, ("teks kosong",))
    reasons: list[str] = []
    flags: list[str] = []
    padded = f" {norm} "
    words = len(norm.split())
    for phrase in cfg.blocklist:
        pnorm = normalize(phrase)
        if f" {pnorm} " not in padded:
            continue
        majority = len(pnorm.split()) / words >= cfg.blocklist_majority
        if duration_ms < cfg.blocklist_short_ms or majority:
            reasons.append(f"frasa halusinasi: {phrase}")
        else:
            flags.append(f"frasa halusinasi di potongan panjang dibiarkan: {phrase}")
        break
    weak_score = (
        no_speech_prob is not None
        and avg_logprob is not None
        and no_speech_prob > cfg.no_speech_threshold
        and avg_logprob < cfg.logprob_threshold
    )
    if weak_score:
        reasons.append("skor ASR: kemungkinan tanpa ucapan")
    ratio = compression_ratio(norm)
    if ratio > cfg.max_compression_ratio:
        reasons.append(f"pengulangan (rasio kompresi {ratio:.2f})")
    if duration_ms > 0 and words / (duration_ms / 1000) > cfg.max_words_per_s:
        reasons.append(f"terlalu padat ({words} kata dalam {duration_ms} ms)")
    if duration_ms <= 0:
        reasons.append("durasi potongan nol")
    if standalone and duration_ms < cfg.short_ms and _polite_phrase(norm, cfg):
        reasons_or_flags = _polite_verdict(
            cfg, no_speech_prob, speech_ratio, position_ratio, previous_text
        )
        (reasons if reasons_or_flags[0] else flags).append(reasons_or_flags[1])
    return Verdict(bool(reasons), tuple(reasons), tuple(flags))


def _polite_phrase(norm: str, cfg: HallucinationConfig) -> bool:
    stripped = re.sub(r"\b(pak|bu|ibu|bapak|semua|ya)\b", " ", norm).split()
    return " ".join(stripped) in cfg.standalone_phrases or norm in cfg.standalone_phrases


def _polite_verdict(
    cfg: HallucinationConfig,
    no_speech_prob: float | None,
    speech_ratio: float | None,
    position_ratio: float | None,
    previous_text: str | None,
) -> tuple[bool, str]:
    """(buang?, alasan atau penanda) untuk aturan 6."""
    if position_ratio is not None and position_ratio >= 1 - cfg.closing_tail:
        return False, "frasa sopan di akhir rapat dibiarkan"
    if previous_text is not None:
        # Cocok juga di dalam kata: "ditutup", "mengakhiri", "penutupan".
        prev = normalize(previous_text)
        if any(normalize(m) in prev for m in cfg.closing_markers):
            return False, "frasa sopan setelah penanda penutupan dibiarkan"
    weak = (no_speech_prob is not None and no_speech_prob > cfg.no_speech_threshold) or (
        speech_ratio is not None and speech_ratio < cfg.min_speech_ratio
    )
    if weak:
        return True, "frasa sopan pada potongan pendek dengan sinyal audio lemah"
    return False, "frasa sopan pada potongan pendek tanpa sinyal audio lemah, dibiarkan"
