"""Aturan tahap `clean` (R5.4): `text_raw` → `text_clean` tanpa menambah informasi.

Urutan `clean_rules`:

1. **Pengisi** (`ee`, `eh`, `em`, `hmm`, dan bentuk panjangnya) dibuang di mana pun posisinya.
2. **Pengulangan beruntun** (dipisah spasi atau koma):
   - n-gram 2 sampai 3 kata yang diulang ("kita harus kita harus") → sekali;
   - kata yang diulang tiga kali atau lebih → sekali;
   - kata fungsi, partikel, atau seruan yang diulang dua kali ("saya saya") → sekali;
   - kata isi yang diulang dua kali **dipisah spasi** ("baik baik") → bentuk ulang bertanda hubung
     ("baik-baik"), karena bisa bermakna reduplikasi. Matikan dengan `reduplicate_pairs=False`.
     Bila dipisah koma ("sepakat, sepakat") cukup dibuang satu, tanpa tanda hubung.
   - **Angka tidak pernah digabung atau direduplikasi** (digit dan kata bilangan dari
     `facts.NUMBER_WORDS`): "nol nol nol satu" dan "nomor dua dua tiga" dibiarkan, begitu pula
     n-gram yang memuat angka.
3. **Partikel logat** (`makassar.PARTICLES`: ji, mi, pi, ki, toh, pale, mami, ..., dan `di'`)
   dibuang **hanya bila berdiri sendiri di akhir klausa** (sebelum `.,!?;:`, baris baru, atau akhir
   teks). Partikel yang menempel ("sudahmi") atau di tengah klausa tidak disentuh. `di'` hanya
   dikenali dengan apostrof, jadi kata depan "di" tidak pernah dibuang ("ada di, eh, ruang rapat").
   `ka`, `ko`, `ta`, dan `kah` tidak dibuang (`makassar.KEPT_PARTICLES`).
4. Rapikan spasi dan tanda baca yang tertinggal.

`clean_text` menjalankan aturan lalu koreksi glosarium (`glossary.correct_terms`); kata istilah
glosarium yang diulang dua kali disatukan, tidak direduplikasi (`no_reduplicate`).
Seruan bermakna (iye, iyo, tawwa, kodong, ededeh) tidak dibuang.
"""

from __future__ import annotations

import re
from collections.abc import Sequence
from dataclasses import dataclass, field, replace
from itertools import pairwise
from typing import Literal

from sinora_ai.textproc.facts import is_number_token
from sinora_ai.textproc.fuzzy import Scorer
from sinora_ai.textproc.glossary import Correction, GlossaryConfig, GlossaryEntry, correct_terms
from sinora_ai.textproc.makassar import FILLERS, INTERJECTIONS, PARTICLES
from sinora_ai.textproc.text import normalize

EditKind = Literal["filler", "repeat", "particle"]

DEFAULT_FUNCTION_WORDS: frozenset[str] = frozenset(
    {
        "saya", "aku", "kita", "kami", "kamu", "kau", "dia", "ia", "mereka", "anda", "bapak",
        "pak", "ibu", "bu", "yang", "di", "ke", "dari", "dan", "atau", "ini", "itu", "apa",
        "jadi", "ada", "untuk", "dengan", "akan", "sudah", "tidak", "bukan", "karena", "kalau",
        "tapi", "tetapi", "juga", "masih", "harus", "bisa", "mau", "sama", "pada", "oleh", "begini",
        "begitu", "terus", "nah", "ya", "baru", "memang", "mungkin",
    }
)  # fmt: skip

_TOKEN_RE = re.compile(r"[^\W_]+(?:[-'\u2019][^\W_]+)*['\u2019]?")
_FILLER_RE = re.compile(r"e+h*m*|h+m+|m{2,}")
_CLAUSE_PUNCT_RE = re.compile(r"[.,!?;:\n]")
_REPEAT_GAP_RE = re.compile(r"[\s,…]*")
_SPACE_GAP_RE = re.compile(r"\s+")


