"""Tahap pipeline (R5). `normalize` dan `clean` nyata; tahap yang butuh mesin (`engines`) memakai
mesin nyata bila tersedia, dan bila tidak menghasilkan keluaran pengganti yang valid dan konsisten
(memakai `textproc` untuk label pembicara, nomor segmen, nomor butir, perakitan narasi, dan
validasi bukti) serta peringatan "Tahap <nama> masih stub" di `warnings`.
"""

from __future__ import annotations

import asyncio
import hashlib
from collections.abc import Awaitable, Callable, Sequence
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

from sinora_ai import gpu
from sinora_ai.config import MAX_DURATION_MS
from sinora_ai.contract import schema_errors
from sinora_ai.engines.base import (
    STUB_ENGINES,
    Embedder,
    Engines,
    EngineUnavailable,
    LlmUnavailable,
)
from sinora_ai.engines.bow_embedder import BowEmbedder
from sinora_ai.jobs.store import JobStore
from sinora_ai.pipeline import clean as clean_step
from sinora_ai.pipeline import compose as compose_step
from sinora_ai.pipeline import extract as extract_step
from sinora_ai.pipeline import segment as segment_step
from sinora_ai.pipeline import transcribe as transcribe_step
from sinora_ai.pipeline.audio import AudioFormatError, WavReader
from sinora_ai.pipeline.config import PipelineConfig
from sinora_ai.schemas import AiJobRequest, JobErrorCode, Stage
from sinora_ai.textproc.evidence import Evidence, EvidenceConfig, index_segments, validate_block
from sinora_ai.textproc.facts import FactConfig
from sinora_ai.textproc.glossary import GlossaryEntry
from sinora_ai.textproc.merge import DraftItem, TopicSpan, assign_topics, number_items
from sinora_ai.textproc.names import suggest_names
from sinora_ai.textproc.narrative import (
    Paragraph,
    assemble_narrative,
    check_narrative,
    find_closing,
    find_opening,
)
from sinora_ai.textproc.speakers import (
    TranscriptSegment,
    check_speaker_labels,
    relabel_turns,
    renumber_segments,
    speaker_labels,
    speaker_summaries,
)
from sinora_ai.textproc.turns import Turn
from sinora_ai.uploads.media import Media, MediaError

STUB_SEGMENT_MS = 30_000
STUB_PARAGRAPH_SEGMENTS = 10  # satu paragraf per ±5 menit
STAGE_ERROR: dict[str, JobErrorCode] = {
    "normalize": "AUDIO_DECODE_FAILED",
    "diarize": "DIARIZATION_FAILED",
    "transcribe": "STT_FAILED",
    "clean": "LLM_UNAVAILABLE",
    "segment": "LLM_UNAVAILABLE",
    "extract": "LLM_UNAVAILABLE",
    "compose": "LLM_UNAVAILABLE",
    "validate": "LLM_INVALID_OUTPUT",
}


class StageError(Exception):
    def __init__(self, code: JobErrorCode, message: str) -> None:
        super().__init__(message)
        self.code = code
        self.message = message


@dataclass(frozen=True)
class SourceAudio:
    path: Path
    upload_id: str | None = None


@dataclass
class RunContext:
    job_id: str
    request: AiJobRequest
    config: PipelineConfig
    store: JobStore
    media: Media
    contracts_dir: Path
    resolve_sources: Callable[[], list[SourceAudio]]
    """Berkas audio berurutan; melempar StageError AUDIO_NOT_FOUND bila tidak tersedia."""
    stub_seconds: float = 0.0
    make_playback: bool = True
    engines: Engines = STUB_ENGINES
    outputs: dict[str, dict[str, Any]] = field(default_factory=dict)
    report_progress: Callable[[float], None] = field(default=lambda fraction: None)
    """Kemajuan dalam tahap berjalan (0..1); dipasang orchestrator, aman dari thread lain."""

    def out(self, stage: str) -> dict[str, Any]:
        return self.outputs[stage]


StageFn = Callable[[RunContext], Awaitable[dict[str, Any]]]


def _mmss(ms: int) -> str:
    s = ms // 1000
    return f"{s // 60:02d}:{s % 60:02d}"


