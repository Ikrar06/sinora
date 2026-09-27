"""Tahap `diarize` dan `transcribe` (R5.2, R5.3, ADR-002 diarize-then-transcribe).

`transcribe_chunks` (sinkron, dijalankan di thread oleh tahap):

1. Giliran diarisasi → potongan (`textproc.turns.build_chunks`: gabung giliran pembicara sama,
   padding `chunks.pad_s`, potongan < `chunks.min_chunk_s` dibuang atau ditempel sesuai
   `chunks.short_segments`).
2. Gerbang hening/derau sebelum ASR: energi RMS potongan < `vad.min_rms_dbfs` → dibuang; bila VAD
   nyata tersedia, proporsi ucapan < `vad.min_speech_ratio` → dibuang.
3. ASR per potongan **tanpa konteks antar-potongan** (tiap potongan berdiri sendiri).
4. Filter halusinasi (`textproc.hallucination`): dulu per potongan teks ASR (frasa khas,
   pengulangan, kepadatan), lalu per potongan audio atas teks yang tersisa (frasa sopan pada
   potongan pendek yang berdiri sendiri, skor tanpa ucapan, rasio ucapan VAD, posisi di rapat).
5. Setiap potongan teks ASR menjadi satu segmen; waktunya dipetakan dari audio gabungan bagian
   potongan ke linimasa rekaman asli, lalu segmen diberi `id` 1..N urut waktu.
"""

from __future__ import annotations

from dataclasses import dataclass, field
from typing import Any

from sinora_ai.engines.base import AsrEngine, SpeechProbe
from sinora_ai.live.segmenter import rms_dbfs
from sinora_ai.pipeline.audio import WavReader, to_absolute_ms
from sinora_ai.pipeline.config import ChunksConfig, VadConfig
from sinora_ai.textproc.hallucination import assess_chunk
from sinora_ai.textproc.speakers import TranscriptSegment, renumber_segments
from sinora_ai.textproc.turns import Chunk, ChunkConfig, Turn, build_chunks


def chunk_config(cfg: ChunksConfig) -> ChunkConfig:
    return ChunkConfig(
        padding_ms=round(cfg.pad_s * 1000),
        min_duration_ms=round(cfg.min_chunk_s * 1000),
        short_segments=cfg.short_segments,
        short_merge_max_gap_ms=round(cfg.merge_max_gap_s * 1000),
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


def _gate(pcm: bytes, vad: VadConfig, probe: SpeechProbe | None) -> tuple[bool, float | None]:
    """(layak dikirim ke ASR?, rasio ucapan VAD bila ada)."""
    if not pcm or rms_dbfs(pcm) < vad.min_rms_dbfs:
        return False, None
    if probe is None:
        return True, None
    ratio = probe.speech_ratio(pcm)
    return ratio >= vad.min_speech_ratio, ratio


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
) -> list[TranscriptSegment]:
    out = asr.transcribe(pcm)
    # Saring potongan teks dulu (frasa khas, pengulangan, kepadatan), agar satu halusinasi di ujung
    # potongan audio tidak ikut membuang ucapan yang sah di depannya.
    kept: list[tuple[int, int, str]] = []
    for piece in out.pieces:
        text = " ".join(piece.text.split())
        if not text:
            continue
        duration = max(1, piece.end_ms - piece.start_ms)
        if assess_chunk(text, duration, standalone=False).drop:
            stats.pieces_dropped += 1
            continue
        kept.append((piece.start_ms, piece.end_ms, text))
    if not kept:
        return []
    verdict = assess_chunk(
        " ".join(t for _, _, t in kept),
        chunk.duration_ms,
        standalone=len(chunk.parts) == 1,
        no_speech_prob=out.no_speech_prob,
        avg_logprob=out.avg_logprob,
        speech_ratio=signals.speech_ratio,
        position_ratio=signals.position_ratio,
        previous_text=signals.previous_text,
    )
    stats.flagged += len(verdict.flags)
    if verdict.drop:
        stats.hallucination_dropped += 1
        return []
    segments = []
    for start_rel, end_rel, text in kept:
        start = to_absolute_ms(start_rel, chunk.parts)
        end = max(start + 1, to_absolute_ms(end_rel, chunk.parts))
        segments.append(TranscriptSegment(0, start, end, chunk.speaker, text, ""))
    return segments


def transcribe_chunks(
    reader: WavReader,
    turns: list[Turn],
    chunks_cfg: ChunksConfig,
    vad_cfg: VadConfig,
    asr: AsrEngine,
    probe: SpeechProbe | None,
) -> TranscribeOutcome:
    stats = TranscribeStats()
    plan = build_chunks(turns, reader.duration_ms, chunk_config(chunks_cfg))
    stats.chunks = len(plan.chunks)
    stats.short_turns_dropped = len(plan.dropped_turn_indices)
    raw: list[TranscriptSegment] = []
    duration = max(1, reader.duration_ms)
    for chunk in plan.chunks:
        pcm = reader.read_parts(chunk.parts)
        ok, speech_ratio = _gate(pcm, vad_cfg, probe)
        if not ok:
            stats.silent_dropped += 1
            continue
        signals = _ChunkSignals(
            speech_ratio, chunk.start_ms / duration, raw[-1].text_raw if raw else None
        )
        raw += _transcribe_chunk(chunk, pcm, asr, signals, stats)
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
    return TranscribeOutcome(segments, stats, warnings)


def turns_to_dicts(turns: list[Turn]) -> list[dict[str, Any]]:
    return [{"start_ms": t.start_ms, "end_ms": t.end_ms, "speaker": t.speaker} for t in turns]


def turns_from_dicts(items: list[dict[str, Any]]) -> list[Turn]:
    return [Turn(int(t["start_ms"]), int(t["end_ms"]), str(t["speaker"])) for t in items]
