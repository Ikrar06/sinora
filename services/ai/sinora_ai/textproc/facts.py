"""Cek fakta baru (R5.7): angka, tanggal, jam, dan nama diri di teks hasil LLM harus ada di bukti.

`extract_facts` mengenali:

- **angka**: digit ("174", "1.500.000", "2,5") dan angka dalam kata ("seratus tujuh puluh empat",
  "dua ribu dua puluh enam", "satu setengah juta", "dua koma lima"), termasuk digit dengan skala
  ("1,5 miliar"). Konvensi Indonesia: titik pemisah ribuan, koma desimal.
- **tanggal**: "26 September 2026", "dua puluh enam september", "26/09/2026", "2026-09-26", dan
  nama bulan lengkap tanpa tanggal ("bulan September").
- **jam**: "pukul 09.30", "jam 9", "jam setengah sepuluh" (09:30), "14:00", "10.00 WITA".
- **nama**: kata berhuruf kapital (digabung bila berurutan, misalnya "Kota Makassar"), kecuali
  kata pertama kalimat, label pembicara `SPK_n`, nama hari/bulan, dan sapaan di `ignore_names`.

Nama yang seluruh katanya ada di `FactConfig.known_terms` (istilah glosarium rapat dan glosarium
dasar) atau `FactConfig.acronyms` (akronim umum: AI, PDF, API, OPD, ...) tidak dianggap fakta:
istilah itu dikenal dari konteks rapat, bukan dikarang. Kata "satu" yang dipakai sebagai kata
sandang ("jadi satu PDF", "satu laporan utuh") tidak dihitung sebagai angka
bila `article_satu` aktif:
tidak didahului penanda urutan ("nomor", "poin", "ayat", ...) dan tidak diikuti satuan ("hari",
"orang", "persen", "juta", ...). Angka digit, bilangan lain, dan "satu" bersatuan tetap diperiksa.
`find_new_facts` memakai aturan ini hanya untuk teks yang diperiksa, tidak untuk bukti.

`find_new_facts` membandingkan nilai, bukan bentuk tulisan: "174" didukung oleh bukti "seratus
tujuh puluh empat", dan jam dibandingkan modulo 12 ("pukul 21.00" didukung "jam sembilan").
"""

from __future__ import annotations

import re
from collections.abc import Iterable
from dataclasses import dataclass, field
from decimal import Decimal, InvalidOperation
from typing import Literal

from sinora_ai.textproc.makassar import CLITICS
from sinora_ai.textproc.text import normalize

FactKind = Literal["number", "date", "time", "name"]
ALL_KINDS: frozenset[FactKind] = frozenset({"number", "date", "time", "name"})

