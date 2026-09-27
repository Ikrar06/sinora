"""`Diarizer` default (ADR-002): pyannote `speaker-diarization-community-1`.

- Token Hugging Face hanya untuk unduhan pertama (di luar repo, `hf auth login`); setelah itu
  `HF_HUB_OFFLINE=1`.
- Audio dibaca sendiri dari `normalized.wav` (PCM 16 kHz mono) lalu diberikan sebagai tensor,
  sehingga tidak bergantung pada dekoder audio torchaudio/torchcodec.
- Memakai keluaran eksklusif (tanpa tumpang tindih) bila pipeline menyediakannya (R5.2).

Diimpor malas lewat `engines/factory.py`; diuji di PC GPU (`@pytest.mark.gpu`).
"""

from __future__ import annotations

import importlib
import wave
from pathlib import Path
from typing import Any

from sinora_ai.engines.base import SAMPLE_RATE
from sinora_ai.textproc.turns import Turn


class PyannoteDiarizer:
    def __init__(self, pipeline: str, *, device: str = "cuda") -> None:
        self._torch: Any = importlib.import_module("torch")
        self._np: Any = importlib.import_module("numpy")
        audio: Any = importlib.import_module("pyannote.audio")
        self.name = pipeline
        self._pipeline = audio.Pipeline.from_pretrained(pipeline)
        if self._pipeline is None:
            raise RuntimeError(
                f"Pipeline {pipeline} tidak dapat dimuat; pastikan model sudah diunduh dan "
                "syaratnya diterima di Hugging Face"
            )
        self._pipeline.to(self._torch.device(device))

    def diarize(self, wav: Path, min_speakers: int | None, max_speakers: int | None) -> list[Turn]:
        with wave.open(str(wav), "rb") as w:
            frames = w.readframes(w.getnframes())
        samples = self._np.frombuffer(frames, dtype=self._np.int16).astype(self._np.float32)
        waveform = self._torch.from_numpy(samples / 32768.0).unsqueeze(0)
        kwargs: dict[str, Any] = {}
        if min_speakers is not None:
            kwargs["min_speakers"] = min_speakers
        if max_speakers is not None:
            kwargs["max_speakers"] = max_speakers
        output = self._pipeline({"waveform": waveform, "sample_rate": SAMPLE_RATE}, **kwargs)
        return annotation_turns(output)


def annotation_turns(output: Any) -> list[Turn]:
    """Keluaran pyannote (3.x `Annotation` atau 4.x `DiarizeOutput`) → daftar `Turn`."""
    annotation = output
    for attr in ("exclusive_speaker_diarization", "speaker_diarization"):
        value = getattr(output, attr, None)
        if value is not None:  # Annotation kosong bernilai False, jadi jangan pakai `or`
            annotation = value
            break
    turns = []
    for segment, _track, label in annotation.itertracks(yield_label=True):
        start, end = round(float(segment.start) * 1000), round(float(segment.end) * 1000)
        if end > start:
            turns.append(Turn(start, end, str(label)))
    return sorted(turns, key=lambda t: (t.start_ms, t.end_ms))
