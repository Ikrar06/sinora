"""Tahap `diarize` dan `transcribe` (R5.2, R5.3, ADR-002 diarize-then-transcribe).

`transcribe_chunks` (sinkron, dijalankan di thread oleh tahap):

1. Giliran diarisasi → potongan (`textproc.turns.build_chunks`: gabung giliran pembicara sama bila
   jedanya ≤ `chunks.merge_gap_s` (bawaan 3 detik), padding `chunks.pad_s`, potongan <
   `chunks.min_chunk_s` dibuang atau ditempel sesuai `chunks.short_segments`).
2. Gerbang hening/derau sebelum ASR: energi RMS potongan < `vad.min_rms_dbfs` → dibuang; bila VAD
   nyata tersedia, proporsi ucapan < `vad.min_speech_ratio` → dibuang.
3. ASR per potongan **tanpa konteks antar-potongan** (tiap potongan berdiri sendiri). Bila
   `asr.hotwords_from_glossary`, istilah glosarium dikirim sebagai `hotwords` faster-whisper
   (kandidat uji, bukan `initial_prompt`). Dengan `short_segments: merge` dan
   `chunks.short_standalone: transcribe`, potongan pendek tanpa tetangga pembicara sama
   ditranskripsi sendiri lalu disaring filter halusinasi (frasa sopan pada potongan pendek).
4. Filter halusinasi (`textproc.hallucination`): dulu per potongan teks ASR (frasa khas,
   pengulangan, kepadatan), lalu per potongan audio atas teks yang tersisa (frasa sopan pada
   potongan pendek yang berdiri sendiri, skor tanpa ucapan, rasio ucapan VAD, posisi di rapat).
Setiap giliran atau potongan yang dibuang, dan setiap teks yang ditandai, dicatat di
`TranscribeOutcome.audit` (waktu, alasan, tindakan) untuk ditinjau notulis dan benchmark C. Audit
disimpan di checkpoint tahap, tidak di AiResult.

5. Setiap potongan teks ASR menjadi satu segmen; waktunya dipetakan dari audio gabungan bagian
   potongan ke linimasa rekaman asli, lalu segmen diberi `id` 1..N urut waktu.
6. Bila `asr.low_confidence_threshold` diisi dan mesin memberi probabilitas kata, kata di bawah
   ambang dicatat sebagai rentang karakter `low_confidence` pada `text_raw` (kontrak 2.2).
"""

from __future__ import annotations

import math
from collections.abc import Callable, Sequence
from dataclasses import dataclass, field
from typing import Any

from sinora_ai.engines.base import AsrEngine, AsrWord, SpeechProbe
from sinora_ai.live.segmenter import rms_dbfs
from sinora_ai.pipeline.audio import WavReader, to_absolute_ms
from sinora_ai.pipeline.config import ChunksConfig, VadConfig
from sinora_ai.textproc.confidence import WordScore, low_confidence_spans
from sinora_ai.textproc.hallucination import assess_chunk
from sinora_ai.textproc.speakers import TranscriptSegment, renumber_segments
from sinora_ai.textproc.turns import Chunk, ChunkConfig, Turn, build_chunks

MAX_HOTWORDS_CHARS = 400
"""Batas panjang `hotwords`: faster-whisper memasukkannya ke prompt (paling banyak ±224 token)."""


def hotword_text(base: str | None, terms: Sequence[str]) -> str | None:
    """`asr.hotwords` + istilah glosarium tanpa duplikat, dipotong per istilah di
    `MAX_HOTWORDS_CHARS`. None bila kosong (mesin memakai bawaannya)."""
    words: list[str] = []
    seen: set[str] = set()
    for item in [base or "", *terms]:
        item = " ".join(item.split())
        if item and item.casefold() not in seen:
            if len(" ".join([*words, item])) > MAX_HOTWORDS_CHARS:
                break
            seen.add(item.casefold())
            words.append(item)
    return " ".join(words) or None