UNITS: dict[str, int] = {
    "nol": 0, "satu": 1, "dua": 2, "tiga": 3, "empat": 4,
    "lima": 5, "enam": 6, "tujuh": 7, "delapan": 8, "sembilan": 9,
}  # fmt: skip
SCALES: dict[str, int] = {
    "ribu": 10**3, "juta": 10**6, "miliar": 10**9, "milyar": 10**9, "triliun": 10**12,
}  # fmt: skip
SE_SCALES: dict[str, int] = {
    "seribu": 10**3, "sejuta": 10**6, "semiliar": 10**9, "semilyar": 10**9, "setriliun": 10**12,
}  # fmt: skip
# Semua kata bilangan yang dikenali `extract_facts`; dipakai `clean` agar angka yang diucapkan
# berulang ("nol nol nol satu") tidak dianggap gagap.
NUMBER_WORDS: frozenset[str] = (
    frozenset(UNITS)
    | frozenset(SCALES)
    | frozenset(SE_SCALES)
    | frozenset({"sepuluh", "sebelas", "seratus", "setengah", "belas", "puluh", "ratus", "koma"})
)
MONTHS: dict[str, int] = {
    "januari": 1, "februari": 2, "pebruari": 2, "maret": 3, "april": 4, "mei": 5, "juni": 6,
    "juli": 7, "agustus": 8, "september": 9, "oktober": 10, "november": 11, "nopember": 11,
    "desember": 12,
}  # fmt: skip
# Singkatan hanya diakui setelah angka tanggal ("26 Sept"), tidak berdiri sendiri.
MONTH_ABBR: dict[str, int] = {
    "jan": 1, "feb": 2, "peb": 2, "mar": 3, "apr": 4, "jun": 6, "jul": 7, "agu": 8, "agt": 8,
    "ags": 8, "sep": 9, "sept": 9, "okt": 10, "nov": 11, "nop": 11, "des": 12,
}  # fmt: skip
DAYS = frozenset({"senin", "selasa", "rabu", "kamis", "jumat", "jum'at", "sabtu", "minggu", "ahad"})
TIME_TRIGGERS = frozenset({"pukul", "jam"})
TIME_ZONES = frozenset({"wita", "wib", "wit"})
DAY_PARTS = frozenset({"pagi", "siang", "sore", "petang", "malam"})
DEFAULT_NAME_IGNORE: frozenset[str] = frozenset(
    {"bapak", "ibu", "pak", "bu", "bpk", "saudara", "saudari", "sdr", "sdri", "rp"}
)
# Akronim umum di rapat dinas yang bukan fakta baru (dapat diatur lewat FactConfig).
DEFAULT_ACRONYMS: frozenset[str] = frozenset(
    {
        "ai", "pdf", "api", "opd", "ui", "ux", "it", "ti", "url", "qr", "wa", "hp", "asn", "pns",
        "sop", "csv", "html", "json", "sms", "usb", "pc", "tv", "ok", "oke", "id", "nip", "atk",
    }
)  # fmt: skip
# "satu" setelah penanda ini adalah nomor urut, bukan kata sandang.
ORDINAL_MARKERS: frozenset[str] = frozenset(
    {
        "nomor", "no", "poin", "ayat", "pasal", "butir", "ke", "tahap", "halaman", "bab",
        "lampiran", "opsi", "angka", "nilai", "skor", "sesi", "kelas", "lantai", "ruang", "tingkat",
    }
)  # fmt: skip
# "satu" sebelum satuan ini adalah jumlah sungguhan ("satu minggu", "satu orang").
UNIT_WORDS: frozenset[str] = frozenset(
    {
        "hari", "minggu", "pekan", "bulan", "tahun", "jam", "menit", "detik", "triwulan",
        "semester", "periode", "orang", "persen", "kali", "rupiah", "lembar", "kilometer", "meter",
        "kilogram", "kilo", "liter", "unit", "setengah", "koma", *SCALES,
    }
)  # fmt: skip
# Akhiran yang boleh menempel pada nama di bukti ("Makassarji", "Bridanya", "Gowapi").
NAME_SUFFIXES: tuple[str, ...] = ("nya", "lah", "kah", "pun", *sorted(CLITICS))

_TOKEN_RE = re.compile(r"SPK_\d+|\d+(?:[.,:/-]\d+)*|[^\W\d_]+(?:[-'\u2019][^\W\d_]+)*")
_SPEAKER_RE = re.compile(r"SPK_\d+")
_OPENERS = "\"'\u201c\u2018([{"


@dataclass(frozen=True)
class Fact:
    kind: FactKind
    text: str
    """Potongan teks asli."""
    value: str
    """Nilai kanonik: angka "174", tanggal "2026-09-26" (bagian yang tidak diketahui berisi "?",
    misalnya "????-09-26" atau "????-09-??"), jam "09:30", nama "kota makassar"."""
    start: int
    end: int


@dataclass(frozen=True)
class FactConfig:
    kinds: frozenset[FactKind] = ALL_KINDS
    ignore_names: frozenset[str] = field(default=DEFAULT_NAME_IGNORE)
    known_terms: frozenset[str] = frozenset()
    """Istilah yang dikenal (glosarium rapat dan dasar); dibandingkan setelah `normalize`."""
    acronyms: frozenset[str] = field(default=DEFAULT_ACRONYMS)
    article_satu: bool = True
    """Abaikan "satu" sebagai kata sandang (lihat docstring modul)."""


