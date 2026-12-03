"""Tahap `extract` (R5.6, KF-10) dan pembersihan butir sebelum `merge` (R5.7).

Per jendela 6 menit (tumpang 1 menit), LLM dengan prompt `extract.prompt` (bawaan `extract_v2`)
dan skema `ExtractionOutput` mengusulkan butir. Setiap butir lalu disaring tanpa LLM:

- kutipan dicocokkan ke teks segmen rujukannya dan diganti potongan **persis**
  (`textproc.evidence.locate_quote`), dipotong paling banyak `extract.quote_max_words` kata;
  kutipan yang tidak ditemukan dipertahankan agar `validate` menandainya `evidence_not_found`;
- `speakers` hanya label yang ada di transkrip; bila kosong diambil dari segmen bukti;
- `assignee` dan `due_date` yang tidak diucapkan dikosongkan (`textproc.dates.guard_item_fields`).

Setelah semua jendela: deduplikasi antarjendela (`extract.dedup_threshold`), `topic_id` dari
waktu segmen bukti paling awal, dan id `I1..In` kronologis. Keluaran LLM yang tetap tidak valid
setelah satu perbaikan hanya membuat jendela itu dilewati dan dicatat di `warnings`; LLM yang
tidak bisa dihubungi menggagalkan tahap (`LLM_UNAVAILABLE`, dapat di-retry).
"""

from __future__ import annotations

from collections.abc import Callable, Mapping, Sequence
from dataclasses import dataclass, field
from datetime import date
from typing import Literal

from pydantic import BaseModel, Field

from sinora_ai.engines.base import LlmClient, LlmInvalidOutput
from sinora_ai.pipeline import prompts
from sinora_ai.pipeline.config import ExtractConfig
from sinora_ai.textproc.dates import guard_item_fields
from sinora_ai.textproc.evidence import Evidence, locate_quote
from sinora_ai.textproc.merge import (
    DraftItem,
    TopicSpan,
    assign_topics,
    dedup_items,
    dedup_near,
    number_items,
)
from sinora_ai.textproc.speakers import TranscriptSegment
from sinora_ai.textproc.windows import WindowConfig, build_windows, clip_quote, format_segments

PROMPT = "extract_v2"
"""Prompt bawaan; `ExtractConfig.prompt` menimpanya (extract_v1 tetap ada untuk perbandingan)."""
Section = Literal[
    "pembukaan", "pokok_pembahasan", "keputusan", "tindak_lanjut", "usulan", "penutup"
]


class EvidenceOut(BaseModel):
    segment_id: int
    quote: str


class ExtractedItem(BaseModel):
    section: Section
    text: str
    speakers: list[str] = Field(default_factory=list)
    evidence: list[EvidenceOut] = Field(default_factory=list)
    assignee: str | None = None
    due_date: str | None = None


class ExtractionOutput(BaseModel):
    items: list[ExtractedItem] = Field(default_factory=list)


@dataclass
class ExtractOutcome:
    items: list[DraftItem]
    warnings: list[str] = field(default_factory=list)
    windows: int = 0
    failed_windows: int = 0
    near_duplicates: int = 0


def repair_evidence(
    evidence: Sequence[EvidenceOut],
    segments: Mapping[int, TranscriptSegment],
    max_words: int,
    threshold: float,
) -> tuple[Evidence, ...]:
    """Kutipan yang ditemukan di segmen rujukannya diganti potongan **persis** dari teks segmen.

    Bukti yang tidak cocok atau merujuk segmen yang tidak ada **dipertahankan apa adanya** agar
    `validate` menandai butir/paragraf itu (`evidence_not_found`), bukan diam-diam menghapusnya."""
    out: list[Evidence] = []
    seen: set[tuple[int, str]] = set()
    for ev in evidence:
        quote = " ".join(ev.quote.split())
        seg = segments.get(ev.segment_id)
        if seg is not None and quote:
            quote = locate_quote(quote, [seg.text_clean, seg.text_raw], threshold) or quote
        quote = clip_quote(quote, max_words) if quote else ""
        key = (ev.segment_id, quote)
        if key not in seen:
            seen.add(key)
            out.append(Evidence(ev.segment_id, quote))
    return tuple(out)


def clean_item(
    item: ExtractedItem,
    allowed: Mapping[int, TranscriptSegment],
    labels: set[str],
    meeting_date: date,
    cfg: ExtractConfig,
    threshold: float,
) -> tuple[DraftItem | None, list[str]]:
    text = " ".join(item.text.split())
    if not text:
        return None, []
    evidence = repair_evidence(item.evidence, allowed, cfg.quote_max_words, threshold)
    ev_segments = [allowed[e.segment_id] for e in evidence if e.segment_id in allowed]
    speakers = [s for s in dict.fromkeys(item.speakers) if s in labels]
    if not speakers:
        speakers = [s.speaker for s in ev_segments if s.speaker]
    guarded = guard_item_fields(
        item.assignee,
        item.due_date,
        [t for s in ev_segments for t in (s.text_raw, s.text_clean)],
        meeting_date,
        [s.speaker for s in ev_segments],
    )
    draft = DraftItem(
        section=item.section,
        text=text,
        evidence=evidence,
        speakers=tuple(dict.fromkeys(speakers)),
        assignee=guarded.assignee,
        due_date=guarded.due_date,
    )
    return draft, list(guarded.warnings)


async def run_extract(
    llm: LlmClient,
    segments: Sequence[TranscriptSegment],
    topics: Sequence[TopicSpan],
    meeting_title: str,
    meeting_date: date,
    cfg: ExtractConfig,
    evidence_threshold: float,
    on_progress: Callable[[float], None] | None = None,
) -> ExtractOutcome:
    by_id = {s.id: s for s in segments}
    labels = {s.speaker for s in segments if s.speaker}
    windows = build_windows(
        segments,
        WindowConfig(round(cfg.window_min * 60_000), round(cfg.overlap_min * 60_000)),
    )
    outcome = ExtractOutcome([], windows=len(windows))
    system = prompts.render(
        cfg.prompt, meeting_title=meeting_title, meeting_date=meeting_date.isoformat()
    )
    drafts: list[DraftItem] = []
    for done, window in enumerate(windows):
        if on_progress is not None:
            on_progress(done / len(windows))
        window_segments = [by_id[i] for i in window.segment_ids]
        try:
            result = await llm.generate(
                system=system, prompt=format_segments(window_segments), schema=ExtractionOutput
            )
        except LlmInvalidOutput as exc:
            outcome.failed_windows += 1
            outcome.warnings.append(
                f"Jendela {_mmss(window.start_ms)}-{_mmss(window.end_ms)} dilewati: {exc.message}"
            )
            continue
        for item in result.items:
            draft, notes = clean_item(item, by_id, labels, meeting_date, cfg, evidence_threshold)
            outcome.warnings += notes
            if draft is not None:
                drafts.append(draft)
    merged = dedup_items(drafts, cfg.dedup_threshold)
    outcome.warnings += merged.warnings
    near = dedup_near(merged.items, min_word_overlap=cfg.near_dup_word_overlap)
    outcome.near_duplicates = len(merged.items) - len(near.items)
    merged = near
    starts = {s.id: s.start_ms for s in segments}
    outcome.items = number_items(assign_topics(list(merged.items), topics, starts), starts)
    return outcome


def _mmss(ms: int) -> str:
    s = ms // 1000
    return f"{s // 60:02d}:{s % 60:02d}"
