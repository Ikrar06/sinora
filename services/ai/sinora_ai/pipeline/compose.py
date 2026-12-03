"""Tahap `compose` (R5.7, KF-10): narasi Jalannya Rapat bertahap per topik.

1. Rincian `items[]` ditulis ulang ke bahasa baku (prompt `items_v1`); hasil per butir ditolak
   bila menambah angka, tanggal, atau nama yang tidak ada di teks asli dan buktinya.
2. Per topik (atau sekali jalan bila `compose.mode = single_pass` dan rapat ≤
   `compose.single_pass_max_min`), LLM menulis paragraf kronologis (prompt `compose.prompt`,
   bawaan `narrative_v2`) dengan bukti dan `item_ids`. Rapat panjang tidak disusun sekali jalan
   (uji asap: cakupan 57%).
3. Setiap paragraf disaring tanpa LLM:
   - kutipan bukti diganti potongan **persis** dari segmen rujukannya (`locate_quote`); yang
     tidak ditemukan dipertahankan agar `validate` menandainya;
   - paragraf "Rapat dibuka ..."/"Rapat ditutup ..." dibuang bila pembukaan/penutupan tidak
     terekam (`textproc.narrative.find_opening`/`find_closing`), karena tidak boleh dikarang;
   - **cek fakta baru**: bila memuat angka/tanggal/nama di luar segmen bukti, LLM menulis ulang
     sekali (prompt `rewrite_v1`); bila tetap ada, paragraf dibiarkan dan `validate` menandainya
     `new_fact_in_text`.
4. Semua paragraf digabung, diurutkan kronologis menurut bukti, dan dinomori ulang 1..n.

Keluaran LLM yang tidak valid untuk satu topik diganti paragraf dari rincian topik itu (dengan
peringatan); LLM yang tidak bisa dihubungi menggagalkan tahap (`LLM_UNAVAILABLE`).
"""

from __future__ import annotations

import json
import re
from collections.abc import Callable, Mapping, Sequence
from dataclasses import dataclass, field, replace
from datetime import date
from typing import Literal, TypeVar

from pydantic import BaseModel, Field

from sinora_ai.engines.base import LlmClient, LlmInvalidOutput
from sinora_ai.pipeline import prompts
from sinora_ai.pipeline.extract import EvidenceOut, repair_evidence
from sinora_ai.textproc.evidence import Evidence
from sinora_ai.textproc.facts import Fact, FactConfig, find_new_facts
from sinora_ai.textproc.merge import DraftItem, TopicSpan, first_evidence_ms
from sinora_ai.textproc.narrative import (
    AssembledNarrative,
    Paragraph,
    assemble_narrative,
    find_closing,
    find_opening,
)
from sinora_ai.textproc.speakers import TranscriptSegment
from sinora_ai.textproc.terms import map_terms
from sinora_ai.textproc.windows import format_segments

NARRATIVE_PROMPT = "narrative_v2"
REWRITE_PROMPT = "rewrite_v1"
ITEMS_PROMPT = "items_v1"
CONSISTENCY_PROMPT = "consistency_v1"
ITEMS_BLOCK = 20
PLACEHOLDER = "Bagian rekaman ini belum dapat dirangkum otomatis; periksa transkrip."
_OPENING_RE = re.compile(r"^\s*rapat\s+dibuka\b", re.IGNORECASE)
_CLOSING_RE = re.compile(r"^\s*rapat\s+ditutup\b", re.IGNORECASE)


class ParagraphOut(BaseModel):
    text: str
    evidence: list[EvidenceOut] = Field(default_factory=list)
    item_ids: list[str] = Field(default_factory=list)


class NarrativeOutput(BaseModel):
    paragraphs: list[ParagraphOut] = Field(default_factory=list)


class RewriteOutput(BaseModel):
    text: str


class ItemTextOut(BaseModel):
    id: str
    text: str