def chunk_config(cfg: ChunksConfig) -> ChunkConfig:
    return ChunkConfig(
        merge_gap_ms=round(cfg.merge_gap_s * 1000),
        padding_ms=round(cfg.pad_s * 1000),
        min_duration_ms=round(cfg.min_chunk_s * 1000),
        short_segments=cfg.short_segments,
        short_merge_max_gap_ms=round(cfg.merge_max_gap_s * 1000),
        short_standalone=cfg.short_standalone,
    )


@dataclass
class TranscribeStats:
    chunks: int = 0
    short_turns_dropped: int = 0
    silent_dropped: int = 0
    hallucination_dropped: int = 0
    pieces_dropped: int = 0
    flagged: int = 0
    segments: int = 0

    def as_dict(self) -> dict[str, int]:
        return dict(self.__dict__)


@dataclass
class TranscribeOutcome:
    segments: list[TranscriptSegment]
    stats: TranscribeStats
    warnings: list[str] = field(default_factory=list)
    audit: list[dict[str, Any]] = field(default_factory=list)
    """Giliran/potongan/teks yang dibuang atau ditandai: {stage, action, start_ms, end_ms, ...}."""


def _audit(
    audit: list[dict[str, Any]] | None, step: str, action: str, start: int, end: int, **extra: Any
) -> None:
    if audit is not None:
        audit.append({"step": step, "action": action, "start_ms": start, "end_ms": end, **extra})


def _gate(pcm: bytes, vad: VadConfig, probe: SpeechProbe | None) -> tuple[bool, float | None]:
    """(layak dikirim ke ASR?, rasio ucapan VAD bila ada)."""
    if not pcm or rms_dbfs(pcm) < vad.min_rms_dbfs:
        return False, None
    if probe is None:
        return True, None
    ratio = probe.speech_ratio(pcm)
    return ratio >= vad.min_speech_ratio, ratio


def _low_confidence(
    text: str, words: tuple[AsrWord, ...], threshold: float | None
) -> tuple[tuple[int, int, float], ...] | None:
    """None bila fitur mati atau mesin tidak memberi probabilitas kata (field tidak dikirim)."""
    if threshold is None or not words:
        return None
    return low_confidence_spans(text, (WordScore(w.text, w.probability) for w in words), threshold)


@dataclass(frozen=True)
class _ChunkSignals:
    speech_ratio: float | None
    position_ratio: float
    previous_text: str | None


def _transcribe_chunk(
    chunk: Chunk,
    pcm: bytes,
    asr: AsrEngine,
    signals: _ChunkSignals,
    stats: TranscribeStats,
    audit: list[dict[str, Any]] | None = None,
    hotwords: str | None = None,
    low_confidence_threshold: float | None = None,
) -> list[TranscriptSegment]:
    out = asr.transcribe(pcm, hotwords=hotwords)
    # Saring potongan teks dulu (frasa khas, pengulangan, kepadatan), agar satu halusinasi di ujung
    # potongan audio tidak ikut membuang ucapan yang sah di depannya.
    kept: list[tuple[int, int, str, tuple[AsrWord, ...]]] = []
    for piece in out.pieces:
        text = " ".join(piece.text.split())
        if not text:
            continue
        duration = max(1, piece.end_ms - piece.start_ms)
        piece_verdict = assess_chunk(text, duration, standalone=False)
        if piece_verdict.drop:
            stats.pieces_dropped += 1
            _audit(
                audit,
                "hallucination_piece",
                "dropped",
                to_absolute_ms(piece.start_ms, chunk.parts),
                to_absolute_ms(piece.end_ms, chunk.parts),
                reasons=list(piece_verdict.reasons),
                text=text,
            )
            continue
        kept.append((piece.start_ms, piece.end_ms, text, piece.words))
    if not kept:
        return []
    verdict = assess_chunk(
        " ".join(t for _, _, t, _ in kept),
        chunk.duration_ms,
        standalone=len(chunk.parts) == 1,
        no_speech_prob=out.no_speech_prob,
        avg_logprob=out.avg_logprob,
        speech_ratio=signals.speech_ratio,
        position_ratio=signals.position_ratio,
        previous_text=signals.previous_text,
    )
    stats.flagged += len(verdict.flags)
    joined = " ".join(t for _, _, t, _ in kept)
    if verdict.flags:
        _audit(
            audit,
            "hallucination_chunk",
            "flagged",
            chunk.start_ms,
            chunk.end_ms,
            reasons=list(verdict.flags),
            text=joined,
        )
    if verdict.drop:
        stats.hallucination_dropped += 1
        _audit(
            audit,
            "hallucination_chunk",
            "dropped",
            chunk.start_ms,
            chunk.end_ms,
            reasons=list(verdict.reasons),
            text=joined,
        )
        return []
    segments = []
    for start_rel, end_rel, text, words in kept:
        start = to_absolute_ms(start_rel, chunk.parts)
        end = max(start + 1, to_absolute_ms(end_rel, chunk.parts))
        spans = _low_confidence(text, words, low_confidence_threshold)
        segments.append(TranscriptSegment(0, start, end, chunk.speaker, text, "", spans))
    return segments


