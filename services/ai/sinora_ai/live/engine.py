"""Mesin ASR live (R5.10, ADR-002): faster-whisper `small` `int8` untuk pratinjau.

Setiap panggilan mentranskripsi seluruh buffer ucapan yang sedang berjalan, tanpa konteks dari
ucapan sebelumnya. Model dimuat sekali per proses API (malas, saat sesi live nyata pertama) dan
dipakai bergantian oleh sesi dengan kunci di `routes_live`.
"""

from __future__ import annotations

import importlib
from pathlib import Path
from typing import Any


class FasterWhisperStreaming:
    def __init__(
        self,
        model: str = "small",
        *,
        device: str = "cuda",
        compute_type: str = "int8",
        language: str = "id",
        download_root: Path | None = None,
    ) -> None:
        fw: Any = importlib.import_module("faster_whisper")
        self._np: Any = importlib.import_module("numpy")
        self._model = fw.WhisperModel(
            model,
            device=device,
            compute_type=compute_type,
            download_root=str(download_root) if download_root else None,
        )
        self._language = language

    def transcribe(self, pcm: bytes) -> str:
        audio = self._np.frombuffer(pcm, dtype=self._np.int16).astype(self._np.float32) / 32768.0
        if audio.size == 0:
            return ""
        segments, _ = self._model.transcribe(
            audio,
            language=self._language,
            condition_on_previous_text=False,
            vad_filter=False,
            beam_size=1,
        )
        return " ".join(str(s.text).strip() for s in segments).strip()
