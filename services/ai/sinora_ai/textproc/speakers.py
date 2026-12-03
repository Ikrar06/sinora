"""Pasca-diarisasi (R5.2, R5.3): label `SPK_n`, waktu bicara, sampel suara, dan nomor segmen.

- `speaker_labels`: label mentah pyannote ("SPEAKER_03") → `SPK_1..n` menurut kemunculan pertama.
- `speaker_summaries`: `talk_time_ms` (gabungan interval tanpa hitung ganda) dan `sample` paling
  lama 5 detik dari wilayah bicara terpanjang yang tidak bertumpuk dengan pembicara lain, asal
  minimal 3 detik; bila tidak ada, dari wilayah bicara terpanjang (`sample_exclusive=False` bila
  bertumpuk).
- `renumber_segments`: urutkan segmen menurut waktu dan beri `id` 1..N, beserta peta id lama → baru
  untuk memperbarui rujukan bukti.
"""

from __future__ import annotations

import re
from collections.abc import Iterable, Mapping, Sequence
from dataclasses import dataclass, replace
from typing import Any

from sinora_ai.textproc.confidence import Span as ConfidenceSpan
from sinora_ai.textproc.confidence import spans_from_json, spans_to_json
from sinora_ai.textproc.turns import Span, Turn


@dataclass(frozen=True)
class SampleConfig:
    min_ms: int = 3000
    max_ms: int = 5000

    def __post_init__(self) -> None:
        if not 0 < self.min_ms <= self.max_ms:
            raise ValueError("harus 0 < min_ms <= max_ms")


@dataclass(frozen=True)
class SpeakerSummary:
    label: str
    talk_time_ms: int
    sample: Span
    sample_exclusive: bool
    """False bila pembicara ini selalu bertumpuk dengan pembicara lain (sampel kurang jelas)."""


@dataclass(frozen=True)
class TranscriptSegment:
    id: int
    start_ms: int
    end_ms: int
    speaker: str | None
    text_raw: str
    text_clean: str
    low_confidence: tuple[ConfidenceSpan, ...] | None = None
    """Rentang kata kurang yakin di `text_raw` (kontrak 2.2); None = tidak dihitung."""

    def to_dict(self) -> dict[str, Any]:
        """Bentuk `segments[]` AiResult; `low_confidence` hanya ada bila dihitung."""
        out: dict[str, Any] = {
            "id": self.id,
            "start_ms": self.start_ms,
            "end_ms": self.end_ms,
            "speaker": self.speaker,
            "text_raw": self.text_raw,
            "text_clean": self.text_clean,
        }
        if self.low_confidence is not None:
            out["low_confidence"] = spans_to_json(self.low_confidence)
        return out

    @classmethod
    def from_dict(cls, data: Mapping[str, Any]) -> TranscriptSegment:
        spans = data.get("low_confidence")
        return cls(
            int(data["id"]),
            int(data["start_ms"]),
            int(data["end_ms"]),
            data["speaker"],
            str(data["text_raw"]),
            str(data["text_clean"]),
            None if spans is None else spans_from_json(spans),
        )


def speaker_labels(turns: Iterable[Turn], prefix: str = "SPK_") -> dict[str, str]:
    """Peta label mentah → `SPK_n` berurutan menurut kemunculan pertama (seri: urutan masukan)."""
    ordered = sorted(enumerate(turns), key=lambda it: (it[1].start_ms, it[0]))
    labels: dict[str, str] = {}
    for _, t in ordered:
        if t.speaker not in labels:
            labels[t.speaker] = f"{prefix}{len(labels) + 1}"
    return labels


def relabel_turns(turns: Sequence[Turn], labels: Mapping[str, str]) -> list[Turn]:
    return [replace(t, speaker=labels.get(t.speaker, t.speaker)) for t in turns]


def speaker_summaries(
    turns: Sequence[Turn], config: SampleConfig | None = None
) -> list[SpeakerSummary]:
    """Ringkasan per pembicara, diurutkan menurut kemunculan pertama."""
    cfg = config or SampleConfig()
    order = list(speaker_labels(turns))
    by_speaker: dict[str, list[Span]] = {s: [] for s in order}
    for t in turns:
        if t.end_ms > t.start_ms:
            by_speaker[t.speaker].append(Span(t.start_ms, t.end_ms))

    out: list[SpeakerSummary] = []
    for spk in order:
        own = _union(by_speaker[spk])
        if not own:
            continue
        others = _union([sp for s, spans in by_speaker.items() if s != spk for sp in spans])
        exclusive = _subtract(own, others)
        # Wilayah tanpa tumpang tindih yang cukup panjang lebih jelas; bila tidak ada, pakai
        # wilayah bicara terpanjang walau sebagian bertumpuk.
        best_ex = _longest(exclusive)
        if best_ex is not None and best_ex.duration_ms >= cfg.min_ms:
            chosen, is_exclusive = best_ex, True
        else:
            chosen = _longest(own) or own[0]
            is_exclusive = not any(_overlaps(chosen, o) for o in others)
        talk = sum(sp.duration_ms for sp in own)
        out.append(SpeakerSummary(spk, talk, _center(chosen, cfg.max_ms), is_exclusive))
    return out


