"""Tahap `segment` (R5.5, KF-22): topik rapat dengan atau tanpa agenda.

1. Transkrip dibagi jendela `segment.window_s` (60 detik); jendela tanpa teks digabung ke jendela
   sebelumnya agar tidak membuat lembah kemiripan palsu. Setiap jendela di-embed (BGE-M3 bila
   `embedding` nyata, selain itu cadangan kantong kata `BowEmbedder`).
2. **Dengan agenda** (`meeting.agenda`): agenda dipecah menjadi butir, batas topik di tempat butir
   dominan berganti, judul = butir agenda, `source = "agenda"`.
3. **Tanpa agenda**: LLM membaca `segment.opening_minutes` pertama dan mencari topik yang disebut
   pimpinan (prompt `topics_v1`). Bila ada ≥ 2, diperlakukan seperti agenda. Bila tidak, batas
   gaya TextTiling. Judul dari LLM (`topic_titles_v1`, ≤ 8 kata) atau, tanpa LLM, kata kunci.
   `source = "detected"`.
4. Panjang topik dijaga `segment.min_topic_min` sampai `max_topic_min` (gabung atau pecah).
5. Topik yang dibahas ulang (kemiripan rata-rata jendela ≥ `segment.merge_threshold`) diberi
   judul yang sama dengan akhiran "(lanjutan)".

Galat LLM tidak menggagalkan job: tahap memakai jalur tanpa LLM dan mencatat peringatan.
"""

from __future__ import annotations

import json
import re
from collections import Counter
from collections.abc import Sequence
from dataclasses import dataclass, field
from typing import Any, Literal

from pydantic import BaseModel, Field

from sinora_ai.engines.base import Embedder, LlmClient, LlmError
from sinora_ai.engines.bow_embedder import keywords
from sinora_ai.pipeline import prompts
from sinora_ai.pipeline.config import SegmentConfig
from sinora_ai.textproc.speakers import TranscriptSegment
from sinora_ai.textproc.topics import (
    Boundary,
    LengthConfig,
    agenda_assignments,
    agenda_boundaries,
    enforce_lengths,
    group_revisited,
    texttiling_boundaries,
    topic_spans,
)

PSEUDO_AGENDA_PROMPT = "topics_v1"
TITLES_PROMPT = "topic_titles_v1"
MAX_TITLE_WORDS = 8
TITLE_EXCERPT_CHARS = 2000
_BULLET_RE = re.compile(r"^\s*(?:\(?\d+[.)]|\(?[a-zA-Z][.)]|[-*•])\s*")

Source = Literal["agenda", "detected"]


class PseudoAgenda(BaseModel):
    topics: list[str] = Field(default_factory=list)


class TitleEntry(BaseModel):
    id: int
    title: str


class TitlesOutput(BaseModel):
    titles: list[TitleEntry] = Field(default_factory=list)


@dataclass(frozen=True)
class TextWindow:
    start_ms: int
    end_ms: int
    text: str


@dataclass
class SegmentOutcome:
    topics: list[dict[str, Any]]
    warnings: list[str] = field(default_factory=list)
    method: str = ""


def parse_agenda(agenda: str | None) -> list[str]:
    """Teks agenda → butir (baris atau titik koma), tanpa nomor/bullet, tanpa duplikat."""
    if not agenda:
        return []
    items: list[str] = []
    for line in re.split(r"[\n;]+", agenda):
        item = " ".join(_BULLET_RE.sub("", line).split()).rstrip(".")
        if item and item.casefold() not in {i.casefold() for i in items}:
            items.append(item)
    return items


def text_windows(
    segments: Sequence[TranscriptSegment], window_ms: int, start_ms: int, end_ms: int
) -> list[TextWindow]:
    windows: list[TextWindow] = []
    t = start_ms
    while t < end_ms:
        w_end = min(t + window_ms, end_ms)
        text = " ".join(
            (s.text_clean or s.text_raw).strip()
            for s in segments
            if t <= s.start_ms < w_end and (s.text_clean or s.text_raw).strip()
        )
        if text:
            windows.append(TextWindow(t, w_end, text))
        elif windows:
            last = windows[-1]
            windows[-1] = TextWindow(last.start_ms, w_end, last.text)
        t = w_end
    return windows


def short_title(title: str, fallback: str) -> str:
    words = " ".join(title.replace("\n", " ").split()).rstrip(".").split()
    return " ".join(words[:MAX_TITLE_WORDS]) or fallback


async def pseudo_agenda(
    llm: LlmClient, windows: Sequence[TextWindow], opening_ms: int, title: str
) -> list[str]:
    if not windows:
        return []
    limit = windows[0].start_ms + opening_ms
    opening = "\n".join(w.text for w in windows if w.start_ms < limit)
    result = await llm.generate(
        system=prompts.render(PSEUDO_AGENDA_PROMPT, title=title),
        prompt=opening,
        schema=PseudoAgenda,
    )
    return [short_title(t, "") for t in result.topics if short_title(t, "")]


