"""Pembuat `Engines` dari `Settings` dan `PipelineConfig`.

`SINORA_AI_REAL_ENGINES` memilih mesin nyata: kosong (default, semua stub), `all`, atau daftar
dipisah koma dari `diarization`, `asr`, `vad`, `embedding`, `llm`. Contoh untuk menguji tahap LLM
di laptop tanpa GPU: `SINORA_AI_REAL_ENGINES=llm` dengan Ollama lokal. Modul model diimpor malas
di dalam pemuat, jadi mode stub dan mock tidak pernah mengimpor torch.
"""

from __future__ import annotations

from sinora_ai.config import Settings
from sinora_ai.engines.base import Engines, LlmClient
from sinora_ai.pipeline.config import PipelineConfig

ENGINE_NAMES: tuple[str, ...] = ("diarization", "asr", "vad", "embedding", "llm")


def parse_real_engines(raw: str) -> frozenset[str]:
    names = {n.strip().lower() for n in raw.split(",") if n.strip()}
    if "all" in names:
        return frozenset(ENGINE_NAMES)
    unknown = sorted(names - set(ENGINE_NAMES))
    if unknown:
        raise ValueError(
            f"SINORA_AI_REAL_ENGINES tidak dikenal: {', '.join(unknown)} "
            f"(pilihan: all, {', '.join(ENGINE_NAMES)})"
        )
    return frozenset(names)


def build_llm(settings: Settings, config: PipelineConfig) -> LlmClient:
    from sinora_ai.llm.ollama_client import OllamaClient

    return OllamaClient(
        config.llm.model,
        settings.ollama_url,
        temperature=config.llm.temperature,
        num_ctx=config.llm.num_ctx,
        think=config.llm.think,
        timeout_seconds=settings.llm_timeout_seconds,
    )


def build_engines(settings: Settings, config: PipelineConfig) -> Engines:
    real = parse_real_engines(settings.real_engines)
    unsupported = sorted(real - {"llm"})
    if unsupported:
        raise ValueError(f"Mesin nyata belum tersedia di versi ini: {', '.join(unsupported)}")
    return Engines(llm=build_llm(settings, config) if "llm" in real else None)