def renumber_segments(
    segments: Sequence[TranscriptSegment],
) -> tuple[list[TranscriptSegment], dict[int, int]]:
    """Urutkan menurut (start_ms, end_ms) dan beri id 1..N. Kembalikan juga peta id lama → baru.

    Id lama yang ganda hanya dipetakan ke kemunculan pertamanya."""
    ordered = sorted(enumerate(segments), key=lambda it: (it[1].start_ms, it[1].end_ms, it[0]))
    out: list[TranscriptSegment] = []
    id_map: dict[int, int] = {}
    for new_id, (_, seg) in enumerate(ordered, start=1):
        id_map.setdefault(seg.id, new_id)
        out.append(replace(seg, id=new_id))
    return out, id_map


def _longest(spans: list[Span]) -> Span | None:
    return max(spans, key=lambda sp: (sp.duration_ms, -sp.start_ms), default=None)


def _overlaps(a: Span, b: Span) -> bool:
    return a.start_ms < b.end_ms and b.start_ms < a.end_ms


def _union(spans: Iterable[Span]) -> list[Span]:
    merged: list[Span] = []
    for sp in sorted(spans, key=lambda s: (s.start_ms, s.end_ms)):
        if sp.end_ms <= sp.start_ms:
            continue
        if merged and sp.start_ms <= merged[-1].end_ms:
            merged[-1] = Span(merged[-1].start_ms, max(merged[-1].end_ms, sp.end_ms))
        else:
            merged.append(sp)
    return merged


def _subtract(spans: list[Span], cut: list[Span]) -> list[Span]:
    out: list[Span] = []
    for sp in spans:
        pieces = [sp]
        for c in cut:
            nxt: list[Span] = []
            for p in pieces:
                if c.end_ms <= p.start_ms or c.start_ms >= p.end_ms:
                    nxt.append(p)
                    continue
                if c.start_ms > p.start_ms:
                    nxt.append(Span(p.start_ms, c.start_ms))
                if c.end_ms < p.end_ms:
                    nxt.append(Span(c.end_ms, p.end_ms))
            pieces = nxt
        out.extend(pieces)
    return out


def _center(span: Span, max_ms: int) -> Span:
    if span.duration_ms <= max_ms:
        return span
    start = span.start_ms + (span.duration_ms - max_ms) // 2
    return Span(start, start + max_ms)


# ---------- label pembicara di teks keluaran LLM ----------

_LABEL_IN_TEXT_RE = re.compile(r"SPK_[0-9A-Za-z?]*")
_LEADING_LABEL_RE = re.compile(r"^\s*(SPK_[0-9A-Za-z?]*)\s*:\s*")


@dataclass(frozen=True)
class LabelCheck:
    text: str
    """Teks setelah awalan `SPK_x:` asing di awal dibuang (huruf pertama dikapitalkan)."""
    unknown: tuple[str, ...]
    """Label asing yang masih tersisa di teks (misalnya `SPK_n` di tengah kalimat)."""


def check_speaker_labels(text: str, known: Iterable[str]) -> LabelCheck:
    """Label pembicara yang tidak ada di transkrip, misalnya `SPK_n` yang disalin LLM dari
    contoh prompt, `SPK_?`, atau `SPK_9` padahal pembicara hanya tiga. Web tidak dapat
    menggantinya dengan nama, jadi label itu tidak boleh lolos diam-diam ke notula.

    Awalan gaya dialog `SPK_n: ...` di awal teks tidak membawa informasi, sehingga dibuang;
    label asing di tempat lain dilaporkan agar bloknya ditandai untuk ditinjau notulis."""
    labels = frozenset(known)
    out = text
    match = _LEADING_LABEL_RE.match(out)
    if match and match.group(1) not in labels:
        rest = out[match.end() :]
        out = rest[:1].upper() + rest[1:] if rest else rest
    unknown = tuple(
        dict.fromkeys(
            m.group(0) for m in _LABEL_IN_TEXT_RE.finditer(out) if m.group(0) not in labels
        )
    )
    return LabelCheck(out, unknown)
