"""Konfigurasi pipeline dari YAML (R6, KNF-27).

Urutan timpaan, dari rendah ke tinggi:
1. `configs/default.yaml` di `SINORA_AI_CONFIG_DIR`;
2. berkas kandidat (`SINORA_AI_PIPELINE_CONFIG` atau argumen `--config`), digabung dalam;
3. env `SINORA_AI_CFG__<bagian>__<kunci>=<nilai YAML>`, misalnya `SINORA_AI_CFG__asr__model=small`.
Kunci yang tidak dikenal ditolak (`extra="forbid"`) agar salah ketik tidak diam-diam diabaikan.
Galat validasi dibungkus `ConfigError` berbahasa Indonesia yang menyebut kunci bermasalah dan cara
memulihkan ketidakcocokan kode dan konfigurasi (deploy tanpa restart).
"""

from __future__ import annotations

import os
from collections.abc import Mapping
from pathlib import Path
from typing import Any, Literal

import yaml
from pydantic import BaseModel, ConfigDict, Field, ValidationError, model_validator

ENV_PREFIX = "SINORA_AI_CFG__"


class _Section(BaseModel):
    model_config = ConfigDict(extra="forbid")


class DiarizationConfig(_Section):
    pipeline: str
    min_speakers: int | None = None
    max_speakers: int | None = None


class ChunksConfig(_Section):
    pad_s: float = Field(ge=0)
    min_chunk_s: float = Field(ge=0)
    short_segments: Literal["drop", "merge"]
    merge_max_gap_s: float = Field(ge=0)
    """Jarak maksimal menempelkan potongan pendek (kebijakan `merge`)."""
    merge_gap_s: float = Field(default=3.0, ge=0)
    """Giliran berurutan pembicara sama digabung bila jedanya <= nilai ini (uji e2e: 3 detik)."""
    short_standalone: Literal["drop", "transcribe"] = "drop"
    """Hanya untuk `merge`: potongan pendek tanpa tetangga pembicara sama dibuang (`drop`) atau
    ditranskripsi sendiri lalu disaring filter halusinasi (`transcribe`, kandidat uji M4)."""


class VadConfig(_Section):
    engine: Literal["silero"]
    min_speech_ratio: float = Field(ge=0, le=1)
    min_rms_dbfs: float


class AsrConfig(_Section):
    engine: Literal["faster_whisper", "qwen3_asr"]
    model: str
    compute_type: str
    batch_size: int = Field(ge=1)
    language: Literal["id"]
    condition_on_previous_text: bool
    context: Literal["none"]
    hotwords: str | None = None
    hotwords_from_glossary: bool = False
    """Tambahkan istilah glosarium (dasar + permintaan job) ke `hotwords` faster-whisper
    (kandidat uji M4, ADR-002). Bukan `initial_prompt`; mesin lain mengabaikannya."""
    low_confidence_threshold: float | None = Field(default=None, ge=0, le=1)
    """Kata dengan probabilitas ASR di bawah ambang ini masuk `segments[].low_confidence`
    (kontrak 2.2). None = mati (tanpa `word_timestamps`, field tidak dikirim)."""


class CleanConfig(_Section):
    glossary_fuzzy_threshold: float = Field(ge=0, le=100)
    llm: bool = False
    """Perapian ejaan dengan LLM setelah aturan textproc. Default mati (uji e2e: memperburuk WER
    dan paling lambat); nama lama `llm_polish` tetap diterima dan menimpa `llm`."""

    @model_validator(mode="before")
    @classmethod
    def _legacy_llm_polish(cls, data: Any) -> Any:
        if isinstance(data, dict) and "llm_polish" in data:
            data = dict(data)
            data["llm"] = data.pop("llm_polish")
        return data


class LlmConfig(_Section):
    provider: Literal["ollama", "gemini"]
    """`ollama` (lokal, bawaan). `gemini` mengirim transkrip ke Google: hanya di luar Brida
    dan hanya bila instalasi mengizinkan (ADR-006, `llm/policy.py`)."""
    model: str
    think: bool
    num_ctx: int = Field(ge=1024)
    temperature: float = Field(ge=0)
    keep_alive: int | str


class EmbeddingConfig(_Section):
    model: str
    device: Literal["cpu", "cuda"]


class SegmentConfig(_Section):
    window_s: int = Field(ge=1)
    min_topic_min: float = Field(ge=0)
    max_topic_min: float = Field(ge=0)
    opening_minutes: float = Field(ge=0)
    merge_threshold: float = Field(ge=0, le=1)
    agenda_switch_penalty: float = Field(default=0.15, ge=0)
    """Dengan agenda: biaya pindah butir (satuan kemiripan kosinus per jendela); 0 = per jendela."""
    agenda_backward_penalty: float = Field(default=0.10, ge=0)
    """Dengan agenda: biaya tambahan pindah ke butir yang lebih awal dalam urutan agenda."""


class ExtractConfig(_Section):
    prompt: str = "extract_v2"
    """Berkas prompt di `pipeline/prompts/` (extract_v1 tetap ada untuk perbandingan)."""
    window_min: float = Field(gt=0)
    overlap_min: float = Field(ge=0)
    quote_max_words: int = Field(ge=1)
    dedup_threshold: float = Field(ge=0, le=1)
    near_dup_word_overlap: float = Field(default=0.5, ge=0, le=1)
    """Butir hampir sama (bukti dan kata isi bertumpuk ≥ nilai ini) disatukan; 1 = mati."""


