"""Tanggal yang diucapkan dan penjaga `assignee`/`due_date` (R5.6, B6.4).

`find_spoken_dates(text, meeting_date)` mengubah ungkapan tanggal di transkrip menjadi tanggal
kalender, dihitung dari `meeting.date`:

| Ungkapan | Hasil |
|---|---|
| "hari ini", "besok", "lusa", "kemarin" | 0, +1, +2, -1 hari |
| "Jumat", "hari Jumat", "Jumat ini" | Jumat terdekat mulai hari rapat (hari yang sama: hari itu) |
| "Jumat depan" | Jumat terdekat setelah hari rapat (hari yang sama: +7) |
| "Jumat minggu depan" | Jumat pada pekan berikutnya (Senin sebagai awal pekan) |
| "minggu depan", "pekan depan" | +7 hari |
| "dua hari lagi", "3 minggu lagi", "sebulan lagi", "seminggu ke depan" | +n hari/minggu/bulan |
| "akhir bulan", "akhir bulan depan", "awal bulan depan" | hari terakhir / pertama bulan itu |
| "2 Oktober", "tanggal dua Oktober", "02/10/2026" | tanggal itu (lihat catatan tahun) |
| "tanggal lima" (tanpa bulan) | di bulan rapat, atau bulan berikutnya bila sudah lewat |

Tanggal tanpa tahun memakai tahun rapat, atau tahun berikutnya bila jatuh lebih dari 31 hari
sebelum rapat.

"Minggu" hanya dibaca sebagai hari bila didahului "hari" ("hari Minggu"); selain itu berarti pekan.
Ungkapan kabur ("secepatnya", "bulan depan" tanpa tanggal) tidak menghasilkan tanggal.

`guard_item_fields` mengosongkan `assignee` dan `due_date` yang tidak didukung teks bukti: aturan
B6.4 "diisi hanya jika diucapkan".
"""

from __future__ import annotations

import calendar
import re
from collections.abc import Iterable, Sequence
from dataclasses import dataclass
from datetime import date, timedelta

from sinora_ai.textproc.facts import extract_facts
from sinora_ai.textproc.makassar import PARTICLES
from sinora_ai.textproc.text import normalize

WEEKDAYS: dict[str, int] = {
    "senin": 0, "selasa": 1, "rabu": 2, "kamis": 3, "jumat": 4, "sabtu": 5, "ahad": 6,
}  # fmt: skip
_SIMPLE = {"hari ini": 0, "besok": 1, "besoknya": 1, "lusa": 2, "kemarin": -1}
_UNITS = {"hari": "d", "minggu": "w", "pekan": "w", "bulan": "m"}
_SE_UNITS = {"sehari": ("d", 1), "seminggu": ("w", 1), "sepekan": ("w", 1), "sebulan": ("m", 1)}

_SIMPLE_RE = re.compile(r"\b(hari ini|besoknya|besok|lusa|kemarin)\b")
_WEEKDAY_RE = re.compile(
    r"\b(?:(hari) )?(senin|selasa|rabu|kamis|jumat|jum at|sabtu|minggu|ahad)"
    r"(?: (minggu depan|pekan depan|depan|ini))?\b"
)
_NEXT_WEEK_RE = re.compile(r"\b(minggu|pekan) depan\b")
_SE_RE = re.compile(r"\b(sehari|seminggu|sepekan|sebulan) (?:lagi|ke ?depan)\b")
_AFTER_NUMBER_RE = re.compile(r"^\s+(hari|minggu|pekan|bulan)\s+(?:lagi|ke ?depan)\b")
_MONTH_EDGE_RE = re.compile(r"\b(akhir|awal) bulan( depan)?\b")


@dataclass(frozen=True)
class SpokenDate:
    value: date
    text: str
    """Potongan teks (ternormalisasi untuk ungkapan relatif, asli untuk tanggal absolut)."""


def find_spoken_dates(text: str, meeting_date: date) -> list[SpokenDate]:
    norm = normalize(text)
    found: list[SpokenDate] = []
    found += _absolute_dates(text, meeting_date)
    for m in _SIMPLE_RE.finditer(norm):
        found.append(SpokenDate(meeting_date + timedelta(days=_SIMPLE[m.group(1)]), m.group()))
    for m in _WEEKDAY_RE.finditer(norm):
        hari, name, mod = m.group(1), m.group(2).replace(" ", ""), m.group(3)
        if mod is None and _EXPLICIT_AFTER.match(norm[m.end() :]):
            continue  # "Jumat tanggal dua Oktober": tanggal eksplisit yang dipakai
        if name == "minggu":
            if hari is None:
                continue  # "minggu" tanpa "hari" berarti pekan
            weekday = 6
        else:
            weekday = WEEKDAYS[name]
        delta = (weekday - meeting_date.weekday()) % 7
        if mod in ("minggu depan", "pekan depan"):
            delta = weekday - meeting_date.weekday() + 7
        elif mod == "depan" and delta == 0:
            delta = 7
        found.append(SpokenDate(meeting_date + timedelta(days=delta), m.group()))
    for m in _NEXT_WEEK_RE.finditer(norm):
        if not _WEEKDAY_BEFORE.search(norm[: m.start()]):
            found.append(SpokenDate(meeting_date + timedelta(days=7), m.group()))
    for m in _SE_RE.finditer(norm):
        unit, n = _SE_UNITS[m.group(1)]
        found.append(SpokenDate(_shift(meeting_date, unit, n), m.group()))
    for f in extract_facts(norm):
        if f.kind != "number":
            continue
        after = _AFTER_NUMBER_RE.match(norm[f.end :])
        value = float(f.value)
        if after and value == int(value) and 0 < value <= 366:
            unit = _UNITS[after.group(1)]
            found.append(
                SpokenDate(
                    _shift(meeting_date, unit, int(value)), norm[f.start : f.end + after.end()]
                )
            )
    for m in _MONTH_EDGE_RE.finditer(norm):
        base = _add_months(meeting_date.replace(day=1), 1 if m.group(2) else 0)
        day = calendar.monthrange(base.year, base.month)[1] if m.group(1) == "akhir" else 1
        found.append(SpokenDate(base.replace(day=day), m.group()))
    return sorted(found, key=lambda d: (d.value, d.text))


