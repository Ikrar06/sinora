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
5. Tanpa agenda, topik **bersebelahan** yang ringkasannya mirip (≥ `segment.merge_threshold`) atau
   yang judulnya sama digabung selama panjangnya tetap ≤ `max_topic_min` (R5.5; TextTiling pada
   transkrip ramai sering memecah satu topik).
6. Topik yang dibahas ulang **tidak bersebelahan** (kemiripan ≥ `segment.merge_threshold` atau
   judul sama), atau potongan topik yang dipecah karena terlalu panjang, diberi judul yang sama
   dengan akhiran "(lanjutan)"; judul dipendekkan dulu agar akhiran tidak terpotong batas 8 kata.
7. Potongan **bersebelahan** berjudul sama (satu pembahasan panjang yang dipecah karena melewati
   `max_topic_min`) diberi judul sendiri-sendiri oleh LLM sesuai fokus tiap potongan (prompt
   `topic_subtitles_v2`), agar notula tidak berisi deretan judul kembar atau "... (lanjutan)".
   Dengan agenda, judulnya "<butir agenda>: <fokus ≤ 5 kata>". Bila LLM tidak ada, gagal, atau
   memberi judul kembar, potongan setelah yang pertama diberi "(lanjutan)".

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
from sinora_ai.textproc.merge import TopicSpan
from sinora_ai.textproc.speakers import TranscriptSegment
from sinora_ai.textproc.topics import (
    Boundary,
    LengthConfig,
    agenda_boundaries,
    agenda_path,
    cosine,
    enforce_lengths,
    group_revisited,
    texttiling_boundaries,
    topic_spans,
)

PSEUDO_AGENDA_PROMPT = "topics_v1"
TITLES_PROMPT = "topic_titles_v1"
MAX_TITLE_WORDS = 8
TITLE_EXCERPT_CHARS = 2000
SUBTITLES_PROMPT = "topic_subtitles_v2"
FOCUS_WORDS = 5
_STYLE_TITLE = (
    "Sebut fokus khusus potongan itu (misalnya bagian laporan, persoalan, atau tanggapan yang"
    " dibahas), bukan hanya pokok umumnya."
)
_STYLE_FOCUS = (
    "Tulis hanya fokus khusus potongan itu (misalnya bagian laporan, persoalan, atau tanggapan"
    " yang dibahas), tanpa mengulang pokoknya, karena judul akhir ditulis"
    ' "<pokok>: <judulmu>".'
)
SUBTITLE_EXCERPT_CHARS = 2400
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


_DANGLING_WORDS = frozenset(
    {"dan", "atau", "serta", "yang", "untuk", "dengan", "di", "ke", "dari", "tentang"}
    | {"pada", "oleh", "dalam", "terhadap"}
)
_TRAILING_PUNCT = ",;:-\u2013\u2014"  # koma, titik koma, titik dua, tanda hubung, en dash, em dash


def cut_words(words: Sequence[str], limit: int) -> list[str]:
    """Paling banyak `limit` kata, tanpa kata sambung atau tanda baca yang menggantung di ujung.
    Bila terpotong, kurung yang tidak tertutup (mis. "(Sesi" dari "(Sesi Penuh 1 Jam)") ikut
    dibuang."""
    out = list(words[:limit])
    if len(words) > limit:
        text = " ".join(out)
        if text.count("(") > text.count(")"):
            out = text[: text.rfind("(")].split() or out
    while len(out) > 1 and out[-1].casefold().strip(_TRAILING_PUNCT) in {"", *_DANGLING_WORDS}:
        out.pop()
    if out:
        out[-1] = out[-1].rstrip(_TRAILING_PUNCT) or out[-1]
    return out


def short_title(title: str, fallback: str) -> str:
    words = " ".join(title.replace("\n", " ").split()).rstrip(".").split()
    return " ".join(cut_words(words, MAX_TITLE_WORDS)) or fallback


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
    # Butir kembar (beda huruf besar/tanda baca) dihitung sekali, agar satu topik yang disebut
    # dua kali tidak dianggap agenda dua butir.
    found: dict[str, str] = {}
    for topic in result.topics:
        item = short_title(topic, "")
        if item:
            found.setdefault(title_key(item), item)
    return list(found.values())


