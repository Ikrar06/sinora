"""Validasi bukti paragraf `narrative[]` dan butir `items[]` (R5.8, tahap `validate`).

Setiap kutipan dicocokkan ke `text_raw` dan `text_clean` segmen yang dirujuk setelah normalisasi
(huruf kecil, tanda baca menjadi spasi, spasi dirapatkan):

- `exact`: kutipan adalah substring teks segmen.
- `fuzzy`: skor partial ratio ≥ `threshold` (default 85), misalnya salah ketik kecil.
- `not_found`, `segment_missing`, `empty_quote`: bukti tidak valid.

Kutipan yang lebih panjang dari teks segmen dinilai dengan ratio penuh, bukan partial ratio, agar
kutipan "iye pak, anggaran 174 juta disetujui" tidak lolos hanya karena segmennya berisi "iye".

Keputusan per blok (paragraf atau butir), sesuai enum `flag_reason` di `ai_result.schema.json`:

1. tanpa bukti valid dan semua kutipan kosong (atau tidak ada bukti) → `evidence_empty`;
2. tanpa bukti valid lainnya → `evidence_not_found`;
3. ada bukti valid tetapi teks memuat fakta yang tidak ada di segmen bukti valid →
   `new_fact_in_text` (lewat `facts.find_new_facts`);
4. selain itu tidak ditandai.
"""

from __future__ import annotations

from collections.abc import Iterable, Mapping, Sequence
from dataclasses import dataclass, field
from typing import Literal, Protocol

from sinora_ai.textproc.facts import Fact, FactConfig, find_new_facts
from sinora_ai.textproc.fuzzy import Scorer, resolve_scorer
from sinora_ai.textproc.text import normalize, tokenize

EvidenceStatus = Literal["exact", "fuzzy", "not_found", "segment_missing", "empty_quote"]
FlagReason = Literal["evidence_not_found", "evidence_empty", "new_fact_in_text"]
SegmentField = Literal["text_raw", "text_clean"]


class SegmentLike(Protocol):
    """Cocok dengan segmen `AiResult` (model pydantic, dataclass, atau objek lain)."""

    @property
    def id(self) -> int: ...
    @property
    def text_raw(self) -> str: ...
    @property
    def text_clean(self) -> str: ...


class EvidenceLike(Protocol):
    @property
    def segment_id(self) -> int: ...
    @property
    def quote(self) -> str: ...


@dataclass(frozen=True)
class Segment:
    id: int
    text_raw: str
    text_clean: str


@dataclass(frozen=True)
class Evidence:
    segment_id: int
    quote: str


@dataclass(frozen=True)
class EvidenceConfig:
    threshold: float = 85.0
    allow_fuzzy: bool = True
    """False: hanya substring persis yang diterima (misalnya untuk paragraf narasi)."""
    check_new_facts: bool = True
    facts: FactConfig = field(default_factory=FactConfig)

    def __post_init__(self) -> None:
        if not 0.0 <= self.threshold <= 100.0:
            raise ValueError("threshold harus di antara 0 dan 100")


@dataclass(frozen=True)
class EvidenceCheck:
    segment_id: int
    quote: str
    status: EvidenceStatus
    score: float
    matched_field: SegmentField | None

    @property
    def valid(self) -> bool:
        return self.status in ("exact", "fuzzy")


@dataclass(frozen=True)
class BlockValidation:
    checks: tuple[EvidenceCheck, ...]
    new_facts: tuple[Fact, ...]
    flagged: bool
    flag_reason: FlagReason | None


def index_segments(segments: Iterable[SegmentLike]) -> dict[int, SegmentLike]:
    return {s.id: s for s in segments}


