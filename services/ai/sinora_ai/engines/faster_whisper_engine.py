"""`AsrEngine` default (ADR-002): faster-whisper large-v3-turbo, `int8_float16`, `language="id"`.

- Tanpa konteks antar-potongan: setiap potongan ditranskripsi terpisah dengan
  `condition_on_previous_text=False` dan tanpa `initial_prompt`; glosarium tidak dipakai sebagai
  prompt (hanya `hotwords` bila diisi, kandidat uji M4).
- `word_probabilities` (dari `asr.low_confidence_threshold`) menyalakan `word_timestamps` agar
  probabilitas per kata tersedia untuk `segments[].low_confidence` (kontrak 2.2).
- `batch_size` > 1 memakai `BatchedInferencePipeline` (VAD internal memecah potongan panjang
  menjadi jendela ≤ 30 detik); `batch_size` = 1 memakai `WhisperModel.transcribe` biasa.
- Model dimuat dari `download_root` (`SINORA_MODEL_DIR`); dengan `HF_HUB_OFFLINE=1` tidak ada
  unduhan saat runtime.

Modul ini hanya diimpor lewat pemuat di `engines/factory.py`, jadi mode stub/mock tidak pernah
mengimpor ctranslate2 atau numpy. Diuji di PC GPU (`tests/integration`, `@pytest.mark.gpu`).
"""

from __future__ import annotations

import importlib
from pathlib import Path
from typing import Any

from sinora_ai.engines.base import SAMPLE_RATE, AsrOutput, AsrPiece, AsrWord


class FasterWhisperEngine:
    def __init__(
        self,
        model: str,
        *,
        device: str = "cuda",
        compute_type: str = "int8_float16",
        batch_size: int = 8,
        language: str = "id",
        hotwords: str | None = None,
        word_probabilities: bool = False,
        download_root: Path | None = None,
    ) -> None:
        fw: Any = importlib.import_module("faster_whisper")
        self._np: Any = importlib.import_module("numpy")
        self.name = f"faster-whisper/{model}"
        self._model = fw.WhisperModel(
            model,
            device=device,
            compute_type=compute_type,
            download_root=str(download_root) if download_root else None,
        )
        self._batched = fw.BatchedInferencePipeline(model=self._model) if batch_size > 1 else None
        self._batch_size = batch_size
        self._language = language
        self._hotwords = hotwords
        self._word_timestamps = word_probabilities

    def transcribe(self, pcm: bytes, *, hotwords: str | None = None) -> AsrOutput:
        audio = self._np.frombuffer(pcm, dtype=self._np.int16).astype(self._np.float32) / 32768.0
        if audio.size < SAMPLE_RATE // 10:
            return AsrOutput(())
        common: dict[str, Any] = {
            "language": self._language,
            "condition_on_previous_text": False,
            "initial_prompt": None,
            "hotwords": hotwords if hotwords is not None else self._hotwords,
            "word_timestamps": self._word_timestamps,
        }
        if self._batched is not None:
            segments, _ = self._batched.transcribe(audio, batch_size=self._batch_size, **common)
        else:
            segments, _ = self._model.transcribe(audio, vad_filter=False, **common)
        return _to_output(list(segments))


def _to_output(segments: list[Any]) -> AsrOutput:
    pieces = []
    weight = 0.0
    no_speech = 0.0
    logprob = 0.0
    for s in segments:
        start, end = round(float(s.start) * 1000), round(float(s.end) * 1000)
        words = tuple(
            AsrWord(str(w.word), float(w.probability)) for w in (getattr(s, "words", None) or ())
        )
        pieces.append(AsrPiece(start, max(start, end), str(s.text), words))
        w = max(1.0, float(end - start))
        weight += w
        no_speech += w * float(getattr(s, "no_speech_prob", 0.0) or 0.0)
        logprob += w * float(getattr(s, "avg_logprob", 0.0) or 0.0)
    if not pieces:
        return AsrOutput(())
    return AsrOutput(tuple(pieces), no_speech / weight, logprob / weight)