def title_key(title: str) -> str:
    """Bentuk pembanding judul: huruf kecil, tanpa tanda baca dan akhiran "(lanjutan)"."""
    text = title.casefold().replace("(lanjutan)", " ")
    return " ".join(re.sub(r"[^\w\s]", " ", text).split())


def continued(title: str) -> str:
    """Judul + "(lanjutan)" tanpa melewati batas kata judul (akhiran tidak ikut terpotong)."""
    words = cut_words(title.replace("(lanjutan)", " ").split(), MAX_TITLE_WORDS - 1)
    return " ".join([*words, "(lanjutan)"])


def excerpt(text: str, limit: int) -> str:
    """Cuplikan awal, tengah, dan akhir teks (total ± `limit` karakter) agar fokus seluruh
    bagian terwakili, bukan hanya pembukaannya."""
    if len(text) <= limit:
        return text
    part = limit // 3
    mid = (len(text) - part) // 2
    return " … ".join([text[:part], text[mid : mid + part], text[-part:]])


def split_runs(titles: Sequence[str]) -> list[range]:
    """Rentang ≥ 2 topik bersebelahan berkunci judul sama: satu pembahasan yang dipecah."""
    runs: list[range] = []
    start = 0
    for k in range(1, len(titles) + 1):
        if k == len(titles) or title_key(titles[k]) != title_key(titles[start]):
            if k - start >= 2:
                runs.append(range(start, k))
            start = k
    return runs


async def llm_subtitles(
    llm: LlmClient,
    texts: Sequence[str],
    topic: str,
    meeting_title: str,
    focus_only: bool = False,
) -> list[str]:
    """Judul per potongan berurutan dari satu pembahasan; kosong untuk id yang tidak dijawab.
    `focus_only`: hanya fokusnya (≤ `FOCUS_WORDS` kata), untuk ditulis "<pokok>: <fokus>"."""
    limit = FOCUS_WORDS if focus_only else MAX_TITLE_WORDS
    payload = [
        {"id": i + 1, "text": excerpt(t, SUBTITLE_EXCERPT_CHARS)} for i, t in enumerate(texts)
    ]
    result = await llm.generate(
        system=prompts.render(
            SUBTITLES_PROMPT,
            title=meeting_title,
            topic=topic,
            max_words=limit,
            style=_STYLE_FOCUS if focus_only else _STYLE_TITLE,
        ),
        prompt=json.dumps({"parts": payload}, ensure_ascii=False),
        schema=TitlesOutput,
    )
    by_id = {e.id: " ".join(cut_words(e.title.rstrip(".").split(), limit)) for e in result.titles}
    return [by_id.get(i + 1, "") for i in range(len(texts))]


async def _distinct_split_titles(
    titles: list[str],
    texts: Sequence[str],
    meeting_title: str,
    llm: LlmClient | None,
    outcome: SegmentOutcome,
    agenda: bool = False,
) -> list[str]:
    """Ganti judul tiap potongan pembahasan panjang dengan judul fokusnya (langkah 7).

    Dengan agenda (`agenda=True`) judulnya "<butir agenda>: <fokus>" agar butir agenda tetap
    terbaca; bila LLM tidak ada atau gagal, potongan setelah yang pertama diberi "(lanjutan)"."""
    out = list(titles)
    for run in split_runs(titles):
        topic = titles[run.start].replace("(lanjutan)", " ").strip()
        if agenda:
            for k in run[1:]:
                out[k] = continued(topic)
        if llm is None:
            continue
        try:
            found = await llm_subtitles(
                llm, [texts[k] for k in run], topic, meeting_title, focus_only=agenda
            )
        except LlmError as exc:
            outcome.warnings.append(
                f'Judul potongan topik panjang dari LLM gagal; memakai "(lanjutan)" ({exc.message})'
            )
            continue
        keys = [title_key(t) for t in found]
        others = {title_key(t) for k, t in enumerate(out) if k not in run}
        if "" in keys or len(set(keys)) < len(keys) or others & set(keys):
            continue
        if agenda and title_key(topic) in keys:
            continue
        for k, title in zip(run, found, strict=True):
            out[k] = f"{topic}: {title}" if agenda else title
    return out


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