class ItemsOutput(BaseModel):
    items: list[ItemTextOut] = Field(default_factory=list)


class ConsistencyCheck(BaseModel):
    # Urutan properti = urutan tulis LLM: perbandingan dulu, baru status.
    id: str
    perbandingan: str = ""
    status: Literal["sesuai", "bertentangan", "ragu"]
    masalah: str = ""
    perbaikan: str = ""


class ConsistencyOutput(BaseModel):
    checks: list[ConsistencyCheck]


@dataclass
class ComposeStats:
    groups: int = 0
    paragraphs: int = 0
    rewritten: int = 0
    still_new_facts: int = 0
    dropped_opening_closing: int = 0
    fallback_groups: int = 0
    items_rewritten: int = 0
    items_rejected: int = 0
    consistency_fixed: int = 0
    consistency_flagged: int = 0
    terms_mapped: int = 0

    def as_dict(self) -> dict[str, int]:
        return dict(self.__dict__)


@dataclass
class Group:
    title: str
    segments: list[TranscriptSegment]
    items: list[DraftItem]
    all_segments: Mapping[int, TranscriptSegment] = field(default_factory=dict)


@dataclass
class ComposeOutcome:
    narrative: AssembledNarrative
    items: list[DraftItem]
    stats: ComposeStats
    warnings: list[str] = field(default_factory=list)


@dataclass(frozen=True)
class ComposeParams:
    meeting_title: str
    meeting_date: date
    mode: str
    single_pass_max_ms: int
    quote_max_words: int
    evidence_threshold: float
    narrative_prompt: str = NARRATIVE_PROMPT
    facts: FactConfig = field(default_factory=FactConfig)
    """Cek fakta baru: istilah glosarium rapat dan dasar serta akronim umum dikenal."""
    consistency: bool = True
    """Periksa pernyataan narasi dan rincian terhadap transkrip (sekali panggil per topik)."""
    map_terms: bool = True
    """Petakan istilah Inggris ke istilah dinas setelah LLM (`textproc.terms`)."""


def groups_for(
    segments: Sequence[TranscriptSegment],
    items: Sequence[DraftItem],
    topics: Sequence[TopicSpan],
    titles: Mapping[str, str],
    params: ComposeParams,
) -> list[Group]:
    end = max((s.end_ms for s in segments), default=0)
    if (params.mode == "single_pass" and end <= params.single_pass_max_ms) or not topics:
        return [Group(params.meeting_title, list(segments), list(items))]
    groups = []
    starts = {s.id: s.start_ms for s in segments}
    ordered = sorted(topics, key=lambda t: t.start_ms)
    for k, t in enumerate(ordered):
        last = k == len(ordered) - 1
        segs = [s for s in segments if t.start_ms <= s.start_ms and (last or s.start_ms < t.end_ms)]
        its = [i for i in items if i.topic_id == t.id]
        if segs:
            groups.append(Group(titles.get(t.id, t.id), segs, its))
    # Butir tanpa topik (tanpa bukti) ikut grup pertama agar tetap bisa dirujuk narasi.
    orphans = [i for i in items if i.topic_id not in {t.id for t in topics}]
    if groups and orphans:
        groups[0].items += orphans
    for g in groups:
        g.items.sort(key=lambda i: first_evidence_ms(i.evidence, starts) or 0)
    return groups


def _evidence_texts(
    evidence: Sequence[Evidence], by_id: Mapping[int, TranscriptSegment]
) -> list[str]:
    return [
        t
        for e in evidence
        if e.segment_id in by_id
        for t in (by_id[e.segment_id].text_raw, by_id[e.segment_id].text_clean)
    ]