@dataclass(frozen=True)
class _Tok:
    text: str
    low: str
    start: int
    end: int
    joined: bool
    """True bila hanya spasi yang memisahkan token ini dari token sebelumnya."""


# ---------- ekstraksi ----------


def is_number_token(word: str) -> bool:
    """Token angka: mengandung digit, atau kata bilangan ("dua", "puluh", "seribu")."""
    return any(ch.isdigit() for ch in word) or word.casefold() in NUMBER_WORDS


def extract_facts(text: str, config: FactConfig | None = None) -> list[Fact]:
    cfg = config or FactConfig()
    toks = _tokens(text)
    ignore = {w.casefold() for w in cfg.ignore_names}
    known = _known_words(cfg)
    facts: list[Fact] = []
    i = 0
    while i < len(toks):
        found = (
            _time_at(toks, i)
            or _numeric_token_at(toks, i)
            or _word_number_at(toks, i, cfg.article_satu)
            or _lone_month_at(toks, i)
            or _name_at(text, toks, i, ignore)
        )
        if found is None:
            i += 1
            continue
        new, j = found
        facts.extend(_fact(text, toks, kind, value, a, b) for kind, value, a, b in new)
        i = j
    return [
        f
        for f in facts
        if f.kind in cfg.kinds and not (f.kind == "name" and _is_known_name(f.value, known))
    ]


def _known_words(cfg: FactConfig) -> tuple[frozenset[str], frozenset[str]]:
    """(frasa dikenal utuh, kata dikenal) setelah normalize."""
    phrases = frozenset(normalize(t) for t in cfg.known_terms if normalize(t))
    words = frozenset(w for p in phrases for w in p.split()) | frozenset(
        normalize(a) for a in cfg.acronyms
    )
    return phrases, words


def _is_known_name(value: str, known: tuple[frozenset[str], frozenset[str]]) -> bool:
    phrases, words = known
    return value in phrases or all(w in words for w in value.split())


def _tokens(text: str) -> list[_Tok]:
    toks: list[_Tok] = []
    prev_end = 0
    for m in _TOKEN_RE.finditer(text):
        joined = bool(toks) and not text[prev_end : m.start()].strip()
        toks.append(_Tok(m.group(), m.group().casefold(), m.start(), m.end(), joined))
        prev_end = m.end()
    return toks


_Found = tuple[list[tuple[FactKind, str, int, int]], int]
"""(daftar (jenis, nilai, indeks token awal, indeks token akhir eksklusif), indeks lanjut)."""


def _fact(text: str, toks: list[_Tok], kind: FactKind, value: str, a: int, b: int) -> Fact:
    start, end = toks[a].start, toks[b - 1].end
    return Fact(kind, text[start:end], value, start, end)


def _time_at(toks: list[_Tok], i: int) -> _Found | None:
    tok = toks[i]
    if tok.low in TIME_TRIGGERS:
        parsed = _parse_clock(toks, i + 1)
        if parsed is not None:
            (h, m), j = parsed
            return [("time", _fmt_time(h, m), i, j)], j
        return None
    # Tanpa pemicu: "14:00", atau "10.00" yang diikuti zona waktu.
    if tok.text[0].isdigit() and (":" in tok.text or _next_low(toks, i) in TIME_ZONES):
        hm = _split_clock(tok.text)
        if hm is not None:
            h, m = hm
            j = _skip_time_suffix(toks, i + 1)
            h = _apply_day_part(h, toks, i + 1, j)
            return [("time", _fmt_time(h, m), i, j)], j
    return None