def _members(spans: Sequence[TopicSpan], windows: Sequence[TextWindow]) -> list[list[int]]:
    return [
        [i for i, w in enumerate(windows) if s.start_ms <= w.start_ms < s.end_ms] for s in spans
    ]


def _summary(vectors: Sequence[Sequence[float]], members: Sequence[int]) -> list[float]:
    return _mean([vectors[i] for i in members]) if members else [0.0] * len(vectors[0])


def _similar_keys(summaries: Sequence[Sequence[float]], threshold: float) -> list[int]:
    """Kunci per topik: sama dengan topik sebelumnya bila ringkasannya mirip (≥ ambang)."""
    keys: list[int] = []
    for k, summary in enumerate(summaries):
        same = k > 0 and cosine(summaries[k - 1], summary) >= threshold
        keys.append(keys[-1] if same else k)
    return keys


def _merge_adjacent(
    spans: Sequence[TopicSpan], keys: Sequence[object], titles: Sequence[str], max_ms: int
) -> tuple[list[TopicSpan], list[str]]:
    """Gabung topik bersebelahan berkunci sama selama hasilnya tidak lebih dari `max_ms`.
    Judul topik gabungan = judul topik pertama; id dinomori ulang T1..Tn."""
    out: list[TopicSpan] = []
    out_titles: list[str] = []
    last_key: object = None
    for span, key, title in zip(spans, keys, titles, strict=True):
        if out and key == last_key and span.end_ms - out[-1].start_ms <= max_ms:
            out[-1] = TopicSpan(out[-1].id, out[-1].start_ms, span.end_ms)
        else:
            out.append(span)
            out_titles.append(title)
        last_key = key
    return [TopicSpan(f"T{i + 1}", s.start_ms, s.end_ms) for i, s in enumerate(out)], out_titles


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
        penalties = (cfg.agenda_switch_penalty, cfg.agenda_backward_penalty)
        labels = agenda_path(vectors, agenda_vectors, *penalties)
        bounds = agenda_boundaries(vectors, agenda_vectors, starts, 2, *penalties)
    elif agenda:
        bounds = []
    else:
        outcome.method = "texttiling"
        bounds = texttiling_boundaries(vectors, starts)
    lengths = LengthConfig(round(cfg.min_topic_min * 60_000), round(cfg.max_topic_min * 60_000))
    spans = topic_spans(enforce_lengths(bounds, 0, end_ms, lengths), 0, end_ms)
    # Dengan agenda, butir yang sama sudah menandai topik yang sama atau dibahas ulang.
    detected = len(agenda) < 2
    members = _members(spans, windows)
    if detected:
        keys = _similar_keys([_summary(vectors, m) for m in members], cfg.merge_threshold)
        spans, _ = _merge_adjacent(spans, keys, [""] * len(spans), lengths.max_ms)
        members = _members(spans, windows)

    texts = [" ".join(windows[i].text for i in m) for m in members]
    titles = await _titles(agenda, labels, members, texts, meeting_title, llm, outcome)

    if detected and len(spans) > 1:
        spans, titles = _merge_adjacent(
            spans, [title_key(t) for t in titles], titles, lengths.max_ms
        )
        members = _members(spans, windows)
        texts = [" ".join(windows[i].text for i in m) for m in members]
        groups = group_revisited([_summary(vectors, m) for m in members], cfg.merge_threshold)
        first_of: dict[tuple[str, object], int] = {}
        for k, (group, title) in enumerate(zip(groups, titles, strict=True)):
            earlier = first_of.get(("grup", group), first_of.get(("judul", title_key(title))))
            if earlier is not None:
                titles[k] = continued(titles[earlier])
            else:
                first_of[("grup", group)] = first_of[("judul", title_key(title))] = k
    # Langkah 7, untuk kedua jalur (dengan agenda, butir yang sama bersebelahan = satu pembahasan).
    titles = await _distinct_split_titles(
        titles, texts, meeting_title, llm, outcome, agenda=not detected
    )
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