async def rewrite_items(
    llm: LlmClient,
    items: list[DraftItem],
    by_id: Mapping[int, TranscriptSegment],
    stats: ComposeStats,
    warnings: list[str],
    facts: FactConfig | None = None,
) -> list[DraftItem]:
    out = {i.id: i for i in items}
    system = prompts.load(ITEMS_PROMPT)
    for start in range(0, len(items), ITEMS_BLOCK):
        block = items[start : start + ITEMS_BLOCK]
        payload = [
            {"id": i.id, "section": i.section, "text": i.text,
             "bukti": [e.quote for e in i.evidence]}
            for i in block
        ]  # fmt: skip
        try:
            result = await llm.generate(
                system=system,
                prompt=json.dumps({"items": payload}, ensure_ascii=False),
                schema=ItemsOutput,
            )
        except LlmInvalidOutput as exc:
            warnings.append(
                f"Perapian rincian gagal; teks rincian dipakai apa adanya ({exc.message})"
            )
            continue
        for entry in result.items:
            item = out.get(entry.id)
            text = " ".join(entry.text.split())
            if item is None or not text or item not in block:
                continue
            support = [item.text, *_evidence_texts(item.evidence, by_id)]
            if find_new_facts(text, support, facts):
                stats.items_rejected += 1
                continue
            out[entry.id] = replace(item, text=text)
            stats.items_rewritten += 1
    return [out[i.id] for i in items]


async def _rewrite_paragraph(
    llm: LlmClient, text: str, facts: list[Fact], quotes: list[str]
) -> str:
    listed = ", ".join(dict.fromkeys(f.text for f in facts))
    result = await llm.generate(
        system=prompts.render(REWRITE_PROMPT, facts=listed),
        prompt=json.dumps({"paragraf": text, "bukti": quotes}, ensure_ascii=False),
        schema=RewriteOutput,
    )
    return " ".join(result.text.split())


async def compose_group(
    llm: LlmClient,
    group: Group,
    params: ComposeParams,
    opening_id: int | None,
    closing_id: int | None,
    stats: ComposeStats,
    warnings: list[str],
) -> list[Paragraph]:
    by_id = {s.id: s for s in group.segments}
    has_opening = opening_id is not None and opening_id in by_id
    has_closing = closing_id is not None and closing_id in by_id
    system = prompts.render(
        params.narrative_prompt,
        meeting_title=params.meeting_title,
        meeting_date=params.meeting_date.isoformat(),
        topic_title=group.title,
        opening_rule=(
            f"Pembukaan rapat terekam di segmen {opening_id}: paragraf pertama boleh diawali "
            "'Rapat dibuka oleh ...'."
            if has_opening
            else "Pembukaan rapat tidak terekam di bagian ini: JANGAN menulis 'Rapat dibuka ...'."
        ),
        closing_rule=(
            f"Penutupan rapat terekam di segmen {closing_id}: paragraf terakhir boleh berbunyi "
            "'Rapat ditutup ...'."
            if has_closing
            else "Penutupan rapat tidak terekam di bagian ini: JANGAN menulis 'Rapat ditutup ...'."
        ),
    )
    items_json = json.dumps(
        [{"id": i.id, "section": i.section, "text": i.text} for i in group.items],
        ensure_ascii=False,
    )
    prompt = f"Transkrip:\n{format_segments(group.segments)}\n\nRincian:\n{items_json}"
    try:
        result = await llm.generate(system=system, prompt=prompt, schema=NarrativeOutput)
    except LlmInvalidOutput as exc:
        stats.fallback_groups += 1
        warnings.append(f"Narasi topik '{group.title}' diganti rincian ({exc.message})")
        return _fallback(group)

    paragraphs: list[Paragraph] = []
    for p in result.paragraphs:
        text = " ".join(p.text.split())
        if not text:
            continue
        if (_OPENING_RE.match(text) and not has_opening) or (
            _CLOSING_RE.match(text) and not has_closing
        ):
            stats.dropped_opening_closing += 1
            warnings.append("Paragraf pembukaan/penutupan yang tidak terekam dibuang")
            continue
        known = group.all_segments or by_id
        evidence = repair_evidence(
            p.evidence, known, params.quote_max_words, params.evidence_threshold
        )
        if evidence:
            support = _evidence_texts(evidence, known)
            new = find_new_facts(text, support, params.facts)
            if new:
                rewritten = await _rewrite_paragraph(llm, text, new, [e.quote for e in evidence])
                if rewritten and not find_new_facts(rewritten, support, params.facts):
                    text = rewritten
                    stats.rewritten += 1
                else:
                    stats.still_new_facts += 1
        paragraphs.append(Paragraph(text, evidence, tuple(p.item_ids)))
    if not paragraphs:
        stats.fallback_groups += 1
        warnings.append(f"Narasi topik '{group.title}' kosong; diganti rincian")
        return _fallback(group)
    return paragraphs