def _stub_warning(stage: str) -> str:
    return f"Tahap {stage} masih stub"


async def _stub_pause(ctx: RunContext) -> None:
    if ctx.stub_seconds:
        await asyncio.sleep(ctx.stub_seconds)


def _require_audio(ctx: RunContext) -> None:
    """Tahap yang membaca audio gagal AUDIO_NOT_FOUND bila hasil normalisasi sudah dihapus."""
    if not ctx.store.normalized_path(ctx.job_id).exists():
        raise StageError("AUDIO_NOT_FOUND", "Audio hasil normalisasi tidak ada (sudah dihapus?).")


def _segments(ctx: RunContext) -> list[TranscriptSegment]:
    return [TranscriptSegment.from_dict(s) for s in ctx.out("clean")["segments"]]


def _starts(segments: list[TranscriptSegment]) -> dict[int, int]:
    return {s.id: s.start_ms for s in segments}


# ---------- normalize (nyata) ----------


async def normalize(ctx: RunContext) -> dict[str, Any]:
    sources = ctx.resolve_sources()
    durations: list[int] = []
    try:
        for src in sources:
            durations.append(await ctx.media.probe_duration_ms(src.path))
    except MediaError as exc:
        raise StageError("AUDIO_DECODE_FAILED", exc.message) from exc
    if sum(durations) > MAX_DURATION_MS:
        raise StageError("AUDIO_TOO_LONG", "Total durasi rekaman lebih dari 4 jam.")
    dst = ctx.store.normalized_path(ctx.job_id)
    tmp = dst.with_name(".normalized.tmp.wav")
    try:
        await ctx.media.normalize_wav([s.path for s in sources], tmp)
        tmp.replace(dst)
        duration = await ctx.media.probe_duration_ms(dst)
    except MediaError as exc:
        tmp.unlink(missing_ok=True)
        raise StageError("AUDIO_DECODE_FAILED", exc.message) from exc
    offsets, acc = [], 0
    for d in durations:
        offsets.append(acc)
        acc += d
    output: dict[str, Any] = {
        "wav": dst.name,
        "duration_ms": duration,
        "sources": [
            {"upload_id": s.upload_id, "duration_ms": d, "offset_ms": o}
            for s, d, o in zip(sources, durations, offsets, strict=True)
        ],
        "playback_etag": None,
        "warnings": [],
    }
    if ctx.make_playback:
        # Pemutar per job dari audio yang sama dengan linimasa segments[].start_ms.
        playback = ctx.store.playback_path(ctx.job_id)
        tmp_mp3 = playback.with_name(".playback.tmp.mp3")
        try:
            await ctx.media.transcode_mp3(dst, tmp_mp3)
            output["playback_etag"] = hashlib.sha256(tmp_mp3.read_bytes()).hexdigest()
            tmp_mp3.replace(playback)
        except MediaError:
            tmp_mp3.unlink(missing_ok=True)
            output["warnings"].append("Audio pemutar job gagal dibuat; pemutaran tidak tersedia.")
    return output


# ---------- mesin atau stub ----------


async def diarize(ctx: RunContext) -> dict[str, Any]:
    _require_audio(ctx)
    loader = ctx.engines.diarizer
    if loader is None:  # STUB (B-M1-02)
        await _stub_pause(ctx)
        duration = ctx.out("normalize")["duration_ms"]
        return _diarize_output([Turn(0, duration, "stub_0")], [_stub_warning("diarize")])
    wav = ctx.store.normalized_path(ctx.job_id)
    options, cfg = ctx.request.options, ctx.config.diarization
    min_speakers = options.min_speakers or cfg.min_speakers
    max_speakers = options.max_speakers or cfg.max_speakers

    def run() -> list[Turn]:
        with gpu.loaded(loader, "diarisasi") as diarizer:
            return diarizer.diarize(wav, min_speakers, max_speakers)

    raw = await asyncio.to_thread(run)
    if not raw:
        raise StageError("DIARIZATION_FAILED", "Tidak ada ucapan yang terdeteksi di rekaman.")
    return _diarize_output(raw, [])


