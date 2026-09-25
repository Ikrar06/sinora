"""Pengganti ffprobe di mode mock: durasi dari header WAV, selain itu nilai tetap."""

from __future__ import annotations

import wave
from pathlib import Path

# Sama dengan audio.duration_ms di contracts/fixtures/ai_result.example.json (17 menit).
FALLBACK_DURATION_MS = 1_020_000


def probe_duration_ms(path: Path) -> int:
    try:
        with wave.open(str(path), "rb") as wav:
            rate = wav.getframerate()
            if rate <= 0:
                return FALLBACK_DURATION_MS
            return round(wav.getnframes() * 1000 / rate)
    except (wave.Error, EOFError, OSError):
        return FALLBACK_DURATION_MS
