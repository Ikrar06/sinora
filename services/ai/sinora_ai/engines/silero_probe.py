"""`SpeechProbe` Silero VAD (ADR-002): gerbang hening/derau sebelum ASR.

Kedua mesin ASR berhalusinasi pada hening ("Terima kasih.", kalimat utuh), jadi potongan dengan
proporsi ucapan di bawah `vad.min_speech_ratio` tidak dikirim ke ASR. Diimpor malas lewat
`engines/factory.py`; berjalan di CPU.
"""

from __future__ import annotations

import importlib
from typing import Any

from sinora_ai.engines.base import SAMPLE_RATE


class SileroProbe:
    def __init__(self) -> None:
        self._torch: Any = importlib.import_module("torch")
        self._np: Any = importlib.import_module("numpy")
        silero: Any = importlib.import_module("silero_vad")
        self._model = silero.load_silero_vad()
        self._timestamps = silero.get_speech_timestamps

    def speech_ratio(self, pcm: bytes) -> float:
        samples = self._np.frombuffer(pcm, dtype=self._np.int16)
        if samples.size == 0:
            return 0.0
        audio = self._torch.from_numpy(samples.astype(self._np.float32) / 32768.0)
        spans = self._timestamps(audio, self._model, sampling_rate=SAMPLE_RATE)
        speech = sum(int(s["end"]) - int(s["start"]) for s in spans)
        return min(1.0, float(speech) / float(samples.size))