def _diarize_output(raw: list[Turn], warnings: list[str]) -> dict[str, Any]:
    labels = speaker_labels(raw)
    turns = relabel_turns(raw, labels)
    return {
        "turns": transcribe_step.turns_to_dicts(turns),
        "raw_labels": labels,
        "speakers": [
            {
                "label": s.label,
                "talk_time_ms": s.talk_time_ms,
                "sample": {"start_ms": s.sample.start_ms, "end_ms": s.sample.end_ms},
                "suggested_name": None,
            }
            for s in speaker_summaries(turns)
        ],
        "warnings": warnings,
    }


async def transcribe(ctx: RunContext) -> dict[str, Any]:
    _require_audio(ctx)
    loader = ctx.engines.asr
    if loader is None:
        return await _stub_transcribe(ctx)
    try:
        reader = WavReader(ctx.store.normalized_path(ctx.job_id))
    except (AudioFormatError, OSError) as exc:
        raise StageError("STT_FAILED", f"Audio hasil normalisasi tidak terbaca: {exc}") from exc
    turns = transcribe_step.turns_from_dicts(ctx.out("diarize")["turns"])
    probe_loader = ctx.engines.speech_probe
    cfg = ctx.config
    hotwords = None
    if cfg.asr.hotwords_from_glossary:
        hotwords = transcribe_step.hotword_text(cfg.asr.hotwords, [g.term for g in _glossary(ctx)])

    def run() -> transcribe_step.TranscribeOutcome:
        probe = probe_loader() if probe_loader is not None else None
        with gpu.loaded(loader, "ASR") as asr:
            return transcribe_step.transcribe_chunks(
                reader,
                turns,
                cfg.chunks,
                cfg.vad,
                asr,
                probe,
                hotwords,
                low_confidence_threshold=cfg.asr.low_confidence_threshold,
                on_progress=ctx.report_progress,
            )

    try:
        outcome = await asyncio.to_thread(run)
    except EngineUnavailable as exc:
        raise StageError("STT_FAILED", f"Mesin ASR tidak dapat dimuat: {exc}") from exc
    if not outcome.segments:
        raise StageError("STT_FAILED", "Tidak ada ucapan yang berhasil ditranskripsi.")
    return {
        "segments": [s.to_dict() for s in outcome.segments],
        "stats": outcome.stats.as_dict(),
        "audit": outcome.audit,
        "warnings": outcome.warnings,
    }


async def _stub_transcribe(ctx: RunContext) -> dict[str, Any]:  # STUB (B-M1-02)
    await _stub_pause(ctx)
    duration = ctx.out("normalize")["duration_ms"]
    if duration <= 0:
        raise StageError("STT_FAILED", "Audio kosong.")
    speaker = ctx.out("diarize")["turns"][0]["speaker"]
    raw: list[TranscriptSegment] = []
    for n, start in enumerate(range(0, duration, STUB_SEGMENT_MS), start=1):
        end = min(start + STUB_SEGMENT_MS, duration)
        text = f"[stub] segmen {n} ({_mmss(start)}-{_mmss(end)})"
        raw.append(TranscriptSegment(n, start, end, speaker, text, ""))
    segments, _ = renumber_segments(raw)
    return {
        "segments": [s.to_dict() for s in segments],
        "warnings": [_stub_warning("transcribe")],
    }


# ---------- clean (nyata) ----------


async def clean(ctx: RunContext) -> dict[str, Any]:
    glossary = _glossary(ctx)
    outcome = clean_step.apply_rules(
        ctx.out("transcribe")["segments"], glossary, ctx.config.clean.glossary_fuzzy_threshold
    )
    llm = ctx.engines.llm
    polish = ctx.config.clean.llm and llm is not None
    if polish and llm is not None:
        outcome = await clean_step.polish(llm, outcome, glossary)
    return {
        "segments": outcome.segments,
        "stats": outcome.stats.as_dict(),
        "prompt": clean_step.PROMPT if polish else None,
        "glossary_terms": len(glossary),
        "warnings": outcome.warnings,
    }


def _glossary(ctx: RunContext) -> list[GlossaryEntry]:
    """Glosarium dasar (konfigurasi) digabung glosarium permintaan job, tanpa duplikat."""
    return clean_step.merged_glossary(ctx.config.glossary, ctx.request.glossary)