def check_evidence(
    evidence: EvidenceLike,
    segments: Mapping[int, SegmentLike],
    config: EvidenceConfig | None = None,
    scorer: Scorer | None = None,
) -> EvidenceCheck:
    cfg = config or EvidenceConfig()
    sc = resolve_scorer(scorer)
    seg_id, quote = evidence.segment_id, evidence.quote
    needle = normalize(quote)
    if not needle:
        return EvidenceCheck(seg_id, quote, "empty_quote", 0.0, None)
    segment = segments.get(seg_id)
    if segment is None:
        return EvidenceCheck(seg_id, quote, "segment_missing", 0.0, None)

    best_score, best_field = 0.0, None
    fields: tuple[tuple[SegmentField, str], ...] = (
        ("text_raw", segment.text_raw),
        ("text_clean", segment.text_clean),
    )
    for name, raw in fields:
        hay = normalize(raw)
        if needle in hay:
            return EvidenceCheck(seg_id, quote, "exact", 100.0, name)
        if not cfg.allow_fuzzy or not hay:
            continue
        score = sc.partial_ratio(needle, hay) if len(needle) <= len(hay) else sc.ratio(needle, hay)
        if score > best_score:
            best_score, best_field = score, name
    best_score = round(best_score, 2)
    if cfg.allow_fuzzy and best_score >= cfg.threshold:
        return EvidenceCheck(seg_id, quote, "fuzzy", best_score, best_field)
    return EvidenceCheck(seg_id, quote, "not_found", best_score, None)


def validate_block(
    text: str,
    evidence: Sequence[EvidenceLike],
    segments: Mapping[int, SegmentLike],
    config: EvidenceConfig | None = None,
    scorer: Scorer | None = None,
) -> BlockValidation:
    """Status setiap bukti dan keputusan `flagged`/`flag_reason` untuk satu paragraf atau butir."""
    cfg = config or EvidenceConfig()
    checks = tuple(check_evidence(ev, segments, cfg, scorer) for ev in evidence)
    valid = [c for c in checks if c.valid]
    if not valid:
        empty = all(c.status == "empty_quote" for c in checks)
        return BlockValidation(
            checks, (), True, "evidence_empty" if empty else "evidence_not_found"
        )
    if not cfg.check_new_facts:
        return BlockValidation(checks, (), False, None)

    seg_ids = dict.fromkeys(c.segment_id for c in valid)
    texts = [t for sid in seg_ids for t in (segments[sid].text_raw, segments[sid].text_clean)]
    new = tuple(find_new_facts(text, texts, cfg.facts))
    if new:
        return BlockValidation(checks, new, True, "new_fact_in_text")
    return BlockValidation(checks, (), False, None)


def locate_quote(
    quote: str,
    texts: Sequence[str],
    threshold: float = 85.0,
    scorer: Scorer | None = None,
) -> str | None:
    """Potongan **persis** dari salah satu `texts` yang paling cocok dengan `quote`.

    Kutipan dari LLM sering sedikit berbeda dari transkrip (huruf besar, tanda baca, satu kata
    salah). Fungsi ini mencari rangkaian kata di teks segmen dengan kemiripan tertinggi
    (panjang ±2 kata dari kutipan) dan mengembalikan potongan teks aslinya, sehingga bukti yang
    disimpan selalu kutipan persis (B6.4). `None` bila tidak ada yang mencapai `threshold`.
    """
    sc = resolve_scorer(scorer)
    needle = normalize(quote)
    if not needle:
        return None
    n = len(needle.split())
    best: tuple[float, int, str] | None = None
    for order, text in enumerate(texts):
        toks = tokenize(text)
        for size in range(max(1, n - 2), n + 3):
            for i in range(0, len(toks) - size + 1):
                start, end = toks[i].start, toks[i + size - 1].end
                candidate = text[start:end]
                score = sc.ratio(needle, normalize(candidate))
                if best is None or (score, -order) > (best[0], -best[1]):
                    best = (score, order, candidate)
                if score >= 100.0:
                    return candidate
    if best is None or best[0] < threshold:
        return None
    return best[2]