def _parse_clock(toks: list[_Tok], j: int) -> tuple[tuple[int, int], int] | None:
    tok = _at(toks, j)
    if tok is None:
        return None
    h: int | None = None
    m = 0
    if tok.text[0].isdigit():
        hm = _split_clock(tok.text)
        if hm is None:
            return None
        (h, m), j = hm, j + 1
    elif tok.low == "setengah":
        # "jam setengah sepuluh" = 09:30.
        num = _parse_number_words(toks, j + 1)
        if num is None or num[0] != int(num[0]) or not 1 <= num[0] <= 24:
            return None
        h, m, j = int(num[0]) - 1, 30, num[1]
    else:
        num = _parse_number_words(toks, j)
        if num is None or num[0] != int(num[0]) or not 0 <= num[0] <= 24:
            return None
        h, j = int(num[0]), num[1]
        minutes = _clock_minutes(toks, j)
        if minutes is not None:
            m, j = minutes
    end = _skip_time_suffix(toks, j)
    return (_apply_day_part(h, toks, j, end), m), end


def _clock_minutes(toks: list[_Tok], j: int) -> tuple[int, int] | None:
    """Menit setelah jam dalam kata: "sembilan tiga puluh", "sembilan lewat lima belas menit"."""
    k = j + 1 if _low(toks, j) == "lewat" else j
    tok = _at(toks, k)
    if tok is not None and tok.text[0].isdigit():
        if not tok.text.isdigit():
            return None
        val, nxt = Decimal(tok.text), k + 1
    else:
        num = _parse_number_words(toks, k)
        if num is None:
            return None
        val, nxt = num
    if val != int(val) or not 0 <= val <= 59:
        return None
    if _low(toks, nxt) == "menit":
        nxt += 1
    return int(val), nxt


def _split_clock(raw: str) -> tuple[int, int] | None:
    parts = re.split(r"[.:]", raw)
    if len(parts) == 1 and parts[0].isdigit():
        parts.append("0")
    if len(parts) != 2 or not all(p.isdigit() for p in parts) or len(parts[1]) not in (1, 2):
        return None
    h, m = int(parts[0]), int(parts[1])
    if (len(parts[1]) == 1 and raw != parts[0]) or not (0 <= h <= 24 and 0 <= m <= 59):
        return None
    return h, m


def _skip_time_suffix(toks: list[_Tok], j: int) -> int:
    while _low(toks, j) in DAY_PARTS | TIME_ZONES:
        j += 1
    return j


def _apply_day_part(h: int, toks: list[_Tok], a: int, b: int) -> int:
    parts = {toks[k].low for k in range(a, b)}
    if h < 12 and (parts & {"sore", "petang"} or ("malam" in parts and h >= 6)):
        return h + 12
    if "siang" in parts and h < 6:
        return h + 12
    return h


def _numeric_token_at(toks: list[_Tok], i: int) -> _Found | None:
    tok = toks[i]
    if not tok.text[0].isdigit():
        return None
    if "/" in tok.text or "-" in tok.text:
        date_value = _numeric_date(tok.text)
        if date_value is not None:
            return [("date", date_value, i, i + 1)], i + 1
        nums = [_fmt_num(Decimal(p)) for p in re.split(r"[/-]", tok.text) if p.isdigit()]
        return [("number", n, i, i + 1) for n in nums], i + 1
    if ":" in tok.text:
        nums = [_fmt_num(Decimal(p)) for p in tok.text.split(":") if p.isdigit()]
        return [("number", n, i, i + 1) for n in nums], i + 1
    value = _parse_digits(tok.text)
    if value is None:
        return None
    j = i + 1
    scale = SCALES.get(_low(toks, j))
    if scale is not None:
        value, j = value * scale, j + 1
    as_date = _date_after_day(toks, value, i, j)
    if as_date is not None:
        return as_date
    return [("number", _fmt_num(value), i, j)], j