@dataclass(frozen=True)
class Edit:
    kind: EditKind
    original: str
    replacement: str
    start: int
    """Posisi karakter di teks masukan `clean_rules`."""
    end: int


@dataclass(frozen=True)
class CleanConfig:
    remove_fillers: bool = True
    collapse_repeats: bool = True
    reduplicate_pairs: bool = True
    strip_clause_particles: bool = True
    particles: frozenset[str] = field(default=PARTICLES)
    fillers: frozenset[str] = field(default=FILLERS)
    function_words: frozenset[str] = field(default=DEFAULT_FUNCTION_WORDS)
    no_reduplicate: frozenset[str] = frozenset()
    """Kata (huruf kecil) yang bila diulang dua kali disatukan, bukan direduplikasi. `clean_text`
    mengisinya dengan kata istilah glosarium ("bapeda bapeda" adalah gagap, bukan bentuk ulang)."""


@dataclass(frozen=True)
class RulesResult:
    text: str
    edits: tuple[Edit, ...]


@dataclass(frozen=True)
class CleanResult:
    text: str
    """`text_clean`."""
    rules_text: str
    """Teks setelah aturan, sebelum koreksi glosarium (acuan posisi `corrections`)."""
    edits: tuple[Edit, ...]
    """Posisi mengacu ke teks masukan (`text_raw`)."""
    corrections: tuple[Correction, ...]
    """Posisi mengacu ke `rules_text`."""


@dataclass(frozen=True)
class _Tok:
    text: str
    low: str
    start: int
    end: int


def clean_text(
    text_raw: str,
    glossary: Sequence[GlossaryEntry] = (),
    config: CleanConfig | None = None,
    glossary_config: GlossaryConfig | None = None,
    scorer: Scorer | None = None,
) -> CleanResult:
    cfg = config or CleanConfig()
    # Kata yang (mirip) istilah glosarium tidak boleh direduplikasi agar koreksi tetap bisa jalan.
    probe = correct_terms(text_raw, glossary, glossary_config, scorer)
    protected = {w for c in probe.corrections for w in normalize(c.original).split()}
    protected |= {w for g in glossary for w in normalize(g.term).split()}
    cfg = replace(cfg, no_reduplicate=cfg.no_reduplicate | protected)
    rules = clean_rules(text_raw, cfg)
    fixed = correct_terms(rules.text, glossary, glossary_config, scorer)
    return CleanResult(fixed.text, rules.text, rules.edits, fixed.corrections)


def clean_rules(text: str, config: CleanConfig | None = None) -> RulesResult:
    cfg = config or CleanConfig()
    toks = [_Tok(m.group(), _base(m.group()), m.start(), m.end()) for m in _TOKEN_RE.finditer(text)]
    removed = [False] * len(toks)
    edits: list[Edit] = []

    if cfg.remove_fillers:
        for i, t in enumerate(toks):
            if _is_filler(t.low, cfg):
                removed[i] = True
                edits.append(Edit("filler", t.text, "", t.start, t.end))
    if cfg.collapse_repeats:
        edits += _collapse_repeats(text, toks, removed, cfg)
    if cfg.strip_clause_particles:
        edits += _strip_particles(text, toks, removed, cfg)

    out = text
    for e in sorted(edits, key=lambda e: e.start, reverse=True):
        out = out[: e.start] + e.replacement + out[e.end :]
    return RulesResult(_tidy(out), tuple(sorted(edits, key=lambda e: e.start)))


def _base(word: str) -> str:
    return word.casefold().rstrip("'\u2019")


def _is_particle(tok: _Tok, particles: frozenset[str]) -> bool:
    """`di'` hanya dengan apostrof; partikel lain dengan atau tanpa apostrof."""
    raw = tok.text.casefold().replace("\u2019", "'")
    return raw in particles or (tok.low in particles and tok.low + "'" not in particles)


def _is_filler(low: str, cfg: CleanConfig) -> bool:
    return low in cfg.fillers or _FILLER_RE.fullmatch(low) is not None


