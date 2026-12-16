"""Gerbang LLM eksternal (ADR-006).

Bawaan SINORA sepenuhnya lokal (Ollama). Penyedia eksternal (`llm.provider: gemini`) hanya boleh
dipakai di instalasi **di luar Brida**, karena data rapat Brida tidak boleh keluar dari perangkat.
Penyedia eksternal ditolak kecuali instalasi menyalakannya secara eksplisit di `ai.env`:

    SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya
    GEMINI_API_KEY=...

Pemeriksaan dipanggil saat worker start, saat `doctor`, dan saat mesin LLM dibuat, sehingga
konfigurasi yang salah tidak pernah sempat mengirim transkrip.
"""

from __future__ import annotations

from sinora_ai.config import Settings
from sinora_ai.pipeline.config import PipelineConfig

EXTERNAL_PROVIDERS: frozenset[str] = frozenset({"gemini"})


class ExternalLlmNotAllowed(ValueError):
    """Konfigurasi meminta LLM eksternal, tetapi instalasi tidak mengizinkannya."""


def is_external(config: PipelineConfig) -> bool:
    return config.llm.provider in EXTERNAL_PROVIDERS


def check_llm_provider(settings: Settings, config: PipelineConfig) -> None:
    """Lempar `ExternalLlmNotAllowed` bila penyedia eksternal dipakai tanpa izin atau kunci."""
    if not is_external(config):
        return
    if not settings.external_llm_allowed:
        raise ExternalLlmNotAllowed(
            f"llm.provider '{config.llm.provider}' mengirim transkrip ke layanan di luar "
            "perangkat, dan instalasi ini tidak mengizinkannya. Instalasi Brida wajib memakai "
            "LLM lokal (ADR-006). Untuk instalasi di luar Brida, isi "
            "SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya di ai.env."
        )
    if config.llm.provider == "gemini" and not settings.gemini_api_key:
        raise ExternalLlmNotAllowed("llm.provider 'gemini' butuh GEMINI_API_KEY di ai.env.")


def external_warning(config: PipelineConfig) -> str | None:
    """Peringatan untuk log start dan `doctor` bila LLM eksternal aktif."""
    if not is_external(config):
        return None
    return (
        f"LLM eksternal aktif ({config.llm.provider}/{config.llm.model}): transkrip dikirim "
        "ke layanan di luar perangkat. Jangan dipakai untuk rapat Brida (ADR-006)."
    )