def _word_number_at(toks: list[_Tok], i: int, article_satu: bool = False) -> _Found | None:
    if toks[i].low == "satu" and i > 0 and toks[i - 1].low == "salah":
        return None  # "salah satu" bukan angka
    num = _parse_number_words(toks, i)
    if num is None:
        return None
    value, j = num
    if article_satu and _is_article_satu(toks, i, j):
        return None
    as_date = _date_after_day(toks, value, i, j)
    if as_date is not None:
        return as_date
    return [("number", _fmt_num(value), i, j)], j


def _is_article_satu(toks: list[_Tok], i: int, j: int) -> bool:
    """ "satu" tunggal sebagai kata sandang: bukan nomor urut, tidak bersatuan, diikuti kata."""
    if toks[i].low != "satu" or j != i + 1:
        return False
    prev = toks[i - 1].low if i > 0 else ""
    nxt = _at(toks, j)
    if prev in ORDINAL_MARKERS or nxt is None:
        return False
    return nxt.low not in UNIT_WORDS and not is_number_token(nxt.low) and nxt.low != "per"


def _date_after_day(toks: list[_Tok], day: Decimal, i: int, j: int) -> _Found | None:
    month = MONTHS.get(_low(toks, j)) or MONTH_ABBR.get(_low(toks, j))
    if month is None or day != int(day) or not 1 <= day <= 31:
        return None
    j += 1
    year: int | None = None
    k = j + 1 if _low(toks, j) == "tahun" else j
    tok = _at(toks, k)
    if tok is not None:
        y = _parse_digits(tok.text) if tok.text[0].isdigit() else None
        end = k + 1
        if y is None:
            num = _parse_number_words(toks, k)
            if num is not None:
                y, end = num
        if y is not None and y == int(y) and 1900 <= y <= 2100:
            year, j = int(y), end
    return [("date", _fmt_date(year, month, int(day)), i, j)], j


def _lone_month_at(toks: list[_Tok], i: int) -> _Found | None:
    month = MONTHS.get(toks[i].low)
    if month is None:
        return None
    return [("date", _fmt_date(None, month, None), i, i + 1)], i + 1


def _name_at(text: str, toks: list[_Tok], i: int, ignore: set[str]) -> _Found | None:
    if not _is_name_word(toks[i], ignore) or _sentence_initial(text, toks[i].start):
        return None
    j = i + 1
    while (
        j < len(toks)
        and _is_name_word(toks[j], ignore)
        and not text[toks[j - 1].end : toks[j].start].strip()
    ):
        j += 1
    value = " ".join(normalize(t.text) for t in toks[i:j])
    return [("name", value, i, j)], j


def _is_name_word(tok: _Tok, ignore: set[str]) -> bool:
    return (
        tok.text[0].isupper()
        and not _SPEAKER_RE.fullmatch(tok.text)
        and tok.low not in ignore
        and tok.low not in DAYS
        and tok.low not in MONTHS
        and tok.low not in TIME_ZONES
    )


def _sentence_initial(text: str, start: int) -> bool:
    prefix = text[:start]
    stripped = prefix.rstrip().rstrip(_OPENERS).rstrip()
    gap = prefix[len(stripped) :]
    return not stripped or stripped[-1] in ".!?" or "\n" in gap


# ---------- angka ----------


def _parse_digits(raw: str) -> Decimal | None:
    """Digit dengan konvensi Indonesia: titik ribuan, koma desimal."""
    if not re.fullmatch(r"\d+(?:[.,]\d+)*", raw):
        return None
    if "," in raw and "." in raw:
        if raw.rfind(",") > raw.rfind("."):
            cleaned = raw.replace(".", "").replace(",", ".")  # 1.500.000,50
        else:
            cleaned = raw.replace(",", "")  # 1,500,000.50
    elif "." in raw:
        groups = raw.split(".")
        thousands = all(len(g) == 3 for g in groups[1:])
        cleaned = raw.replace(".", "") if thousands else raw if len(groups) == 2 else ""
    elif "," in raw:
        cleaned = raw.replace(",", ".") if raw.count(",") == 1 else raw.replace(",", "")
    else:
        cleaned = raw
    try:
        return Decimal(cleaned)
    except InvalidOperation:
        return None