_EXPLICIT_AFTER = re.compile(r" (?:tanggal\b|\d)")
_WEEKDAY_BEFORE = re.compile(r"(hari|senin|selasa|rabu|kamis|jumat|jum at|sabtu|ahad) $")


def _absolute_dates(text: str, meeting_date: date) -> list[SpokenDate]:
    out: list[SpokenDate] = []
    facts = extract_facts(text)
    for f in facts:
        if f.kind == "date":
            y, m, d = f.value.split("-")
            if "?" in d:
                continue
            resolved = _resolve(meeting_date, None if "?" in y else int(y), int(m), int(d))
            if resolved is not None:
                out.append(SpokenDate(resolved, f.text))
        elif f.kind == "number":
            # "tanggal lima" tanpa bulan
            before = normalize(text[: f.start]).split()
            value = float(f.value)
            if before[-1:] == ["tanggal"] and value == int(value) and 1 <= value <= 31:
                resolved = _day_in_month(meeting_date, int(value))
                if resolved is not None:
                    out.append(SpokenDate(resolved, text[f.start : f.end]))
    return out


def _resolve(meeting: date, year: int | None, month: int, day: int) -> date | None:
    if year is not None:
        return _safe_date(year, month, day)
    candidate = _safe_date(meeting.year, month, day)
    if candidate is not None and candidate < meeting - timedelta(days=31):
        return _safe_date(meeting.year + 1, month, day)
    return candidate


def _day_in_month(meeting: date, day: int) -> date | None:
    candidate = _safe_date(meeting.year, meeting.month, day)
    if candidate is not None and candidate >= meeting:
        return candidate
    nxt = _add_months(meeting.replace(day=1), 1)
    return _safe_date(nxt.year, nxt.month, day)


def _safe_date(year: int, month: int, day: int) -> date | None:
    try:
        return date(year, month, day)
    except ValueError:
        return None


def _add_months(d: date, n: int) -> date:
    month_index = d.month - 1 + n
    year, month = d.year + month_index // 12, month_index % 12 + 1
    return d.replace(year=year, month=month, day=min(d.day, calendar.monthrange(year, month)[1]))


def _shift(d: date, unit: str, n: int) -> date:
    if unit == "d":
        return d + timedelta(days=n)
    if unit == "w":
        return d + timedelta(weeks=n)
    return _add_months(d, n)


# ---------- penjaga assignee / due_date ----------


@dataclass(frozen=True)
class GuardedFields:
    assignee: str | None
    due_date: str | None
    warnings: tuple[str, ...]


def guard_item_fields(
    assignee: str | None,
    due_date: str | None,
    evidence_texts: Sequence[str],
    meeting_date: date,
    evidence_speakers: Iterable[str | None] = (),
) -> GuardedFields:
    """Kosongkan `assignee`/`due_date` yang tidak diucapkan di teks bukti.

    - `assignee` label `SPK_n` diterima bila pembicara itu berbicara di salah satu segmen bukti;
      selain itu setiap kata `assignee` harus ada di teks bukti (partikel logat boleh menempel).
    - `due_date` (ISO `YYYY-MM-DD`) diterima bila sama dengan salah satu `find_spoken_dates` di
      teks bukti.
    """
    warnings: list[str] = []
    out_assignee = assignee
    if assignee is not None and not _assignee_spoken(assignee, evidence_texts, evidence_speakers):
        warnings.append(f"assignee '{assignee}' tidak diucapkan di bukti; dikosongkan")
        out_assignee = None
    out_due = due_date
    if due_date is not None:
        spoken = {
            d.value.isoformat() for t in evidence_texts for d in find_spoken_dates(t, meeting_date)
        }
        if due_date not in spoken:
            warnings.append(f"due_date '{due_date}' tidak diucapkan di bukti; dikosongkan")
            out_due = None
    return GuardedFields(out_assignee, out_due, tuple(warnings))


def _assignee_spoken(
    assignee: str, evidence_texts: Sequence[str], evidence_speakers: Iterable[str | None]
) -> bool:
    if re.fullmatch(r"SPK_\d+", assignee.strip()):
        return assignee.strip() in set(evidence_speakers)
    words = normalize(assignee).split()
    if not words:
        return False
    vocab = {w for t in evidence_texts for w in normalize(t).split()}
    return all(w in vocab or any(w + p in vocab for p in PARTICLES) for w in words)
