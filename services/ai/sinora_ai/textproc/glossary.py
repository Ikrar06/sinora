"""Koreksi istilah pasca-ASR terhadap glosarium (R5.4, tahap `clean`).

Setiap n-gram kata (1 sampai `max_ngram`) dibandingkan secara fuzzy, tanpa peduli huruf besar/kecil,
dengan bentuk baku setiap istilah (varian hanya cocok persis, lihat di bawah). Kandidat dengan skor
≥ `threshold` diganti ke bentuk baku glosarium; kandidat yang bertumpuk dipilih menurut skor
tertinggi, lalu n-gram terpanjang, lalu posisi paling awal.

Pengaman terhadap kata umum: n-gram yang semua katanya ada di `exceptions` tidak dikoreksi lewat
kemiripan (juga tidak dirapikan huruf besarnya), dan n-gram yang lebih pendek dari `min_length`
huruf dilewati. Varian yang tercantum di glosarium tetap diganti bila cocok persis (juga bila lebih
panjang dari `max_ngram` kata), karena varian adalah pernyataan eksplisit pemilik glosarium.

Pengaman tambahan (audit 27 September 2026):

- **Kata baku yang dekat** (`standard_words`: notulen, notulis, notula, ...) tidak pernah diganti
  lewat kemiripan menjadi istilah lain ("notulen" tetap "notulen" walau glosarium memuat
  "notulensi"). Hanya varian eksplisit atau istilah yang sama persis yang mengubahnya.
- **Setiap token n-gram harus ikut cocok**: n-gram lebih dari satu kata ditolak bila token
  tepinya kata tugas atau partikel (`EDGE_WORDS`), atau bila membuang token tepi tidak menurunkan
  skor ("notulen sih" tidak menjadi "notulensi"; "kelar avel" tetap menjadi "Laravel" dan
  "e planing" menjadi "e-Planning").
- **Varian berklitik**: varian eksplisit juga cocok bila kata terakhirnya diberi klitik
  (`ENCLITICS`: -nya, -ku, -mu, -lah, -kah); klitiknya dipertahankan ("dokter hadirnya" menjadi
  "daftar hadirnya"). Hanya untuk varian eksplisit yang cocok persis setelah klitik dilepas.
- **Huruf kapital awal dipertahankan**: bila teks asli diawali huruf besar dan bentuk baku diawali
  huruf kecil ("Notula" di awal kalimat), huruf pertama hasil tetap besar.
"""

from __future__ import annotations

from collections.abc import Sequence
from dataclasses import dataclass, field, replace

from sinora_ai.textproc.fuzzy import Scorer, resolve_scorer
from sinora_ai.textproc.makassar import ALL_DIALECT_WORDS
from sinora_ai.textproc.text import Token, normalize, tokenize

# Kata umum dan kata logat Makassar (partikel, seruan, sapaan) yang tidak boleh berubah menjadi
# istilah glosarium.
DEFAULT_EXCEPTIONS: frozenset[str] = ALL_DIALECT_WORDS | frozenset(
    {
        # kata fungsi dan kata umum rapat
        "ada", "adalah", "akan", "atau", "bahwa", "baik", "bapak", "belum", "bisa", "dalam",
        "dan", "dari", "dengan", "harus", "ibu", "ini", "itu", "juga", "kami", "karena", "kita",
        "kota", "lagi", "masih", "mereka", "nanti", "oleh", "pada", "para", "rapat", "saja",
        "sama", "saya", "sudah", "tadi", "tahun", "tapi", "tidak", "untuk", "yang", "data", "dana",
        "dinas", "kerja", "program", "kegiatan", "anggaran", "laporan", "hasil", "sekarang",
    }
)  # fmt: skip