def _parse_number_words(toks: list[_Tok], i: int) -> tuple[Decimal, int] | None:
    """Angka dalam kata mulai token i. Kembalikan (nilai, indeks token setelahnya) atau None."""
    total = Decimal(0)
    section = Decimal(0)
    last_order = 3  # urutan terakhir di seksi ini: 2 ratusan, 1 puluhan, 0 satuan
    last_scale = 10**15
    seen = False
    section_seen = False
    j = i
    n = len(toks)
    while j < n and (j == i or toks[j].joined):
        w = toks[j].low
        scale = SCALES.get(w) or SE_SCALES.get(w)
        if scale is not None:
            if w in SCALES and not section_seen:
                break
            if w in SE_SCALES and section_seen:
                break
            if scale >= last_scale:
                break
            mult = section if w in SCALES else Decimal(1)
            total += mult * scale
            section, section_seen, last_order, last_scale = Decimal(0), False, 3, scale
            seen = True
            j += 1
            continue

        val: Decimal
        order: int
        next_order: int
        used = 1
        nxt = _low(toks, j + 1)
        if w in UNITS:
            u = UNITS[w]
            if u == 0:
                if seen:
                    break
                return _decimal_tail(toks, Decimal(0), j + 1)
            if nxt == "belas":
                val, order, next_order, used = Decimal(10 + u), 1, 0, 2
            elif nxt == "puluh" and u >= 2:
                val, order, next_order, used = Decimal(10 * u), 1, 1, 2
            elif nxt == "ratus" and u >= 2:
                val, order, next_order, used = Decimal(100 * u), 2, 2, 2
            else:
                val, order, next_order = Decimal(u), 0, 0
        elif w == "sepuluh":
            val, order, next_order = Decimal(10), 1, 0
        elif w == "sebelas":
            val, order, next_order = Decimal(11), 1, 0
        elif w == "seratus":
            val, order, next_order = Decimal(100), 2, 2
        elif w == "setengah":
            # "setengah juta" = 500 ribu, "satu setengah juta" = 1,5 juta; hanya diikuti skala.
            if not (section_seen or SCALES.get(nxt)):
                break
            val, order, next_order = Decimal("0.5"), -1, -1
        else:
            break
        if order >= last_order and order != -1:
            break
        section += val
        last_order = next_order if order != -1 else -1
        seen = section_seen = True
        j += used
    if not seen:
        return None
    return _decimal_tail(toks, total + section, j)


def _decimal_tail(toks: list[_Tok], value: Decimal, j: int) -> tuple[Decimal, int]:
    """Desimal lewat kata "koma": "dua koma lima" = 2.5."""
    if _low(toks, j) != "koma" or _low(toks, j + 1) not in UNITS:
        return value, j
    digits = ""
    k = j + 1
    while _low(toks, k) in UNITS:
        digits += str(UNITS[toks[k].low])
        k += 1
    return value + Decimal("0." + digits), k


def _low(toks: list[_Tok], j: int) -> str:
    """Token j (huruf kecil) sebagai lanjutan frasa; kosong bila tidak ada atau terpisah."""
    return toks[j].low if 0 < j < len(toks) and toks[j].joined else ""


def _at(toks: list[_Tok], j: int) -> _Tok | None:
    """Token j sebagai lanjutan frasa, atau None bila tidak ada atau terpisah tanda baca."""
    return toks[j] if 0 < j < len(toks) and toks[j].joined else None


def _next_low(toks: list[_Tok], i: int) -> str:
    return _low(toks, i + 1)


