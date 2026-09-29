"""Giliran diarisasi menjadi potongan siap-transkripsi (R5.3, ADR-002 diarize-then-transcribe).

Urutan langkah `build_chunks`:

1. Rapikan: potong ke `[0, audio_duration_ms]`, buang giliran berdurasi nol, urutkan menurut waktu.
2. Gabung giliran berurutan dari pembicara yang sama bila jedanya ≤ `merge_gap_ms`. "Berurutan"
   berarti tidak ada giliran pembicara lain yang dimulai di antaranya.
3. Kebijakan potongan pendek (durasi < `min_duration_ms`):
   - `drop` (default ADR-002): dibuang.
   - `merge`: ditempel sebagai bagian audio terpisah ke potongan panjang terdekat dari pembicara
     yang sama dalam jarak ≤ `short_merge_max_gap_ms`; yang tidak punya pasangan dibuang.
4. Padding `padding_ms` di kedua sisi setiap bagian audio, tidak melewati batas audio dan tidak
   masuk ke giliran pembicara lain lebih dari `max_pad_overlap_ms`. Bagian yang bertumpuk setelah
   padding disatukan.
"""

from __future__ import annotations

from collections.abc import Sequence
from dataclasses import dataclass, field
from typing import Literal

ShortSegmentPolicy = Literal["drop", "merge"]
ShortStandalonePolicy = Literal["drop", "transcribe"]


@dataclass(frozen=True)
class Turn:
    start_ms: int
    end_ms: int
    speaker: str

    @property
    def duration_ms(self) -> int:
        return self.end_ms - self.start_ms


@dataclass(frozen=True)
class Span:
    start_ms: int
    end_ms: int

    @property
    def duration_ms(self) -> int:
        return self.end_ms - self.start_ms


@dataclass(frozen=True)
class Chunk:
    """Satu unit untuk ASR. `parts` berurutan waktu; lebih dari satu hanya pada kebijakan `merge`.
    `turn_indices` adalah indeks giliran asal pada daftar masukan `build_chunks`."""

    index: int
    speaker: str
    parts: tuple[Span, ...]
    turn_indices: tuple[int, ...]

    @property
    def start_ms(self) -> int:
        return self.parts[0].start_ms

    @property
    def end_ms(self) -> int:
        return self.parts[-1].end_ms

    @property
    def duration_ms(self) -> int:
        """Total durasi audio yang dikirim ke ASR (jumlah durasi bagian)."""
        return sum(p.duration_ms for p in self.parts)


@dataclass(frozen=True)
class ChunkConfig:
    merge_gap_ms: int = 1000
    padding_ms: int = 300
    min_duration_ms: int = 500
    short_segments: ShortSegmentPolicy = "drop"
    short_merge_max_gap_ms: int = 5000
    short_standalone: ShortStandalonePolicy = "drop"
    """Kebijakan `merge`: potongan pendek tanpa giliran pembicara sama di dekatnya dibuang
    (`drop`) atau ditranskripsi sendiri (`transcribe`, lalu disaring filter halusinasi)."""
    max_pad_overlap_ms: int = 100

    def __post_init__(self) -> None:
        for name in (
            "merge_gap_ms",
            "padding_ms",
            "min_duration_ms",
            "short_merge_max_gap_ms",
            "max_pad_overlap_ms",
        ):
            if getattr(self, name) < 0:
                raise ValueError(f"{name} tidak boleh negatif")
        if self.short_segments not in ("drop", "merge"):
            raise ValueError(f"short_segments tidak dikenal: {self.short_segments!r}")
        if self.short_standalone not in ("drop", "transcribe"):
            raise ValueError(f"short_standalone tidak dikenal: {self.short_standalone!r}")


@dataclass(frozen=True)
class ChunkResult:
    chunks: tuple[Chunk, ...]
    dropped_turn_indices: tuple[int, ...]
    """Giliran masukan yang tidak masuk potongan mana pun (pendek, di luar audio, durasi nol)."""


@dataclass
class _Group:
    speaker: str
    start_ms: int
    end_ms: int
    turn_indices: list[int]
    extra: list[_Group] = field(default_factory=list)

    @property
    def duration_ms(self) -> int:
        return self.end_ms - self.start_ms