# Kata baku yang dekat dengan istilah glosarium umum; tidak pernah dikoreksi lewat kemiripan.
DEFAULT_STANDARD_WORDS: frozenset[str] = frozenset(
    {
        "notulen", "notulennya", "notulis", "notulisnya", "notula", "notulanya", "notulensi",
        "notulensinya", "verifikasi", "verifikator", "inovasi", "inovator", "laporan", "pelapor",
    }
)  # fmt: skip
# Klitik yang boleh menempel pada varian eksplisit (dipertahankan saat diganti).
ENCLITICS: tuple[str, ...] = ("nya", "lah", "kah", "ku", "mu")
# Partikel dan kata tugas pendek yang tidak boleh tertelan di tepi n-gram.
EDGE_WORDS: frozenset[str] = ALL_DIALECT_WORDS | frozenset(
    {"sih", "kan", "dong", "deh", "lah", "pun", "nya", "kok", "tuh", "nih", "ya", "yah", "nah"}
)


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
    standard_words: frozenset[str] = field(default=DEFAULT_STANDARD_WORDS)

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
    standard = {normalize(w) for w in cfg.standard_words}
    candidates: list[_Candidate] = []
    # Bentuk glosarium yang lebih panjang dari max_ngram tetap bisa cocok persis, tanpa fuzzy.
    longest_form = max(len(f.norm.split()) for f in forms)
    for n in range(1, max(cfg.max_ngram, longest_form) + 1):
        for i in range(len(tokens) - n + 1):
            window = tokens[i : i + n]
            best = _best_form(
                window, forms, cfg, exceptions, standard, sc, fuzzy=n <= cfg.max_ngram
            )
            if best is not None:
                candidates.append(_Candidate(i, i + n, best[0], best[1]))

    chosen = _select(candidates)
    corrections: list[Correction] = []
    for c in chosen:
        start, end = tokens[c.tok_start].start, tokens[c.tok_end - 1].end
        original = text[start:end]
        replacement = _keep_initial_capital(original, c.form.term)
        if original == replacement:
            continue
        corrections.append(
            Correction(original, replacement, start, end, round(c.score, 2), c.form.norm)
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


def _keep_initial_capital(original: str, replacement: str) -> str:
    if original[:1].isupper() and replacement[:1].islower():
        return replacement[:1].upper() + replacement[1:]
    return replacement


def _score(norm: str, form: _Form, sc: Scorer) -> float:
    # Bandingkan juga tanpa spasi agar istilah yang terpecah ASR ("bri da") tetap terdeteksi.
    return max(sc.ratio(norm, form.norm), sc.ratio(norm.replace(" ", ""), form.compact))


def _best_form(
    window: list[Token],
    forms: list[_Form],
    cfg: GlossaryConfig,
    exceptions: set[str],
    standard: set[str],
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
    for suffix in ENCLITICS:
        stem = norm.removesuffix(suffix)
        if stem == norm or not stem.strip():
            continue
        for form in forms:
            if form.explicit_variant and stem == form.norm:
                return 100.0, replace(form, term=form.term + suffix)
    if not fuzzy or len(compact) < cfg.min_length or common:
        return None
    if any(w in standard for w in words):
        return None  # kata baku yang dekat tidak diubah menjadi istilah lain
    if len(words) > 1 and (words[0] in EDGE_WORDS or words[-1] in EDGE_WORDS):
        return None  # partikel atau kata tugas di tepi tidak boleh ikut tertelan
    best: tuple[float, _Form] | None = None
    for form in forms:
        # Varian salah dengar hanya berlaku bila cocok persis (di atas). Kemiripan terhadap varian
        # menjauh dua langkah dari istilah baku dan menelan kata lain: "dokter Hadi" (nama orang)
        # mirip varian "dokter hadir" lalu menjadi "daftar hadir".
        if form.explicit_variant:
            continue
        # Saring murah: panjang yang terlalu jauh tidak mungkin melewati ambang.
        longest = max(len(compact), len(form.compact))
        if abs(len(compact) - len(form.compact)) > longest * (1 - cfg.threshold / 100) + 1:
            continue
        score = _score(norm, form, sc)
        if score >= cfg.threshold and (best is None or score > best[0]):
            best = (score, form)
    if best is not None and len(words) > 1:
        # Setiap token harus ikut cocok: token tepi yang tidak menaikkan skor berarti kata lain
        # yang ikut tertelan.
        for shorter in (" ".join(words[1:]), " ".join(words[:-1])):
            if _score(shorter, best[1], sc) >= best[0]:
                return None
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