def _fact_config(ctx: RunContext) -> FactConfig:
    """Istilah glosarium rapat dan dasar tidak dianggap fakta baru (akronim umum juga)."""
    return FactConfig(known_terms=clean_step.known_terms(_glossary(ctx)))


# ---------- mesin atau stub ----------


async def segment(ctx: RunContext) -> dict[str, Any]:
    segments = _segments(ctx)
    duration = ctx.out("normalize")["duration_ms"]
    meeting = ctx.request.meeting
    llm = ctx.engines.llm
    loader = ctx.engines.embedder
    warnings: list[str] = []

    async def run(embedder: Embedder) -> segment_step.SegmentOutcome:
        return await segment_step.run_segment(
            segments, duration, meeting.title, meeting.agenda, ctx.config.segment, embedder, llm
        )

    # LLM tidak dilepas di sini: orchestrator melepasnya setelah tahap LLM terakhir (R5.9).
    if loader is None:
        warnings.append(
            "Segmentasi topik memakai kemiripan kata kunci (model embedding tidak dipakai)"
        )
        outcome = await run(BowEmbedder())
    else:
        with gpu.loaded(loader, "embedding") as embedder:
            outcome = await run(embedder)
    return {
        "topics": outcome.topics,
        "method": outcome.method,
        "warnings": [*warnings, *outcome.warnings],
    }


async def extract(ctx: RunContext) -> dict[str, Any]:
    llm = ctx.engines.llm
    if llm is None:
        return await _stub_extract(ctx)
    segments = _segments(ctx)
    meeting = ctx.request.meeting
    try:
        outcome = await extract_step.run_extract(
            llm,
            segments,
            _topic_spans(ctx),
            meeting.title,
            meeting.date,
            ctx.config.extract,
            ctx.config.validate_.fuzzy_threshold,
            on_progress=ctx.report_progress,
        )
    except LlmUnavailable as exc:
        raise StageError("LLM_UNAVAILABLE", exc.message) from exc
    return {
        "items": [_item_dict(i) for i in outcome.items],
        "prompt": ctx.config.extract.prompt,
        "stats": {
            "windows": outcome.windows,
            "failed_windows": outcome.failed_windows,
            "near_duplicates": outcome.near_duplicates,
        },
        "warnings": outcome.warnings,
    }


def _topic_spans(ctx: RunContext) -> list[TopicSpan]:
    return [TopicSpan(t["id"], t["start_ms"], t["end_ms"]) for t in ctx.out("segment")["topics"]]


def _draft(item: dict[str, Any]) -> DraftItem:
    return DraftItem(
        section=item["section"],
        text=item["text"],
        evidence=tuple(_evidence(item)),
        speakers=tuple(item["speakers"]),
        assignee=item["assignee"],
        due_date=item["due_date"],
        topic_id=item["topic_id"],
        id=item["id"],
    )


async def _stub_extract(ctx: RunContext) -> dict[str, Any]:  # STUB (B-M1-02)
    await _stub_pause(ctx)
    segments = _segments(ctx)
    first = segments[0]
    draft = DraftItem(
        section="pokok_pembahasan",
        text="Pokok pembahasan belum diekstraksi (tahap extract masih stub).",
        evidence=(Evidence(first.id, first.text_raw),),
        speakers=(first.speaker,) if first.speaker else (),
    )
    starts = _starts(segments)
    items = number_items(assign_topics([draft], _topic_spans(ctx), starts), starts)
    return {"items": [_item_dict(i) for i in items], "warnings": [_stub_warning("extract")]}


def _item_dict(item: DraftItem) -> dict[str, Any]:
    return {
        "id": item.id,
        "section": item.section,
        "topic_id": item.topic_id,
        "text": item.text,
        "speakers": list(item.speakers),
        "evidence": [{"segment_id": e.segment_id, "quote": e.quote} for e in item.evidence],
        "assignee": item.assignee,
        "due_date": item.due_date,
    } | ({"review": item.review} if item.review else {})