class ComposeConfig(_Section):
    prompt: str = "narrative_v2"
    """Prompt narasi (narrative_v1 tetap ada untuk perbandingan)."""
    mode: Literal["per_topic", "single_pass"]
    single_pass_max_min: float = Field(ge=0)
    consistency: bool = True
    """Pemeriksaan konsistensi narasi dan rincian terhadap transkrip (prompt consistency_v1)."""
    consistency_model: str | None = None
    """Model Ollama pemeriksa (None = model `llm`). Model lain dimuat sekali setelah semua topik
    tersusun; model utama dilepas dulu agar tidak berebut VRAM."""
    map_terms: bool = True
    """Pemetaan istilah Inggris ke istilah dinas setelah LLM."""


class ValidateConfig(_Section):
    fuzzy_threshold: float = Field(ge=0, le=100)


class LiveConfig(_Section):
    engine: Literal["faster_whisper", "qwen3_asr"]
    model: str
    compute_type: str
    partial_interval_ms: int = Field(ge=100)
    final_silence_ms: int = Field(ge=100)


class GlossaryTermConfig(_Section):
    term: str = Field(min_length=1)
    variants: list[str] = Field(default_factory=list)
    """Bentuk salah dengar yang selalu diganti ke `term` bila cocok persis."""
    note: str | None = None


class PipelineConfig(_Section):
    device: Literal["cuda", "cpu"]
    diarization: DiarizationConfig
    chunks: ChunksConfig
    vad: VadConfig
    asr: AsrConfig
    clean: CleanConfig
    llm: LlmConfig
    embedding: EmbeddingConfig
    segment: SegmentConfig
    extract: ExtractConfig
    compose: ComposeConfig
    validate_: ValidateConfig = Field(alias="validate")
    live: LiveConfig
    glossary: list[GlossaryTermConfig] = Field(default_factory=list)
    """Glosarium dasar, digabung dengan glosarium permintaan job tanpa duplikat."""

    model_config = ConfigDict(extra="forbid", populate_by_name=True)

    @model_validator(mode="after")
    def _pemeriksa_satu_penyedia(self) -> PipelineConfig:
        """Pemeriksa konsistensi memakai penyedia yang sama dengan LLM utama (ADR-006):
        tag Ollama (`nama:tag`) tidak boleh dikirim ke penyedia lain."""
        checker = self.compose.consistency_model
        external = self.llm.provider != "ollama" and self.compose.consistency
        if external and checker and ":" in checker:
            raise ValueError(
                f"compose.consistency_model '{checker}' adalah tag Ollama, sedangkan "
                f"llm.provider '{self.llm.provider}'. Isi model {self.llm.provider} "
                "atau samakan dengan llm.model."
            )
        return self

    def models(self) -> dict[str, str]:
        """Nama model untuk `AiResult.models`."""
        stt = (
            f"faster-whisper/{self.asr.model}"
            if self.asr.engine == "faster_whisper"
            else self.asr.model
        )
        return {
            "stt": stt,
            "diarization": self.diarization.pipeline,
            "llm": f"{self.llm.provider}/{self.llm.model}",
            "embedding": self.embedding.model,
        }


def deep_merge(base: Mapping[str, Any], override: Mapping[str, Any]) -> dict[str, Any]:
    out = dict(base)
    for key, value in override.items():
        if isinstance(value, Mapping) and isinstance(out.get(key), Mapping):
            out[key] = deep_merge(out[key], value)
        else:
            out[key] = value
    return out


def _read_yaml(path: Path) -> dict[str, Any]:
    data = yaml.safe_load(path.read_text(encoding="utf-8")) or {}
    if not isinstance(data, dict):
        raise ValueError(f"{path}: isi YAML harus berupa mapping")
    return data


def env_overrides(environ: Mapping[str, str]) -> dict[str, Any]:
    out: dict[str, Any] = {}
    for name, raw in environ.items():
        if not name.startswith(ENV_PREFIX):
            continue
        keys = [k for k in name[len(ENV_PREFIX) :].lower().split("__") if k]
        if not keys:
            continue
        node = out
        for key in keys[:-1]:
            node = node.setdefault(key, {})
        node[keys[-1]] = yaml.safe_load(raw)
    return out


class ConfigError(ValueError):
    """Konfigurasi di disk tidak cocok dengan kode yang berjalan (atau salah isi)."""


RESTART_HINT = (
    "Biasanya kode layanan dan konfigurasi di disk berbeda versi (git pull tanpa restart, atau "
    "restart sebelum pull). Perbarui dengan deploy/update.sh atau restart: "
    "systemctl --user restart sinora-ai-api sinora-ai-worker."
)


def explain_validation_error(exc: ValidationError) -> str:
    unknown: list[str] = []
    other: list[str] = []
    for err in exc.errors():
        where = ".".join(str(part) for part in err["loc"])
        if err["type"] == "extra_forbidden":
            unknown.append(where)
        else:
            other.append(f"{where}: {err['msg']}")
    parts = []
    if unknown:
        parts.append("kunci tidak dikenal kode ini: " + ", ".join(sorted(set(unknown))))
    if other:
        parts.append("isian tidak valid: " + "; ".join(other[:5]))
    return f"Konfigurasi tidak cocok dengan kode ({' | '.join(parts)}). {RESTART_HINT}"


def load_pipeline_config(
    config_dir: Path,
    candidate: Path | None = None,
    environ: Mapping[str, str] | None = None,
) -> PipelineConfig:
    data = _read_yaml(config_dir / "default.yaml")
    if candidate is not None:
        data = deep_merge(data, _read_yaml(candidate))
    data = deep_merge(data, env_overrides(os.environ if environ is None else environ))
    try:
        return PipelineConfig.model_validate(data)
    except ValidationError as exc:
        raise ConfigError(explain_validation_error(exc)) from exc