async def llm_titles(llm: LlmClient, texts: Sequence[str], title: str) -> dict[int, str]:
    payload = [{"id": i + 1, "text": t[:TITLE_EXCERPT_CHARS]} for i, t in enumerate(texts)]
    result = await llm.generate(
        system=prompts.render(TITLES_PROMPT, title=title),
        prompt=json.dumps({"parts": payload}, ensure_ascii=False),
        schema=TitlesOutput,
    )
    return {e.id: e.title for e in result.titles}


def _mean(vectors: Sequence[Sequence[float]]) -> list[float]:
    return [sum(col) / len(vectors) for col in zip(*vectors, strict=True)]


async def run_segment(
    segments: Sequence[TranscriptSegment],
    duration_ms: int,
    meeting_title: str,
    agenda_text: str | None,
    cfg: SegmentConfig,
    embedder: Embedder,
    llm: LlmClient | None,
) -> SegmentOutcome:
    outcome = SegmentOutcome([])
    end_ms = max(duration_ms, max((s.end_ms for s in segments), default=0))
    windows = text_windows(segments, cfg.window_s * 1000, 0, end_ms)
    if not windows:
        outcome.topics = [_topic(1, "Pembahasan", 0, end_ms, "detected")]
        outcome.method = "kosong"
        return outcome

    agenda = parse_agenda(agenda_text)
    source: Source = "agenda"
    if agenda:
        outcome.method = "agenda"
    elif llm is not None:
        source = "detected"
        try:
            found = await pseudo_agenda(
                llm, windows, round(cfg.opening_minutes * 60_000), meeting_title
            )
            if len(found) >= 2:
                agenda, outcome.method = found, "pseudo_agenda"
        except LlmError as exc:
            outcome.warnings.append(f"Pencarian agenda dari pembukaan gagal ({exc.message})")
    else:
        source = "detected"

    starts = [w.start_ms for w in windows]
    vectors = embedder.embed([w.text for w in windows])
    labels: list[int] = []
    bounds: list[Boundary]
    if len(agenda) >= 2:
        agenda_vectors = embedder.embed(agenda)
        labels = agenda_assignments(vectors, agenda_vectors)
        bounds = agenda_boundaries(vectors, agenda_vectors, starts)
    elif agenda:
        bounds = []
    else:
        outcome.method = "texttiling"
        bounds = texttiling_boundaries(vectors, starts)
    lengths = LengthConfig(round(cfg.min_topic_min * 60_000), round(cfg.max_topic_min * 60_000))
    spans = topic_spans(enforce_lengths(bounds, 0, end_ms, lengths), 0, end_ms)

    members = [
        [i for i, w in enumerate(windows) if s.start_ms <= w.start_ms < s.end_ms] for s in spans
    ]
    texts = [" ".join(windows[i].text for i in m) for m in members]
    titles = await _titles(agenda, labels, members, texts, meeting_title, llm, outcome)

    # Dengan agenda, judul butir yang sama sudah menandai topik yang dibahas ulang.
    if len(agenda) < 2 and len(spans) > 1:
        summaries = [
            _mean([vectors[i] for i in m]) if m else [0.0] * len(vectors[0]) for m in members
        ]
        groups = group_revisited(summaries, cfg.merge_threshold)
        first_of: dict[int, int] = {}
        for k, g in enumerate(groups):
            if g in first_of:
                titles[k] = short_title(f"{titles[first_of[g]]} (lanjutan)", titles[k])
            else:
                first_of[g] = k
    outcome.topics = [
        _topic(k + 1, titles[k], s.start_ms, s.end_ms, source) for k, s in enumerate(spans)
    ]
    return outcome


async def _titles(
    agenda: list[str],
    labels: list[int],
    members: list[list[int]],
    texts: list[str],
    meeting_title: str,
    llm: LlmClient | None,
    outcome: SegmentOutcome,
) -> list[str]:
    fallback = [f"Pembahasan {k + 1}" for k in range(len(members))]
    if len(agenda) == 1:
        return [short_title(agenda[0], f) for f in fallback]
    if agenda:
        out = []
        for m, f in zip(members, fallback, strict=True):
            votes = Counter(labels[i] for i in m)
            out.append(short_title(agenda[votes.most_common(1)[0][0]], f) if votes else f)
        return out
    if llm is not None:
        try:
            by_id = await llm_titles(llm, texts, meeting_title)
            return [short_title(by_id.get(k + 1, ""), f) for k, f in enumerate(fallback)]
        except LlmError as exc:
            outcome.warnings.append(
                f"Judul topik dari LLM gagal; memakai kata kunci ({exc.message})"
            )
    return [
        short_title(f"Pembahasan {', '.join(keywords(t))}" if keywords(t) else "", f)
        for t, f in zip(texts, fallback, strict=True)
    ]


def _topic(n: int, title: str, start: int, end: int, source: Source) -> dict[str, Any]:
    return {"id": f"T{n}", "title": title, "start_ms": start, "end_ms": end, "source": source}
