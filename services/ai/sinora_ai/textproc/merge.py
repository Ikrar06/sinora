"""Tahap `merge` (R5.7): deduplikasi butir antarjendela, `topic_id`, dan nomor `I1..In`.

- `dedup_items`: butir dengan `section` sama dan kemiripan teks ≥ `threshold` (0,9) disatukan;
  bukti dan pembicara digabung, `assignee`/`due_date` diambil dari butir pertama yang mengisinya.
  Bila dua butir mengisi nilai berbeda, nilai dikosongkan dan dicatat di `warnings` karena tidak
  bisa dipastikan mana yang diucapkan.
- `dedup_near`: butir yang hampir sama dari satu jendela (LLM kadang menulis satu pokok dua kali
  dengan kalimat berbeda) disatukan bila buktinya bertumpuk (≥ `min_evidence_overlap` dari bukti
  butir yang lebih sedikit) **dan** kata isinya bertumpuk (koefisien tumpang ≥ `min_word_overlap`).
  Hanya untuk `section` sama, atau pasangan `pokok_pembahasan`/`usulan`. Teks yang dipertahankan
  adalah yang kata isinya paling banyak; bukti dan pembicara digabung.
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
    review: str | None = None
    """Catatan pemeriksa konsistensi (bertentangan/ragu); `validate` menandai butir ini."""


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


# Kata tugas dan kata kerja pelaporan yang tidak membedakan isi butir.
_STOPWORDS: frozenset[str] = frozenset(
    {
        "pembicara", "bahwa", "yang", "dan", "di", "ke", "dari", "untuk", "dengan", "agar",
        "atau", "adalah", "pada", "dalam", "ini", "itu", "juga", "akan", "sebagai", "secara",
        "tidak", "bukan", "melainkan", "serta", "oleh", "saat", "harus", "dapat", "bisa", "perlu",
        "karena", "sehingga", "seperti", "hal", "tersebut", "para", "menjelaskan", "menyatakan",
        "menyarankan", "menekankan", "mengusulkan", "menyampaikan", "menegaskan", "usulan",
        "rapat", "peserta",
    }
)  # fmt: skip
# Pasangan section yang boleh disatukan selain section yang sama (urutan = prioritas section).
_NEAR_SECTIONS = ("usulan", "pokok_pembahasan")


def content_words(text: str) -> frozenset[str]:
    """Kata isi (tanpa kata tugas dan label `SPK_n`), dipangkas 6 huruf agar imbuhan akhir
    ("mengekspor"/"mengekspornya") tidak membedakan."""
    words = normalize(text).replace("-", " ").split()
    return frozenset(
        w[:6] for w in words if len(w) > 2 and w not in _STOPWORDS and not w.startswith("spk")
    )


def _overlap(a: frozenset[str] | set[int], b: frozenset[str] | set[int]) -> float:
    return len(a & b) / min(len(a), len(b)) if a and b else 0.0


def dedup_near(
    items: Sequence[DraftItem], min_evidence_overlap: float = 0.5, min_word_overlap: float = 0.5
) -> MergeResult:
    """Satukan butir yang hampir sama (lihat docstring modul). `min_word_overlap` 1 = mati."""
    kept: list[DraftItem] = []
    sources: list[list[int]] = []
    for idx, item in enumerate(items):
        segs = {e.segment_id for e in item.evidence}
        words = content_words(item.text)
        target = None
        for k, other in enumerate(kept):
            same = other.section == item.section
            near = {other.section, item.section} <= set(_NEAR_SECTIONS)
            if not (same or near) or min_word_overlap >= 1:
                continue
            if _overlap(segs, {e.segment_id for e in other.evidence}) < min_evidence_overlap:
                continue
            if _overlap(words, content_words(other.text)) >= min_word_overlap:
                target = k
                break
        if target is None:
            kept.append(item)
            sources.append([idx])
            continue
        base = kept[target]
        richer = item if len(words) > len(content_words(base.text)) else base
        section = min(base.section, item.section, key=_section_rank)
        kept[target] = replace(
            base,
            section=section,
            text=richer.text,
            evidence=_union_evidence(base.evidence, item.evidence),
            speakers=tuple(dict.fromkeys((*base.speakers, *item.speakers))),
            assignee=base.assignee or item.assignee,
            due_date=base.due_date or item.due_date,
        )
        sources[target].append(idx)
    return MergeResult(tuple(kept), tuple(tuple(s) for s in sources))


def _section_rank(section: str) -> int:
    return _NEAR_SECTIONS.index(section) if section in _NEAR_SECTIONS else -1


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