def _numeric_date(raw: str) -> str | None:
    parts = re.split(r"[/-]", raw)
    if not all(p.isdigit() for p in parts) or len(parts) not in (2, 3):
        return None
    nums = [int(p) for p in parts]
    year: int | None = None
    if len(parts) == 3 and len(parts[0]) == 4:
        year, month, day = nums
    elif len(parts) == 3:
        day, month, year = nums
        if len(parts[2]) == 2:
            year += 2000
        elif len(parts[2]) != 4:
            return None
    else:
        day, month = nums
    if not (1 <= day <= 31 and 1 <= month <= 12):
        return None
    return _fmt_date(year, month, day)


def _fmt_num(value: Decimal) -> str:
    return format(value.normalize(), "f")


def _fmt_date(year: int | None, month: int, day: int | None) -> str:
    y = f"{year:04d}" if year is not None else "????"
    d = f"{day:02d}" if day is not None else "??"
    return f"{y}-{month:02d}-{d}"


def _fmt_time(h: int, m: int) -> str:
    return f"{h:02d}:{m:02d}"


# ---------- perbandingan dengan bukti ----------


@dataclass
class _Pool:
    numbers: set[Decimal] = field(default_factory=set)
    dates: list[tuple[int | None, int, int | None]] = field(default_factory=list)
    times: set[tuple[int, int]] = field(default_factory=set)
    words: set[str] = field(default_factory=set)


def find_new_facts(
    text: str, evidence_texts: Iterable[str], config: FactConfig | None = None
) -> list[Fact]:
    """Fakta di `text` yang tidak didukung oleh gabungan `evidence_texts`."""
    cfg = config or FactConfig()
    pool = _Pool()
    for ev in evidence_texts:
        pool.words.update(normalize(ev).split())
        pool_cfg = FactConfig(kinds=ALL_KINDS, ignore_names=frozenset(), article_satu=False)
        for f in extract_facts(ev, pool_cfg):
            _add_to_pool(pool, f)
    return [f for f in extract_facts(text, cfg) if not _supported(f, pool)]


def _add_to_pool(pool: _Pool, f: Fact) -> None:
    if f.kind == "number":
        pool.numbers.add(Decimal(f.value))
    elif f.kind == "date":
        y, m, d = _unfmt_date(f.value)
        pool.dates.append((y, m, d))
        pool.numbers.update(Decimal(v) for v in (y, d) if v is not None)
    elif f.kind == "time":
        h, mi = _unfmt_time(f.value)
        pool.times.add((h % 12, mi))
        pool.numbers.update({Decimal(h), Decimal(h % 12 or 12), Decimal(mi)})


def _supported(f: Fact, pool: _Pool) -> bool:
    if f.kind == "number":
        return Decimal(f.value) in pool.numbers
    if f.kind == "date":
        y, m, d = _unfmt_date(f.value)
        if d is None:
            return any(pm == m for _, pm, _ in pool.dates)
        year_ok = y is None or Decimal(y) in pool.numbers
        if any(pm == m and pd == d and year_ok for _, pm, pd in pool.dates):
            return True
        # Bukti bisa menyebut tanggal terpisah: "tanggal dua puluh enam bulan sembilan".
        month_ok = Decimal(m) in pool.numbers or any(pm == m for _, pm, _ in pool.dates)
        return Decimal(d) in pool.numbers and month_ok and year_ok
    if f.kind == "time":
        h, mi = _unfmt_time(f.value)
        if (h % 12, mi) in pool.times:
            return True
        return Decimal(h % 12 or 12) in pool.numbers and (mi == 0 or Decimal(mi) in pool.numbers)
    return all(_word_in(w, pool.words) for w in f.value.split())


def _word_in(word: str, words: set[str]) -> bool:
    if word in words:
        return True
    return any(word + s in words for s in NAME_SUFFIXES)


def _unfmt_date(value: str) -> tuple[int | None, int, int | None]:
    y, m, d = value.split("-")
    return (None if "?" in y else int(y), int(m), None if "?" in d else int(d))


def _unfmt_time(value: str) -> tuple[int, int]:
    h, m = value.split(":")
    return int(h), int(m)