def _kept(removed: list[bool]) -> list[int]:
    return [i for i, r in enumerate(removed) if not r]


def _joinable(text: str, a: _Tok, b: _Tok) -> bool:
    return _REPEAT_GAP_RE.fullmatch(text[a.end : b.start]) is not None


def _collapse_repeats(
    text: str, toks: list[_Tok], removed: list[bool], cfg: CleanConfig
) -> list[Edit]:
    edits: list[Edit] = []
    idx = _kept(removed)
    # n-gram 3 lalu 2: "kita harus kita harus" → "kita harus"
    for n in (3, 2):
        k = 0
        while k + 2 * n <= len(idx):
            first = [toks[i] for i in idx[k : k + n]]
            second = [toks[i] for i in idx[k + n : k + 2 * n]]
            chain = first + second
            if (
                [t.low for t in first] == [t.low for t in second]
                and not any(is_number_token(t.low) for t in first)
                and all(_joinable(text, x, y) for x, y in pairwise(chain))
            ):
                start, end = first[-1].end, second[-1].end
                edits.append(Edit("repeat", text[start:end], "", start, end))
                for i in idx[k + n : k + 2 * n]:
                    removed[i] = True
                idx = _kept(removed)
                continue
            k += 1

    # kata tunggal
    k = 0
    while k < len(idx):
        run = [idx[k]]
        while (
            k + len(run) < len(idx)
            and toks[idx[k + len(run)]].low == toks[run[0]].low
            and _joinable(text, toks[run[-1]], toks[idx[k + len(run)]])
        ):
            run.append(idx[k + len(run)])
        if len(run) > 1 and is_number_token(toks[run[0]].low):
            k += len(run)  # angka yang diulang adalah bagian dari angka itu sendiri
            continue
        if len(run) > 1:
            head, last = toks[run[0]], toks[run[-1]]
            word = head.low
            simple = (
                word in cfg.function_words
                or word in cfg.particles
                or word in INTERJECTIONS
                or word in cfg.no_reduplicate
            )
            spaced = _SPACE_GAP_RE.fullmatch(text[head.end : last.start]) is not None
            if len(run) == 2 and cfg.reduplicate_pairs and not simple and spaced:
                replacement = f"{head.text}-{last.text}"
                edits.append(
                    Edit("repeat", text[head.start : last.end], replacement, head.start, last.end)
                )
            else:
                edits.append(Edit("repeat", text[head.end : last.end], "", head.end, last.end))
            for i in run[1:]:
                removed[i] = True
        k += len(run)
    return edits


def _strip_particles(
    text: str, toks: list[_Tok], removed: list[bool], cfg: CleanConfig
) -> list[Edit]:
    edits: list[Edit] = []
    changed = True
    while changed:
        changed = False
        idx = _kept(removed)
        for pos, i in enumerate(idx):
            t = toks[i]
            if not _is_particle(t, cfg.particles):
                continue
            nxt = toks[idx[pos + 1]] if pos + 1 < len(idx) else None
            gap = text[t.end : nxt.start] if nxt is not None else text[t.end :]
            prev = toks[idx[pos - 1]] if pos > 0 else None
            # Harus ada kata lain di klausa yang sama; partikel yang sendirian dibiarkan.
            if prev is None or _CLAUSE_PUNCT_RE.search(text[prev.end : t.start]):
                continue
            if nxt is None or _CLAUSE_PUNCT_RE.search(gap):
                edits.append(Edit("particle", t.text, "", t.start, t.end))
                removed[i] = True
                changed = True
                break
    return edits


def _tidy(text: str) -> str:
    out = re.sub(r"[ \t]+", " ", text)
    out = re.sub(r" +([.,!?;:])", r"\1", out)
    out = re.sub(r",(\s*[,.!?;:])", r"\1", out)
    out = re.sub(r"(?m)^[ \t]*[,;:][ \t]*", "", out)
    out = re.sub(r"^[\s,;:]+", "", out)
    return re.sub(r"[ \t]*\n[ \t]*", "\n", out).strip()