def build_chunks(
    turns: Sequence[Turn],
    audio_duration_ms: int,
    config: ChunkConfig | None = None,
) -> ChunkResult:
    cfg = config or ChunkConfig()
    if audio_duration_ms < 0:
        raise ValueError("audio_duration_ms tidak boleh negatif")
    for i, t in enumerate(turns):
        if t.end_ms < t.start_ms:
            raise ValueError(f"giliran #{i}: end_ms lebih kecil dari start_ms")

    clipped = _clip(turns, audio_duration_ms)
    groups = _merge_consecutive(clipped, cfg.merge_gap_ms)
    groups = _apply_short_policy(groups, cfg)

    chunks: list[Chunk] = []
    for g in sorted(groups, key=lambda g: (g.start_ms, g.end_ms)):
        members = sorted([g, *g.extra], key=lambda m: m.start_ms)
        raw_parts = [Span(m.start_ms, m.end_ms) for m in members]
        parts = _pad(raw_parts, g.speaker, clipped, audio_duration_ms, cfg)
        indices = tuple(sorted(i for m in members for i in m.turn_indices))
        chunks.append(Chunk(len(chunks), g.speaker, parts, indices))

    used = {i for c in chunks for i in c.turn_indices}
    dropped = tuple(i for i in range(len(turns)) if i not in used)
    return ChunkResult(tuple(chunks), dropped)


def _clip(turns: Sequence[Turn], audio_duration_ms: int) -> list[tuple[int, Turn]]:
    out: list[tuple[int, Turn]] = []
    for i, t in enumerate(turns):
        start = min(max(t.start_ms, 0), audio_duration_ms)
        end = min(max(t.end_ms, 0), audio_duration_ms)
        if end > start:
            out.append((i, Turn(start, end, t.speaker)))
    out.sort(key=lambda it: (it[1].start_ms, it[1].end_ms, it[0]))
    return out


def _merge_consecutive(clipped: list[tuple[int, Turn]], merge_gap_ms: int) -> list[_Group]:
    groups: list[_Group] = []
    for i, t in clipped:
        last = groups[-1] if groups else None
        if (
            last is not None
            and last.speaker == t.speaker
            and t.start_ms - last.end_ms <= merge_gap_ms
        ):
            last.end_ms = max(last.end_ms, t.end_ms)
            last.turn_indices.append(i)
        else:
            groups.append(_Group(t.speaker, t.start_ms, t.end_ms, [i]))
    return groups


def _apply_short_policy(groups: list[_Group], cfg: ChunkConfig) -> list[_Group]:
    long = [g for g in groups if g.duration_ms >= cfg.min_duration_ms]
    if cfg.short_segments == "drop":
        return long
    standalone: list[_Group] = []
    for s in (g for g in groups if g.duration_ms < cfg.min_duration_ms):
        best: tuple[int, int, _Group] | None = None
        for pos, g in enumerate(long):
            if g.speaker != s.speaker:
                continue
            gap = max(0, s.start_ms - g.end_ms, g.start_ms - s.end_ms)
            if gap > cfg.short_merge_max_gap_ms:
                continue
            # Jarak terkecil menang; bila seri, giliran yang lebih awal.
            if best is None or (gap, pos) < (best[0], best[1]):
                best = (gap, pos, g)
        if best is not None:
            best[2].extra.append(s)
        elif cfg.short_standalone == "transcribe":
            standalone.append(s)
    return long + standalone


def _pad(
    parts: list[Span],
    speaker: str,
    clipped: list[tuple[int, Turn]],
    audio_duration_ms: int,
    cfg: ChunkConfig,
) -> tuple[Span, ...]:
    others = [t for _, t in clipped if t.speaker != speaker]
    padded: list[Span] = []
    for p in parts:
        start = max(0, p.start_ms - cfg.padding_ms)
        end = min(audio_duration_ms, p.end_ms + cfg.padding_ms)
        # Giliran lain yang selesai sebelum bagian ini dimulai membatasi padding kiri; yang dimulai
        # setelah bagian ini selesai membatasi padding kanan. Giliran yang sudah bertumpuk dengan
        # bagian ini tidak membatasi, karena tumpang tindihnya sudah ada di audio asli.
        for o in others:
            if o.end_ms <= p.start_ms:
                start = max(start, min(p.start_ms, o.end_ms - cfg.max_pad_overlap_ms))
            if o.start_ms >= p.end_ms:
                end = min(end, max(p.end_ms, o.start_ms + cfg.max_pad_overlap_ms))
        padded.append(Span(start, end))

    merged: list[Span] = []
    for sp in sorted(padded, key=lambda sp: sp.start_ms):
        if merged and sp.start_ms <= merged[-1].end_ms:
            merged[-1] = Span(merged[-1].start_ms, max(merged[-1].end_ms, sp.end_ms))
        else:
            merged.append(sp)
    return tuple(merged)
