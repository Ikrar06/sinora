"""Tahap `clean` (R5.4, KF-13): `text_raw` → `text_clean`.

1. Aturan `textproc.clean_text`: buang pengisi, satukan pengulangan, buang partikel logat di
   akhir klausa, lalu koreksi istilah glosarium dari `POST /v1/jobs` (ambang
   `clean.glossary_fuzzy_threshold`). Tanpa model; selalu berjalan.
2. Opsional (`clean.llm`, mati bawaan, dan LLM nyata): perapian ejaan per blok segmen dengan prompt
   `clean_v1`. Hasil LLM untuk satu segmen **ditolak** (kembali ke hasil aturan) bila memuat
   angka, tanggal, jam, atau nama yang tidak ada di teks asli (`textproc.facts`), terlalu jauh
   berbeda (kemiripan < `MIN_POLISH_SIMILARITY`), atau kosong. Galat LLM tidak menggagalkan job:
   seluruh blok memakai hasil aturan dan dicatat di `warnings`.
"""

from __future__ import annotations

import json
from collections.abc import Sequence
from dataclasses import dataclass, field
from typing import Any

from pydantic import BaseModel, Field

from sinora_ai.engines.base import LlmClient, LlmError
from sinora_ai.pipeline import prompts
from sinora_ai.pipeline.config import GlossaryTermConfig
from sinora_ai.schemas import GlossaryTerm
from sinora_ai.textproc.clean import clean_text
from sinora_ai.textproc.facts import FactConfig, find_new_facts
from sinora_ai.textproc.fuzzy import DEFAULT_SCORER
from sinora_ai.textproc.glossary import GlossaryConfig, GlossaryEntry
from sinora_ai.textproc.text import normalize

PROMPT = "clean_v1"
POLISH_BLOCK = 20
MIN_POLISH_SIMILARITY = 70.0


class PolishedSegment(BaseModel):
    id: int
    text: str


class PolishOutput(BaseModel):
    segments: list[PolishedSegment] = Field(default_factory=list)


@dataclass
class CleanStats:
    edits: int = 0
    corrections: int = 0
    polished: int = 0
    polish_rejected: int = 0
    polish_failed_blocks: int = 0

    def as_dict(self) -> dict[str, int]:
        return dict(self.__dict__)


@dataclass
class CleanOutcome:
    segments: list[dict[str, Any]]
    stats: CleanStats
    warnings: list[str] = field(default_factory=list)


def glossary_entries(terms: Sequence[GlossaryTerm]) -> list[GlossaryEntry]:
    return [GlossaryEntry(t.term.strip()) for t in terms if t.term.strip()]


def merged_glossary(
    base: Sequence[GlossaryTermConfig], requested: Sequence[GlossaryTerm]
) -> list[GlossaryEntry]:
    """Glosarium dasar (konfigurasi) + glosarium permintaan job, tanpa duplikat.

    Istilah yang sama (tanpa peduli huruf besar/kecil) disatukan: bentuk dari permintaan job
    dipakai bila ada, varian salah dengar dari glosarium dasar tetap berlaku."""
    order: list[str] = []
    terms: dict[str, str] = {}
    variants: dict[str, list[str]] = {}
    for term, extra, override in [
        *((b.term, b.variants, False) for b in base),
        *((r.term, [], True) for r in requested),
    ]:
        clean = " ".join(term.split())
        key = normalize(clean)
        if not key:
            continue
        if key not in terms:
            order.append(key)
            terms[key] = clean
            variants[key] = []
        elif override:
            terms[key] = clean
        for v in extra:
            if v.strip() and v not in variants[key]:
                variants[key].append(v.strip())
    return [GlossaryEntry(terms[k], tuple(variants[k])) for k in order]


def known_terms(glossary: Sequence[GlossaryEntry]) -> frozenset[str]:
    """Istilah glosarium untuk cek fakta baru (bukan varian salah dengar)."""
    return frozenset(g.term for g in glossary)


def apply_rules(
    segments: Sequence[dict[str, Any]], glossary: Sequence[GlossaryEntry], threshold: float
) -> CleanOutcome:
    stats = CleanStats()
    out = []
    cfg = GlossaryConfig(threshold=threshold)
    for seg in segments:
        res = clean_text(seg["text_raw"], glossary, glossary_config=cfg)
        stats.edits += len(res.edits)
        stats.corrections += len(res.corrections)
        out.append(dict(seg, text_clean=res.text))
    return CleanOutcome(out, stats)


def accept_polish(
    raw: str, rules_text: str, polished: str, known: frozenset[str] = frozenset()
) -> bool:
    """Terima perapian LLM hanya bila tidak menambah fakta dan tetap dekat dengan teks aturan.
    `known`: istilah glosarium yang tidak dianggap fakta baru."""
    new = polished.strip()
    if not new:
        return False
    if find_new_facts(new, [raw, rules_text], FactConfig(known_terms=known)):
        return False
    similarity = DEFAULT_SCORER.ratio(normalize(new), normalize(rules_text))
    return similarity >= MIN_POLISH_SIMILARITY


async def polish(
    llm: LlmClient,
    outcome: CleanOutcome,
    glossary: Sequence[GlossaryEntry],
    block_size: int = POLISH_BLOCK,
) -> CleanOutcome:
    segments = [dict(s) for s in outcome.segments]
    by_id = {s["id"]: s for s in segments}
    system = prompts.render(
        PROMPT, glossary="\n".join(f"- {g.term}" for g in glossary) or "(tidak ada)"
    )
    stats = outcome.stats
    warnings = list(outcome.warnings)
    for start in range(0, len(segments), block_size):
        block = [s for s in segments[start : start + block_size] if s["text_clean"].strip()]
        if not block:
            continue
        payload = [{"id": s["id"], "text": s["text_clean"]} for s in block]
        try:
            result = await llm.generate(
                system=system,
                prompt=json.dumps({"segments": payload}, ensure_ascii=False),
                schema=PolishOutput,
            )
        except LlmError as exc:
            stats.polish_failed_blocks += 1
            warnings.append(
                f"Perapian LLM segmen {block[0]['id']}-{block[-1]['id']} gagal; "
                f"memakai hasil aturan ({exc.message})"
            )
            continue
        for item in result.segments:
            seg = by_id.get(item.id)
            if seg is None or all(item.id != b["id"] for b in block):
                continue
            if accept_polish(seg["text_raw"], seg["text_clean"], item.text, known_terms(glossary)):
                seg["text_clean"] = " ".join(item.text.split())
                stats.polished += 1
            else:
                stats.polish_rejected += 1
    if stats.polish_rejected:
        warnings.append(
            f"{stats.polish_rejected} perapian LLM ditolak karena menambah fakta atau "
            "mengubah terlalu banyak"
        )
    return CleanOutcome(segments, stats, warnings)
