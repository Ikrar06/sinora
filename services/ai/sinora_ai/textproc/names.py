"""Saran nama pembicara (R5.11, pendukung KF-09) dari transkrip, tanpa model.

Dua sumber, dengan bukti segmen:

1. **Perkenalan diri** ("nama saya Andi", "saya Kepala Bidang Verifikasi", "saya dari bidang
   perencanaan") → untuk pembicara segmen itu.
2. **Sapaan saat mempersilakan** ("silakan Pak Kabid", "baik, Bu Sari, silakan") di akhir segmen →
   untuk pembicara **berikutnya** bila berbeda dari penyapa.

Bila `participants` rapat diisi, saran hanya diterima jika cocok (fuzzy) dengan salah satu peserta
dan yang dipakai adalah tulisan peserta itu. Perkenalan diri mengalahkan sapaan; bila satu label
punya beberapa kandidat, dipilih yang paling sering. Hasil hanya ke `speakers[].suggested_name`;
notulis yang mengonfirmasi (tidak pernah diterapkan otomatis). Tidak ada sidik suara.
"""

from __future__ import annotations

import re
from collections import Counter
from collections.abc import Sequence
from dataclasses import dataclass
from typing import Literal, Protocol

from sinora_ai.textproc.fuzzy import Scorer, resolve_scorer
from sinora_ai.textproc.text import normalize

TITLES = (
    "kepala", "kabid", "kasubag", "kasubbag", "kasi", "sekretaris", "sekban", "ketua",
    "koordinator", "staf", "staff", "kepala bidang", "kepala badan", "camat", "lurah",
)  # fmt: skip
HONORIFICS = ("pak", "bu", "ibu", "bapak", "daeng", "puang")
_STOP = (
    r"(?:dari|selaku|sebagai|yang|mau|ingin|akan|di|untuk|dan|jadi|silakan|silahkan|"
    r"ji|mi|pi|ki|toh|pale|mo|ta)\b"
)
_NAME = r"([a-z][a-z'\-]*(?:\s+(?!" + _STOP + r")[a-z][a-z'\-]*){0,2})"

_INTRO_NAME = re.compile(r"\bnama saya\s+" + _NAME)
_INTRO_TITLE = re.compile(
    r"\bsaya\s+(?:selaku\s+|sebagai\s+)?("
    + "|".join(sorted(TITLES, key=len, reverse=True))
    + r")(\s+[a-z]+(?:\s+(?!"
    + _STOP
    + r")[a-z]+){0,2})?"
)
_INTRO_UNIT = re.compile(
    r"\bsaya\s+dari\s+((?:bidang|bagian|dinas|sekretariat)\s+(?!" + _STOP + r")[a-z]+"
    r"(?:\s+(?!" + _STOP + r")[a-z]+)?)"
)
_ADDRESS = re.compile(
    r"\b(?:silakan|silahkan|baik|mari|kita dengar)\s+(" + "|".join(HONORIFICS) + r")\s+" + _NAME
    + r"(?:\s+silakan|\s+silahkan)?\s*$"
)  # fmt: skip

Source = Literal["perkenalan", "sapaan"]


class NamedSegment(Protocol):
    @property
    def id(self) -> int: ...
    @property
    def speaker(self) -> str | None: ...
    @property
    def text_raw(self) -> str: ...
    @property
    def text_clean(self) -> str: ...


@dataclass(frozen=True)
class NameSuggestion:
    label: str
    name: str
    segment_id: int
    source: Source


def _title_case(text: str) -> str:
    return " ".join(w.capitalize() for w in text.split())


def _candidates(text: str) -> list[tuple[str, Source]]:
    norm = normalize(text)
    out: list[tuple[str, Source]] = []
    if m := _INTRO_NAME.search(norm):
        out.append((_title_case(m.group(1)), "perkenalan"))
    if m := _INTRO_TITLE.search(norm):
        out.append((_title_case(m.group(1) + (m.group(2) or "")), "perkenalan"))
    if m := _INTRO_UNIT.search(norm):
        out.append((_title_case(m.group(1)), "perkenalan"))
    return out


def _address(text: str) -> str | None:
    m = _ADDRESS.search(normalize(text))
    return f"{m.group(1).capitalize()} {_title_case(m.group(2))}" if m else None


def _match(name: str, participants: Sequence[str], sc: Scorer, threshold: float) -> str | None:
    target = normalize(re.sub(r"^(?:pak|bu|ibu|bapak)\s+", "", name, flags=re.IGNORECASE))
    best: tuple[float, str] | None = None
    for p in participants:
        score = max(sc.ratio(target, normalize(p)), sc.partial_ratio(target, normalize(p)))
        if best is None or score > best[0]:
            best = (score, p)
    return best[1] if best is not None and best[0] >= threshold else None


def suggest_names(
    segments: Sequence[NamedSegment],
    participants: Sequence[str] | None = None,
    threshold: float = 85.0,
    scorer: Scorer | None = None,
) -> dict[str, NameSuggestion]:
    sc = resolve_scorer(scorer)
    found: list[NameSuggestion] = []
    for i, seg in enumerate(segments):
        text = seg.text_clean or seg.text_raw
        if seg.speaker:
            found += [
                NameSuggestion(seg.speaker, name, seg.id, src) for name, src in _candidates(text)
            ]
        addressed = _address(text)
        nxt = next((s for s in segments[i + 1 :] if s.speaker), None)
        if addressed and nxt is not None and nxt.speaker != seg.speaker and nxt.speaker:
            found.append(NameSuggestion(nxt.speaker, addressed, seg.id, "sapaan"))

    if participants:
        matched = []
        for s in found:
            name = _match(s.name, participants, sc, threshold)
            if name is not None:
                matched.append(NameSuggestion(s.label, name, s.segment_id, s.source))
        found = matched

    out: dict[str, NameSuggestion] = {}
    for label in dict.fromkeys(s.label for s in found):
        mine = [s for s in found if s.label == label]
        intro = [s for s in mine if s.source == "perkenalan"]
        pool = intro or mine
        top, _ = Counter(s.name for s in pool).most_common(1)[0]
        out[label] = next(s for s in pool if s.name == top)
    return out