def transcribe_chunks(
    reader: WavReader,
    turns: list[Turn],
    chunks_cfg: ChunksConfig,
    vad_cfg: VadConfig,
    asr: AsrEngine,
    probe: SpeechProbe | None,
    hotwords: str | None = None,
    low_confidence_threshold: float | None = None,
    on_progress: Callable[[float], None] | None = None,
) -> TranscribeOutcome:
    stats = TranscribeStats()
    audit: list[dict[str, Any]] = []
    plan = build_chunks(turns, reader.duration_ms, chunk_config(chunks_cfg))
    stats.chunks = len(plan.chunks)
    stats.short_turns_dropped = len(plan.dropped_turn_indices)
    for index in plan.dropped_turn_indices:
        turn = turns[index]
        _audit(
            audit,
            "short_turn",
            "dropped",
            turn.start_ms,
            turn.end_ms,
            speaker=turn.speaker,
            reasons=[f"giliran lebih pendek dari {chunks_cfg.min_chunk_s} detik"],
        )
    raw: list[TranscriptSegment] = []
    duration = max(1, reader.duration_ms)
    for done, chunk in enumerate(plan.chunks):
        if on_progress is not None:
            on_progress(done / len(plan.chunks))
        pcm = reader.read_parts(chunk.parts)
        ok, speech_ratio = _gate(pcm, vad_cfg, probe)
        if not ok:
            stats.silent_dropped += 1
            level = rms_dbfs(pcm) if pcm else None
            if level is not None and not math.isfinite(level):
                level = None  # hening penuh (-inf) tidak valid di JSON
            _audit(
                audit,
                "gate",
                "dropped",
                chunk.start_ms,
                chunk.end_ms,
                speaker=chunk.speaker,
                rms_dbfs=None if level is None else round(level, 1),
                speech_ratio=None if speech_ratio is None else round(speech_ratio, 3),
                reasons=["hening atau derau (di bawah ambang energi atau rasio ucapan)"],
            )
            continue
        signals = _ChunkSignals(
            speech_ratio, chunk.start_ms / duration, raw[-1].text_raw if raw else None
        )
        raw += _transcribe_chunk(
            chunk, pcm, asr, signals, stats, audit, hotwords, low_confidence_threshold
        )
    segments, _ = renumber_segments(raw)
    stats.segments = len(segments)
    warnings = []
    if stats.silent_dropped:
        warnings.append(f"{stats.silent_dropped} potongan dilewati karena hening atau derau")
    dropped = stats.hallucination_dropped + stats.pieces_dropped
    if dropped:
        warnings.append(f"{dropped} teks ASR dibuang karena terdeteksi halusinasi")
    if stats.flagged:
        warnings.append(
            f"{stats.flagged} teks ASR mirip halusinasi tetapi dibiarkan; periksa saat meninjau"
        )
    return TranscribeOutcome(segments, stats, warnings, audit)


def turns_to_dicts(turns: list[Turn]) -> list[dict[str, Any]]:
    return [{"start_ms": t.start_ms, "end_ms": t.end_ms, "speaker": t.speaker} for t in turns]


def turns_from_dicts(items: list[dict[str, Any]]) -> list[Turn]:
    return [Turn(int(t["start_ms"]), int(t["end_ms"]), str(t["speaker"])) for t in items]
