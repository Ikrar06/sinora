"""Perakitan dan pemeriksaan `narrative[]` (R5.7 `compose`, R5.8 `validate`).

- `assemble_narrative`: gabungkan paragraf hasil per topik, urutkan kronologis menurut segmen bukti
  paling awal (paragraf tanpa bukti mengikuti paragraf sebelumnya di bagiannya), nomori 1..n, dan
  buang `item_ids` yang tidak ada di `items[]` (dicatat di `warnings`).
- `find_opening` / `find_closing`: segmen pembukaan atau penutupan yang benar-benar terekam
  (ungkapan seperti "kita buka rapat", "rapat kita tutup"). Paragraf "Rapat dibuka ..." dan
  "Rapat ditutup ..." hanya boleh ada bila segmen ini ditemukan.
- `check_narrative`: masalah struktur untuk tahap `validate`: nomor tidak berurutan dari 1, tidak
  kronologis, `item_ids` tidak valid, atau paragraf pembuka/penutup tanpa rekaman.
"""

from __future__ import annotations

import re
from collections.abc import Collection, Mapping, Sequence
from dataclasses import dataclass, replace
from itertools import pairwise
from typing import Protocol

from sinora_ai.textproc.evidence import Evidence
from sinora_ai.textproc.merge import first_evidence_ms
from sinora_ai.textproc.text import normalize

OPENING_PATTERNS: tuple[str, ...] = (
    r"\bbuka (?:saja )?(?:rapat|pertemuan|acara)",
    r"\bmembuka (?:rapat|pertemuan|acara)",
    r"\b(?:rapat|pertemuan|acara) (?:ini )?(?:kita |saya )?(?:buka|dibuka|mulai|dimulai)\b",
    r"\bkita mulai (?:saja )?(?:rapat|pertemuan|acara)",
    r"\bassalamu ?alaikum\b",
    r"\bbismillah",
)
CLOSING_PATTERNS: tuple[str, ...] = (
    r"\btutup (?:saja )?(?:rapat|pertemuan|acara)",
    r"\bmenutup (?:rapat|pertemuan|acara)",
    r"\b(?:rapat|pertemuan|acara) (?:ini )?(?:kita |saya )?"
    r"(?:tutup|ditutup|selesai|akhiri|diakhiri)\b",
    r"\bkita (?:akhiri|cukupkan)\b",
    r"\bwassalamu ?alaikum\b",
    r"\bterima kasih atas (?:kehadiran|perhatian)",
)
_OPEN_RE = re.compile("|".join(OPENING_PATTERNS))
_CLOSE_RE = re.compile("|".join(CLOSING_PATTERNS))
_OPENING_TEXT_RE = re.compile(r"^\s*rapat\s+dibuka\b", re.IGNORECASE)
_CLOSING_TEXT_RE = re.compile(r"^\s*rapat\s+ditutup\b", re.IGNORECASE)


class SegmentForNarrative(Protocol):
    @property
    def id(self) -> int: ...
    @property
    def start_ms(self) -> int: ...
    @property
    def end_ms(self) -> int: ...
    @property
    def text_raw(self) -> str: ...
    @property
    def text_clean(self) -> str: ...


@dataclass(frozen=True)
class Paragraph:
    text: str
    evidence: tuple[Evidence, ...] = ()
    item_ids: tuple[str, ...] = ()
    no: int = 0
    review: str | None = None
    """Catatan pemeriksa konsistensi (bertentangan/ragu); `validate` menandai paragraf ini."""


@dataclass(frozen=True)
class AssembledNarrative:
    paragraphs: tuple[Paragraph, ...]
    warnings: tuple[str, ...]


def assemble_narrative(
    parts: Sequence[Sequence[Paragraph]],
    segment_starts: Mapping[int, int],
    valid_item_ids: Collection[str],
) -> AssembledNarrative:
    keyed: list[tuple[tuple[int, int, int], Paragraph]] = []
    order = 0
    for part in parts:
        last_t: int | None = None
        for para in part:
            t = first_evidence_ms(para.evidence, segment_starts)
            if t is None:
                t = last_t
            last_t = t
            key = (0, t, order) if t is not None else (1, 0, order)
            keyed.append((key, para))
            order += 1

    warnings: list[str] = []
    out: list[Paragraph] = []
    for no, (_, para) in enumerate(sorted(keyed, key=lambda kp: kp[0]), start=1):
        valid = tuple(i for i in dict.fromkeys(para.item_ids) if i in valid_item_ids)
        dropped = [i for i in para.item_ids if i not in valid_item_ids]
        if dropped:
            warnings.append(f"paragraf {no}: item_ids tidak dikenal dibuang: {', '.join(dropped)}")
        out.append(replace(para, no=no, item_ids=valid))
    return AssembledNarrative(tuple(out), tuple(warnings))


def find_opening(
    segments: Sequence[SegmentForNarrative], within_ms: int = 8 * 60_000
) -> int | None:
    """Id segmen pembukaan pertama dalam `within_ms` sejak segmen pertama, atau None."""
    if not segments:
        return None
    ordered = sorted(segments, key=lambda s: (s.start_ms, s.id))
    limit = ordered[0].start_ms + within_ms
    for s in ordered:
        if s.start_ms > limit:
            break
        if _matches(_OPEN_RE, s):
            return s.id
    return None


def find_closing(
    segments: Sequence[SegmentForNarrative], within_ms: int = 5 * 60_000
) -> int | None:
    """Id segmen penutupan terakhir dalam `within_ms` sebelum akhir rekaman, atau None."""
    if not segments:
        return None
    ordered = sorted(segments, key=lambda s: (s.start_ms, s.id))
    limit = max(s.end_ms for s in ordered) - within_ms
    for s in reversed(ordered):
        if s.end_ms < limit:
            break
        if _matches(_CLOSE_RE, s):
            return s.id
    return None


def _matches(pattern: re.Pattern[str], s: SegmentForNarrative) -> bool:
    return bool(pattern.search(normalize(s.text_raw)) or pattern.search(normalize(s.text_clean)))


def check_narrative(
    paragraphs: Sequence[Paragraph],
    segment_starts: Mapping[int, int],
    valid_item_ids: Collection[str],
    opening_segment: int | None = None,
    closing_segment: int | None = None,
) -> list[str]:
    """Daftar masalah struktur (kosong berarti lolos)."""
    problems: list[str] = []
    nos = [p.no for p in paragraphs]
    if nos != list(range(1, len(paragraphs) + 1)):
        problems.append(f"nomor paragraf harus berurutan mulai 1, didapat {nos}")
    times = [first_evidence_ms(p.evidence, segment_starts) for p in paragraphs]
    known = [(p.no, t) for p, t in zip(paragraphs, times, strict=True) if t is not None]
    for (no_a, ta), (no_b, tb) in pairwise(known):
        if tb < ta:
            problems.append(f"paragraf {no_b} lebih awal dari paragraf {no_a} (tidak kronologis)")
    for p in paragraphs:
        bad = [i for i in p.item_ids if i not in valid_item_ids]
        if bad:
            problems.append(f"paragraf {p.no}: item_ids tidak valid {bad}")
        if _OPENING_TEXT_RE.match(p.text) and opening_segment is None:
            problems.append(f"paragraf {p.no}: pembukaan rapat tidak terekam")
        if _CLOSING_TEXT_RE.match(p.text) and closing_segment is None:
            problems.append(f"paragraf {p.no}: penutupan rapat tidak terekam")
    return problems