def _fallback(group: Group) -> list[Paragraph]:
    if group.items:
        return [Paragraph(i.text, i.evidence, (i.id,) if i.id else ()) for i in group.items]
    first = group.segments[0]
    quote = " ".join((first.text_clean or first.text_raw).split()[:20])
    return [Paragraph(PLACEHOLDER, (Evidence(first.id, quote),) if quote else ())]


async def run_compose(
    llm: LlmClient,
    segments: Sequence[TranscriptSegment],
    items: list[DraftItem],
    topics: Sequence[TopicSpan],
    titles: Mapping[str, str],
    params: ComposeParams,
    checker: LlmClient | None = None,
    on_progress: Callable[[float], None] | None = None,
) -> ComposeOutcome:
    """`checker`: LLM pemeriksa konsistensi bila modelnya berbeda (None = `llm`).
    `on_progress`: kemajuan 0..1 (tulis ulang butir, lalu per topik, lalu per pemeriksaan)."""
    stats = ComposeStats()
    warnings: list[str] = []
    by_id = {s.id: s for s in segments}
    items = await rewrite_items(llm, items, by_id, stats, warnings, params.facts) if items else []
    opening_id, closing_id = find_opening(segments), find_closing(segments)
    groups = groups_for(segments, items, topics, titles, params)
    for g in groups:
        g.all_segments = by_id
    stats.groups = len(groups)
    item_map = {i.id: i for i in items}
    steps = 1 + len(groups) * (2 if params.consistency else 1)
    done = 1

    def tick() -> None:
        nonlocal done
        done += 1
        if on_progress is not None:
            on_progress(min(1.0, done / steps))

    if on_progress is not None:
        on_progress(done / steps)
    parts = []
    for g in groups:
        parts.append(await compose_group(llm, g, params, opening_id, closing_id, stats, warnings))
        tick()
    if params.consistency:
        # Semua topik tersusun dulu, baru diperiksa: model pemeriksa lain dimuat sekali saja.
        judge = checker or llm
        if judge is not llm:
            await llm.unload()
        checked = []
        for g, part in zip(groups, parts, strict=True):
            checked.append(
                await check_consistency(judge, g, part, item_map, params, stats, warnings)
            )
            tick()
        parts = checked
    items = [item_map[i.id] for i in items]
    if params.map_terms:
        known = params.facts.known_terms
        parts = [[_mapped(p, known, stats) for p in part] for part in parts]
        items = [_mapped(i, known, stats) for i in items]
    assembled = assemble_narrative(
        parts, {s.id: s.start_ms for s in segments}, {i.id for i in items if i.id}
    )
    stats.paragraphs = len(assembled.paragraphs)
    if stats.consistency_flagged:
        warnings.append(
            f"{stats.consistency_flagged} pernyataan ditandai pemeriksa konsistensi "
            "(bertentangan dengan transkrip atau transkrip tidak jelas); mohon ditinjau"
        )
    if stats.still_new_facts:
        warnings.append(
            f"{stats.still_new_facts} paragraf masih memuat fakta di luar bukti "
            "setelah ditulis ulang"
        )
    unique = list(dict.fromkeys([*warnings, *assembled.warnings]))
    return ComposeOutcome(assembled, items, stats, unique)