def _paragraph_dicts(paragraphs: Sequence[Paragraph]) -> list[dict[str, Any]]:
    return [
        {
            "no": p.no,
            "text": p.text,
            "evidence": [{"segment_id": e.segment_id, "quote": e.quote} for e in p.evidence],
            "item_ids": list(p.item_ids),
        }
        | ({"review": p.review} if p.review else {})
        for p in paragraphs
    ]


async def compose(ctx: RunContext) -> dict[str, Any]:
    llm = ctx.engines.llm
    if llm is None:
        return await _stub_compose(ctx)
    segments = _segments(ctx)
    cfg = ctx.config
    meeting = ctx.request.meeting
    params = compose_step.ComposeParams(
        meeting_title=meeting.title,
        meeting_date=meeting.date,
        mode=cfg.compose.mode,
        single_pass_max_ms=round(cfg.compose.single_pass_max_min * 60_000),
        quote_max_words=cfg.extract.quote_max_words,
        evidence_threshold=cfg.validate_.fuzzy_threshold,
        narrative_prompt=cfg.compose.prompt,
        consistency=cfg.compose.consistency,
        map_terms=cfg.compose.map_terms,
        facts=_fact_config(ctx),
    )
    titles = {t["id"]: t["title"] for t in ctx.out("segment")["topics"]}
    items = [_draft(i) for i in ctx.out("extract")["items"]]
    try:
        outcome = await compose_step.run_compose(
            llm,
            segments,
            items,
            _topic_spans(ctx),
            titles,
            params,
            ctx.engines.checker,
            on_progress=ctx.report_progress,
        )
    except LlmUnavailable as exc:
        raise StageError("LLM_UNAVAILABLE", exc.message) from exc
    return {
        "narrative": _paragraph_dicts(outcome.narrative.paragraphs),
        "items": [_item_dict(i) for i in outcome.items],
        "prompt": cfg.compose.prompt,
        "stats": outcome.stats.as_dict(),
        "warnings": outcome.warnings,
    }


async def _stub_compose(ctx: RunContext) -> dict[str, Any]:  # STUB (B-M1-02)
    await _stub_pause(ctx)
    segments = _segments(ctx)
    item_ids = [i["id"] for i in ctx.out("extract")["items"]]
    paragraphs = []
    for block, start in enumerate(range(0, len(segments), STUB_PARAGRAPH_SEGMENTS)):
        first = segments[start]
        paragraphs.append(
            Paragraph(
                text="Bagian rekaman ini belum dirangkum (tahap compose masih stub).",
                evidence=(Evidence(first.id, first.text_raw),),
                item_ids=tuple(item_ids) if block == 0 else (),
            )
        )
    assembled = assemble_narrative([paragraphs], _starts(segments), set(item_ids))
    return {
        "narrative": _paragraph_dicts(assembled.paragraphs),
        "warnings": [*assembled.warnings, _stub_warning("compose")],
    }


# ---------- validate (semi-nyata) ----------


def _evidence(block: dict[str, Any]) -> list[Evidence]:
    return [Evidence(e["segment_id"], e["quote"]) for e in block["evidence"]]


