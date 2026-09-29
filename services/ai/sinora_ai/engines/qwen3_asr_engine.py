"""`AsrEngine` penantang (ADR-002): Qwen3-ASR (`Qwen/Qwen3-ASR-1.7B` batch, `-0.6B` live).

- Dipilih lewat konfigurasi: `asr.engine: qwen3_asr` (kandidat `configs/candidates/asr_qwen3.yaml`)
  atau `live.engine: qwen3_asr`. Default tetap faster-whisper; penantang menggantikan default
  hanya bila memenuhi aturan ganti ADR-002 pada benchmark C.
- Bahasa dipaksa Indonesia (`language="Indonesian"`), sehingga keluaran hanya teks.
- **Tanpa konteks antar-potongan:** argumen `context` Qwen tidak diisi (uji asap: Qwen menyalin
  konteks, WER 0,316 → 0,488). Glosarium dan `hotwords` tidak dipakai.
- Tanpa cap waktu per kata (butuh model aligner terpisah): satu potongan teks per potongan audio,
  tanpa probabilitas kata, sehingga `segments[].low_confidence` tidak dikirim untuk mesin ini.
- Pustaka `qwen-asr` (dan torch) diimpor malas di sini saja; modul ini hanya dimuat lewat pemuat di
  `engines/factory.py`. `qwen-asr` 0.0.6 mem-pin `transformers==4.57.6`, sedangkan extra `gpu`
  memakai transformers 5.x, jadi paketnya **tidak** ada di `pyproject.toml`; pasang di PC GPU
  (lihat `docs/model.md`). Diuji dengan pustaka palsu di tes unit dan model asli di
  `tests/integration` (`@pytest.mark.gpu`).
"""

from __future__ import annotations

import importlib
from typing import Any

from sinora_ai.engines.base import SAMPLE_RATE, AsrOutput, AsrPiece, EngineUnavailable

LANGUAGES = {"id": "Indonesian"}
DTYPES = ("bfloat16", "float16", "float32")
INSTALL_HINT = (
    "Paket qwen-asr belum terpasang. Pasang di venv layanan AI di PC GPU "
    "(uv pip install qwen-asr==0.0.6; lihat services/ai/docs/model.md), atau pakai "
    "asr.engine: faster_whisper."
)


class Qwen3AsrUnavailable(EngineUnavailable):
    """Paket `qwen-asr` tidak ada atau konfigurasi tidak didukung."""


def _load_qwen() -> Any:
    try:
        return importlib.import_module("qwen_asr")
    except ImportError as exc:  # pragma: no cover - pesan diuji lewat Qwen3AsrUnavailable
        raise Qwen3AsrUnavailable(INSTALL_HINT) from exc


class Qwen3AsrEngine:
    def __init__(
        self,
        model: str,
        *,
        device: str = "cuda",
        compute_type: str = "bfloat16",
        language: str = "id",
        batch_size: int = 1,
        max_new_tokens: int = 512,
    ) -> None:
        if compute_type not in DTYPES:
            raise Qwen3AsrUnavailable(
                f"compute_type {compute_type} tidak didukung Qwen3-ASR (pilih {', '.join(DTYPES)})"
            )
        if language not in LANGUAGES:
            raise Qwen3AsrUnavailable(f"Bahasa {language} tidak didukung (hanya id)")
        qwen = _load_qwen()
        torch: Any = importlib.import_module("torch")
        self._np: Any = importlib.import_module("numpy")
        self.name = f"qwen3-asr/{model.rsplit('/', 1)[-1]}"
        self._language = LANGUAGES[language]
        self._model = qwen.Qwen3ASRModel.from_pretrained(
            model,
            dtype=getattr(torch, compute_type),
            device_map="cuda:0" if device == "cuda" else device,
            max_inference_batch_size=batch_size,
            max_new_tokens=max_new_tokens,
        )

    def _text(self, pcm: bytes) -> str:
        audio = self._np.frombuffer(pcm, dtype=self._np.int16).astype(self._np.float32) / 32768.0
        if audio.size < SAMPLE_RATE // 10:
            return ""
        results = self._model.transcribe(audio=(audio, SAMPLE_RATE), language=self._language)
        if not results:
            return ""
        return " ".join(str(results[0].text).split())

    def transcribe(self, pcm: bytes, *, hotwords: str | None = None) -> AsrOutput:
        del hotwords  # Qwen3-ASR tanpa hotwords; `context` sengaja tidak dipakai (ADR-002)
        text = self._text(pcm)
        if not text:
            return AsrOutput(())
        return AsrOutput((AsrPiece(0, len(pcm) // 32, text),))


class Qwen3AsrStreaming:
    """`StreamingAsr` live (R5.10, penantang `Qwen3-ASR-0.6B`): transkripsi ulang buffer ucapan."""

    def __init__(self, model: str, *, device: str = "cuda", compute_type: str = "bfloat16") -> None:
        self._engine = Qwen3AsrEngine(model, device=device, compute_type=compute_type)

    def transcribe(self, pcm: bytes) -> str:
        return self._engine._text(pcm)
