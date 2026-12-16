"""Pembuat `Engines` dari `Settings` dan `PipelineConfig`.

`SINORA_AI_REAL_ENGINES` memilih mesin nyata: kosong (default, semua stub), `all`, atau daftar
dipisah koma dari `diarization`, `asr`, `vad`, `embedding`, `llm`. Contoh untuk menguji tahap LLM
di laptop tanpa GPU: `SINORA_AI_REAL_ENGINES=llm` dengan Ollama lokal. Modul model diimpor malas
di dalam pemuat, jadi mode stub dan mock tidak pernah mengimpor torch.
"""

from __future__ import annotations

from collections.abc import Callable

from sinora_ai.config import Settings
from sinora_ai.engines.base import (
    AsrEngine,
    Diarizer,
    Embedder,
    Engines,
    LlmClient,
    SpeechProbe,
)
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


def build_llm(settings: Settings, config: PipelineConfig, model: str | None = None) -> LlmClient:
    """Klien LLM sesuai `llm.provider`. Penyedia eksternal melewati gerbang ADR-006 dulu."""
    from sinora_ai.llm.policy import check_llm_provider

    check_llm_provider(settings, config)
    if config.llm.provider == "gemini":
        from sinora_ai.llm.gemini_client import GeminiClient

        return GeminiClient(
            model or config.llm.model,
            settings.gemini_api_key or "",
            settings.gemini_url,
            temperature=config.llm.temperature,
            timeout_seconds=settings.llm_timeout_seconds,
        )

    from sinora_ai.llm.ollama_client import OllamaClient

    return OllamaClient(
        model or config.llm.model,
        settings.ollama_url,
        temperature=config.llm.temperature,
        num_ctx=config.llm.num_ctx,
        think=config.llm.think,
        timeout_seconds=settings.llm_timeout_seconds,
    )


def _checker_model(config: PipelineConfig) -> str | None:
    """Model pemeriksa konsistensi bila berbeda dari model LLM utama."""
    model = config.compose.consistency_model
    if not config.compose.consistency or not model or model == config.llm.model:
        return None
    return model


def asr_loader(settings: Settings, config: PipelineConfig) -> Callable[[], AsrEngine]:
    asr = config.asr
    if asr.engine == "qwen3_asr":

        def load_qwen() -> AsrEngine:
            from sinora_ai.engines.qwen3_asr_engine import Qwen3AsrEngine

            return Qwen3AsrEngine(
                asr.model,
                device=config.device,
                compute_type=asr.compute_type,
                language=asr.language,
                batch_size=asr.batch_size,
            )

        return load_qwen

    def load() -> AsrEngine:
        from sinora_ai.engines.faster_whisper_engine import FasterWhisperEngine

        return FasterWhisperEngine(
            asr.model,
            device=config.device,
            compute_type=asr.compute_type,
            batch_size=asr.batch_size,
            language=asr.language,
            hotwords=asr.hotwords,
            word_probabilities=asr.low_confidence_threshold is not None,
            download_root=settings.model_dir,
        )

    return load


def diarizer_loader(config: PipelineConfig) -> Callable[[], Diarizer]:
    def load() -> Diarizer:
        from sinora_ai.engines.pyannote_diarizer import PyannoteDiarizer

        return PyannoteDiarizer(config.diarization.pipeline, device=config.device)

    return load


def probe_loader() -> Callable[[], SpeechProbe]:
    def load() -> SpeechProbe:
        from sinora_ai.engines.silero_probe import SileroProbe

        return SileroProbe()

    return load


def embedder_loader(config: PipelineConfig) -> Callable[[], Embedder]:
    def load() -> Embedder:
        from sinora_ai.engines.st_embedder import SentenceTransformerEmbedder

        return SentenceTransformerEmbedder(config.embedding.model, device=config.embedding.device)

    return load


def build_engines(settings: Settings, config: PipelineConfig) -> Engines:
    real = parse_real_engines(settings.real_engines)
    return Engines(
        diarizer=diarizer_loader(config) if "diarization" in real else None,
        asr=asr_loader(settings, config) if "asr" in real else None,
        speech_probe=probe_loader() if "vad" in real else None,
        embedder=embedder_loader(config) if "embedding" in real else None,
        llm=build_llm(settings, config) if "llm" in real else None,
        checker=(
            build_llm(settings, config, checker_model)
            if "llm" in real and (checker_model := _checker_model(config))
            else None
        ),
    )
