"""Algoritme teks murni untuk pipeline (tanpa model, tanpa I/O). Lihat README.md di folder ini."""

from sinora_ai.textproc.evidence import (
    BlockValidation,
    Evidence,
    EvidenceCheck,
    EvidenceConfig,
    EvidenceLike,
    EvidenceStatus,
    FlagReason,
    Segment,
    SegmentLike,
    check_evidence,
    index_segments,
    validate_block,
)
from sinora_ai.textproc.facts import Fact, FactConfig, FactKind, extract_facts, find_new_facts
from sinora_ai.textproc.fuzzy import DEFAULT_SCORER, DifflibScorer, Scorer
from sinora_ai.textproc.glossary import (
    DEFAULT_EXCEPTIONS,
    Correction,
    GlossaryConfig,
    GlossaryEntry,
    GlossaryResult,
    correct_terms,
)
from sinora_ai.textproc.text import normalize
from sinora_ai.textproc.turns import (
    Chunk,
    ChunkConfig,
    ChunkResult,
    ShortSegmentPolicy,
    Span,
    Turn,
    build_chunks,
)

__all__ = [
    "DEFAULT_EXCEPTIONS",
    "DEFAULT_SCORER",
    "BlockValidation",
    "Chunk",
    "ChunkConfig",
    "ChunkResult",
    "Correction",
    "DifflibScorer",
    "Evidence",
    "EvidenceCheck",
    "EvidenceConfig",
    "EvidenceLike",
    "EvidenceStatus",
    "Fact",
    "FactConfig",
    "FactKind",
    "FlagReason",
    "GlossaryConfig",
    "GlossaryEntry",
    "GlossaryResult",
    "Scorer",
    "Segment",
    "SegmentLike",
    "ShortSegmentPolicy",
    "Span",
    "Turn",
    "build_chunks",
    "check_evidence",
    "correct_terms",
    "extract_facts",
    "find_new_facts",
    "index_segments",
    "normalize",
    "validate_block",
]