async def validate(ctx: RunContext) -> dict[str, Any]:
    """Bukti (textproc.evidence), struktur narasi (textproc.narrative), lalu skema AiResult 2.0."""
    segments = _segments(ctx)
    index = index_segments(segments)
    threshold = ctx.config.validate_.fuzzy_threshold
    facts = _fact_config(ctx)
    known_labels = {s.speaker for s in segments if s.speaker}
    unknown_labels: dict[str, None] = {}
    items = []
    # compose menulis ulang rincian ke bahasa baku; stub compose tidak mengubahnya.
    for item in ctx.out("compose").get("items") or ctx.out("extract")["items"]:
        item, unknown = _with_known_labels(item, known_labels)
        unknown_labels.update(dict.fromkeys(unknown))
        check = validate_block(
            item["text"], _evidence(item), index, EvidenceConfig(threshold, facts=facts)
        )
        items.append(_flag(item, check.flagged, check.flag_reason, bool(unknown)))
    narrative = []
    strict = EvidenceConfig(threshold, allow_fuzzy=False, facts=facts)
    for para in ctx.out("compose")["narrative"]:
        para, unknown = _with_known_labels(para, known_labels)
        unknown_labels.update(dict.fromkeys(unknown))
        check = validate_block(para["text"], _evidence(para), index, strict)
        narrative.append(_flag(para, check.flagged, check.flag_reason, bool(unknown)))

    starts = _starts(segments)
    problems = check_narrative(
        [
            Paragraph(p["text"], tuple(_evidence(p)), tuple(p["item_ids"]), p["no"])
            for p in narrative
        ],
        starts,
        {i["id"] for i in items},
        find_opening(segments),
        find_closing(segments),
    )
    if problems:
        raise StageError("LLM_INVALID_OUTPUT", "Narasi tidak valid: " + "; ".join(problems))

    warnings: list[str] = []
    if unknown_labels:
        warnings.append(
            "Label pembicara tidak dikenal di teks notula ("
            + ", ".join(unknown_labels)
            + "); blok terkait ditandai untuk ditinjau."
        )
    for stage in ("normalize", "diarize", "transcribe", "clean", "segment", "extract", "compose"):
        warnings += ctx.out(stage).get("warnings", [])
    result: dict[str, Any] = {
        "schema_version": "2.0",
        "job_id": ctx.job_id,
        "meeting_id": ctx.request.meeting_id,
        "audio": {"duration_ms": ctx.out("normalize")["duration_ms"]},
        "models": ctx.config.models(),
        "speakers": _speakers_with_names(ctx, segments),
        "segments": [s.to_dict() for s in segments],
        "topics": ctx.out("segment")["topics"],
        "items": items,
        "narrative": narrative,
        "timings_ms": {},
        "warnings": warnings,
    }
    errors = schema_errors(result, ctx.contracts_dir, "ai_result.schema.json")
    if errors:
        raise StageError("LLM_INVALID_OUTPUT", "Hasil tidak lolos skema: " + "; ".join(errors[:5]))
    return {"result": result, "warnings": []}


def _with_known_labels(
    block: dict[str, Any], known: set[str]
) -> tuple[dict[str, Any], tuple[str, ...]]:
    """Buang awalan `SPK_x:` asing (mis. `SPK_n` yang disalin LLM dari prompt) dan laporkan
    label asing yang tersisa; label sah tetap untuk diganti nama oleh web."""
    check = check_speaker_labels(block["text"], known)
    if check.text != block["text"]:
        block = block | {"text": check.text}
    return block, check.unknown


def _flag(
    block: dict[str, Any], flagged: bool, reason: str | None, unknown_label: bool = False
) -> dict[str, Any]:
    """Tanda validasi bukti; catatan pemeriksa konsistensi (`review`) dan label pembicara yang
    tidak ada di transkrip juga menandai blok.

    Kontrak hanya mengenal tiga alasan, jadi pernyataan yang bertentangan dengan transkrip,
    bersumber transkrip yang tidak jelas, atau menyebut pembicara yang tidak ada memakai
    `new_fact_in_text`."""
    out = {k: v for k, v in block.items() if k != "review"}
    if (block.get("review") or unknown_label) and not flagged:
        flagged, reason = True, "new_fact_in_text"
    return out | {"flagged": flagged, "flag_reason": reason}


def _speakers_with_names(
    ctx: RunContext, segments: list[TranscriptSegment]
) -> list[dict[str, Any]]:
    """R5.11: saran nama dari perkenalan/sapaan ke `suggested_name` (dikonfirmasi notulis)."""
    names = suggest_names(segments, ctx.request.meeting.participants)
    return [
        dict(s, suggested_name=names[s["label"]].name if s["label"] in names else None)
        for s in ctx.out("diarize")["speakers"]
    ]


STAGE_FUNCS: dict[Stage, StageFn] = {
    "normalize": normalize,
    "diarize": diarize,
    "transcribe": transcribe,
    "clean": clean,
    "segment": segment,
    "extract": extract,
    "compose": compose,
    "validate": validate,
}
STUB_STAGES: frozenset[str] = frozenset({"diarize", "transcribe", "extract", "compose"})
"""Tahap yang memakai keluaran pengganti bila mesinnya (diarisasi, ASR, LLM) tidak dipilih."""