_M = TypeVar("_M", Paragraph, DraftItem)


def _mapped(obj: _M, known: frozenset[str], stats: ComposeStats) -> _M:
    text, changes = map_terms(obj.text, known)
    stats.terms_mapped += len(changes)
    return replace(obj, text=text) if changes else obj


def _context_ids(
    evidence: Sequence[Evidence], order: Sequence[int], position: Mapping[int, int]
) -> list[int]:
    """Segmen bukti beserta satu segmen sebelum dan sesudahnya (konteks pemeriksaan)."""
    ids: set[int] = set()
    for e in evidence:
        pos = position.get(e.segment_id)
        if pos is None:
            continue
        ids.update(order[max(0, pos - 1) : pos + 2])
    return sorted(ids, key=lambda i: position[i])


async def check_consistency(
    llm: LlmClient,
    group: Group,
    paragraphs: list[Paragraph],
    items: dict[str | None, DraftItem],
    params: ComposeParams,
    stats: ComposeStats,
    warnings: list[str],
) -> list[Paragraph]:
    """Periksa paragraf topik ini terhadap transkrip sumbernya (satu panggilan LLM per topik).

    `bertentangan` dengan perbaikan yang tidak menambah fakta → teks diganti; selebihnya (dan
    `ragu`) diberi catatan `review` sehingga `validate` menandainya untuk dikonfirmasi notulis.
    Rincian tidak dikirim ke pemeriksa (hemat waktu, uji 28 Sep: dua kali lipat lebih lambat);
    rincian yang dirangkum paragraf yang diperbaiki atau ditandai ikut diberi catatan `review`."""
    by_id = group.all_segments or {s.id: s for s in group.segments}
    order = sorted(by_id, key=lambda i: (by_id[i].start_ms, i))
    position = {sid: n for n, sid in enumerate(order)}
    statements: dict[str, tuple[str, Sequence[Evidence]]] = {}
    for n, p in enumerate(paragraphs, start=1):
        if p.text != PLACEHOLDER and p.evidence:
            statements[f"P{n}"] = (p.text, p.evidence)
    if not statements:
        return paragraphs
    context: set[int] = set()
    payload = []
    for sid, (text, evidence) in statements.items():
        ids = _context_ids(evidence, order, position)
        context.update(ids)
        payload.append({"id": sid, "teks": text, "sumber": [e.segment_id for e in evidence]})
    lines = format_segments([by_id[i] for i in sorted(context, key=lambda i: position[i])])
    prompt = f"Transkrip:\n{lines}\n\nPernyataan:\n" + json.dumps(payload, ensure_ascii=False)
    try:
        result = await llm.generate(
            system=prompts.load(CONSISTENCY_PROMPT), prompt=prompt, schema=ConsistencyOutput
        )
    except LlmInvalidOutput as exc:
        warnings.append(f"Pemeriksaan konsistensi topik '{group.title}' dilewati ({exc.message})")
        return paragraphs
    out = list(paragraphs)
    for check in result.checks:
        if check.id not in statements or check.status == "sesuai":
            continue
        text, evidence = statements[check.id]
        fix = " ".join(check.perbaikan.split())
        support = _evidence_texts(evidence, by_id)
        fixed = (
            check.status == "bertentangan"
            and bool(fix)
            and fix != text
            and not find_new_facts(fix, support, params.facts)
        )
        note = None if fixed else f"{check.status}: {' '.join(check.masalah.split())}".strip()
        if fixed:
            stats.consistency_fixed += 1
        else:
            stats.consistency_flagged += 1
        k = int(check.id[1:]) - 1
        linked = out[k].item_ids
        out[k] = replace(out[k], text=fix) if fixed else replace(out[k], review=note)
        for item_id in linked:
            item = items.get(item_id)
            if item is not None and item.review is None:
                items[item_id] = replace(
                    item, review=f"paragraf terkait {check.status}: {check.masalah}".strip()
                )
    return out
