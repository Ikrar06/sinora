"""Tahap `merge` (R5.7): deduplikasi butir antarjendela, `topic_id`, dan nomor `I1..In`.

- `dedup_items`: butir dengan `section` sama dan kemiripan teks ≥ `threshold` (0,9) disatukan;
  bukti dan pembicara digabung, `assignee`/`due_date` diambil dari butir pertama yang mengisinya.
  Bila dua butir mengisi nilai berbeda, nilai dikosongkan dan dicatat di `warnings` karena tidak
  bisa dipastikan mana yang diucapkan.
- `assign_topics`: `topic_id` dari topik yang memuat waktu mulai segmen bukti paling awal.
- `number_items`: urutkan kronologis menurut segmen bukti paling awal dan beri id `I1..In`.
"""

from __future__ import annotations

from collections.abc import Mapping, Sequence
from dataclasses import dataclass, field, replace

from sinora_ai.textproc.evidence import Evidence
from sinora_ai.textproc.fuzzy import Scorer, resolve_scorer
from sinora_ai.textproc.text import normalize


@dataclass(frozen=True)
class DraftItem:
    section: str
    text: str
    evidence: tuple[Evidence, ...] = ()
    speakers: tuple[str, ...] = ()
    assignee: str | None = None
    due_date: str | None = None
    topic_id: str | None = None
    id: str | None = None


@dataclass(frozen=True)
class TopicSpan:
    id: str
    start_ms: int
    end_ms: int


@dataclass(frozen=True)
class MergeResult:
    items: tuple[DraftItem, ...]
    merged_from: tuple[tuple[int, ...], ...]
    """Untuk setiap butir hasil, indeks butir masukan yang disatukan ke dalamnya."""
    warnings: tuple[str, ...] = field(default=())


def dedup_items(
    items: Sequence[DraftItem], threshold: float = 0.9, scorer: Scorer | None = None
) -> MergeResult:
    if not 0.0 <= threshold <= 1.0:
        raise ValueError("threshold harus di antara 0 dan 1")
    sc = resolve_scorer(scorer)
    kept: list[DraftItem] = []
    sources: list[list[int]] = []
    conflicts: list[set[str]] = []
    warnings: list[str] = []
    for idx, item in enumerate(items):
        target = None
        norm = normalize(item.text)
        for k, other in enumerate(kept):
            if (
                other.section == item.section
                and sc.ratio(norm, normalize(other.text)) >= threshold * 100
            ):
                target = k
                break
        if target is None:
            kept.append(item)
            sources.append([idx])
            conflicts.append(set())
            continue
        base = kept[target]
        assignee, a_conflict = _pick(base.assignee, item.assignee, "assignee" in conflicts[target])
        due, d_conflict = _pick(base.due_date, item.due_date, "due_date" in conflicts[target])
        for name, hit in (("assignee", a_conflict), ("due_date", d_conflict)):
            if hit and name not in conflicts[target]:
                conflicts[target].add(name)
                warnings.append(
                    f"butir '{base.text[:40]}': {name} berbeda antarjendela; dikosongkan"
                )
        kept[target] = replace(
            base,
            evidence=_union_evidence(base.evidence, item.evidence),
            speakers=tuple(dict.fromkeys((*base.speakers, *item.speakers))),
            assignee=assignee,
            due_date=due,
        )
        sources[target].append(idx)
    return MergeResult(tuple(kept), tuple(tuple(s) for s in sources), tuple(warnings))


def _pick(a: str | None, b: str | None, conflicted: bool) -> tuple[str | None, bool]:
    if conflicted:
        return None, False
    if a is None or b is None or a == b:
        return (a if a is not None else b), False
    return None, True


def _union_evidence(a: Sequence[Evidence], b: Sequence[Evidence]) -> tuple[Evidence, ...]:
    seen: dict[tuple[int, str], Evidence] = {}
    for ev in (*a, *b):
        seen.setdefault((ev.segment_id, normalize(ev.quote)), ev)
    return tuple(seen.values())


def first_evidence_ms(
    evidence: Sequence[Evidence], segment_starts: Mapping[int, int]
) -> int | None:
    times = [segment_starts[e.segment_id] for e in evidence if e.segment_id in segment_starts]
    return min(times) if times else None


def assign_topics(
    items: Sequence[DraftItem],
    topics: Sequence[TopicSpan],
    segment_starts: Mapping[int, int],
) -> list[DraftItem]:
    """`topic_id` dari waktu segmen bukti paling awal. Tanpa bukti yang dikenal → `None`.

    Waktu di luar semua topik memakai topik terakhir yang sudah dimulai (atau topik pertama)."""
    ordered = sorted(topics, key=lambda t: (t.start_ms, t.end_ms))
    out: list[DraftItem] = []
    for item in items:
        t = first_evidence_ms(item.evidence, segment_starts)
        out.append(replace(item, topic_id=_topic_at(ordered, t) if t is not None else None))
    return out


def _topic_at(topics: Sequence[TopicSpan], t: int) -> str | None:
    if not topics:
        return None
    for tp in topics:
        if tp.start_ms <= t < tp.end_ms:
            return tp.id
    started = [tp for tp in topics if tp.start_ms <= t]
    return (started[-1] if started else topics[0]).id


def number_items(items: Sequence[DraftItem], segment_starts: Mapping[int, int]) -> list[DraftItem]:
    """Urutkan kronologis (butir tanpa bukti di akhir, urutan asli) lalu beri id I1..In."""
    keyed = sorted(
        enumerate(items), key=lambda it: chrono_key(it[0], it[1].evidence, segment_starts)
    )
    return [replace(item, id=f"I{n}") for n, (_, item) in enumerate(keyed, start=1)]


def chrono_key(
    position: int, evidence: Sequence[Evidence], segment_starts: Mapping[int, int]
) -> tuple[int, int, int]:
    """Kunci urut kronologis: yang berbukti menurut waktu, yang tanpa bukti di akhir."""
    t = first_evidence_ms(evidence, segment_starts)
    return (0, t, position) if t is not None else (1, 0, position)
