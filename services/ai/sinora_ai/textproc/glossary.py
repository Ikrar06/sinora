"""Koreksi istilah pasca-ASR terhadap glosarium (R5.4, tahap `clean`).

Setiap n-gram kata (1 sampai `max_ngram`) dibandingkan secara fuzzy, tanpa peduli huruf besar/kecil,
dengan bentuk baku dan varian setiap istilah. Kandidat dengan skor ≥ `threshold` diganti ke bentuk
baku glosarium; kandidat yang bertumpuk dipilih menurut skor tertinggi, lalu n-gram terpanjang,
lalu posisi paling awal.

Pengaman terhadap kata umum: n-gram yang semua katanya ada di `exceptions` tidak dikoreksi lewat
kemiripan (juga tidak dirapikan huruf besarnya), dan n-gram yang lebih pendek dari `min_length`
huruf dilewati. Varian yang tercantum di glosarium tetap diganti bila cocok persis (juga bila lebih
panjang dari `max_ngram` kata), karena varian adalah pernyataan eksplisit pemilik glosarium.
"""

from __future__ import annotations

from collections.abc import Sequence
from dataclasses import dataclass, field

from sinora_ai.textproc.fuzzy import Scorer, resolve_scorer
from sinora_ai.textproc.text import Token, normalize, tokenize

# Kata umum dan partikel logat Makassar yang tidak boleh berubah menjadi istilah glosarium.
DEFAULT_EXCEPTIONS: frozenset[str] = frozenset(
    {
        # partikel dan sapaan logat Makassar
        "iye", "iya", "ji", "mi", "ki", "di", "toh", "tawwa", "kodong", "ededeh", "sallang",
        # kata fungsi dan kata umum rapat
        "ada", "adalah", "akan", "atau", "bahwa", "baik", "bapak", "belum", "bisa", "dalam",
        "dan", "dari", "dengan", "harus", "ibu", "ini", "itu", "juga", "kami", "karena", "kita",
        "kota", "lagi", "masih", "mereka", "nanti", "oleh", "pada", "para", "rapat", "saja",
        "sama", "saya", "sudah", "tadi", "tahun", "tapi", "tidak", "untuk", "yang", "data", "dana",
        "dinas", "kerja", "program", "kegiatan", "anggaran", "laporan", "hasil", "sekarang",
    }
)  # fmt: skip


@dataclass(frozen=True)
class GlossaryEntry:
    term: str
    variants: tuple[str, ...] = ()


@dataclass(frozen=True)
class GlossaryConfig:
    threshold: float = 85.0
    max_ngram: int = 3
    min_length: int = 4
    """Panjang minimal n-gram (huruf, tanpa spasi) agar boleh dikoreksi lewat kemiripan."""
    exceptions: frozenset[str] = field(default=DEFAULT_EXCEPTIONS)

    def __post_init__(self) -> None:
        if not 0.0 <= self.threshold <= 100.0:
            raise ValueError("threshold harus di antara 0 dan 100")
        if self.max_ngram < 1:
            raise ValueError("max_ngram minimal 1")
        if self.min_length < 1:
            raise ValueError("min_length minimal 1")


@dataclass(frozen=True)
class Correction:
    original: str
    replacement: str
    start: int
    """Posisi karakter di teks masukan (bukan teks hasil)."""
    end: int
    score: float
    matched_form: str
    """Bentuk glosarium (istilah baku atau varian) yang paling mirip."""


@dataclass(frozen=True)
class GlossaryResult:
    text: str
    corrections: tuple[Correction, ...]


@dataclass(frozen=True)
class _Form:
    norm: str
    compact: str
    term: str
    explicit_variant: bool


@dataclass(frozen=True)
class _Candidate:
    tok_start: int
    tok_end: int
    score: float
    form: _Form


def correct_terms(
    text: str,
    glossary: Sequence[GlossaryEntry],
    config: GlossaryConfig | None = None,
    scorer: Scorer | None = None,
) -> GlossaryResult:
    cfg = config or GlossaryConfig()
    sc = resolve_scorer(scorer)
    forms = _forms(glossary)
    tokens = tokenize(text)
    if not forms or not tokens:
        return GlossaryResult(text, ())

    exceptions = {normalize(w) for w in cfg.exceptions}
    candidates: list[_Candidate] = []
    # Bentuk glosarium yang lebih panjang dari max_ngram tetap bisa cocok persis, tanpa fuzzy.
    longest_form = max(len(f.norm.split()) for f in forms)
    for n in range(1, max(cfg.max_ngram, longest_form) + 1):
        for i in range(len(tokens) - n + 1):
            window = tokens[i : i + n]
            best = _best_form(window, forms, cfg, exceptions, sc, fuzzy=n <= cfg.max_ngram)
            if best is not None:
                candidates.append(_Candidate(i, i + n, best[0], best[1]))

    chosen = _select(candidates)
    corrections: list[Correction] = []
    for c in chosen:
        start, end = tokens[c.tok_start].start, tokens[c.tok_end - 1].end
        original = text[start:end]
        if original == c.form.term:
            continue
        corrections.append(
            Correction(original, c.form.term, start, end, round(c.score, 2), c.form.norm)
        )

    out = text
    for fix in sorted(corrections, key=lambda f: f.start, reverse=True):
        out = out[: fix.start] + fix.replacement + out[fix.end :]
    return GlossaryResult(out, tuple(corrections))


def _forms(glossary: Sequence[GlossaryEntry]) -> list[_Form]:
    forms: list[_Form] = []
    for entry in glossary:
        if not normalize(entry.term):
            continue
        for surface, is_variant in [(entry.term, False), *((v, True) for v in entry.variants)]:
            norm = normalize(surface)
            if norm:
                forms.append(_Form(norm, norm.replace(" ", ""), entry.term, is_variant))
    return forms


def _best_form(
    window: list[Token],
    forms: list[_Form],
    cfg: GlossaryConfig,
    exceptions: set[str],
    sc: Scorer,
    fuzzy: bool,
) -> tuple[float, _Form] | None:
    norm = normalize(" ".join(t.text for t in window))
    compact = norm.replace(" ", "")
    words = norm.split()
    common = all(w in exceptions for w in words)
    # Varian yang cocok persis selalu diganti, apa pun pengamannya. Istilah baku yang cocok persis
    # hanya dirapikan (huruf besar/kecil) bila bukan kata umum.
    for form in forms:
        if norm == form.norm and (form.explicit_variant or not common):
            return 100.0, form
    if not fuzzy or len(compact) < cfg.min_length or common:
        return None
    best: tuple[float, _Form] | None = None
    for form in forms:
        # Saring murah: panjang yang terlalu jauh tidak mungkin melewati ambang.
        longest = max(len(compact), len(form.compact))
        if abs(len(compact) - len(form.compact)) > longest * (1 - cfg.threshold / 100) + 1:
            continue
        # Bandingkan juga tanpa spasi agar istilah yang terpecah ASR ("bri da") tetap terdeteksi.
        score = max(sc.ratio(norm, form.norm), sc.ratio(compact, form.compact))
        if score >= cfg.threshold and (best is None or score > best[0]):
            best = (score, form)
    return best


def _select(candidates: list[_Candidate]) -> list[_Candidate]:
    ranked = sorted(candidates, key=lambda c: (-c.score, -(c.tok_end - c.tok_start), c.tok_start))
    taken: set[int] = set()
    chosen: list[_Candidate] = []
    for c in ranked:
        span = set(range(c.tok_start, c.tok_end))
        if span & taken:
            continue
        taken |= span
        chosen.append(c)
    return sorted(chosen, key=lambda c: c.tok_start)
