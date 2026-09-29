"""ffprobe dan ffmpeg lewat subprocess asinkron (tanpa shell, argumen list, dengan timeout)."""

from __future__ import annotations

import asyncio
import json
import logging
from collections.abc import Sequence
from dataclasses import dataclass
from pathlib import Path
from typing import Any, Literal, Protocol

log = logging.getLogger(__name__)

# Token format_name ffprobe untuk format KF-06 (MP3, M4A, WAV, OGG, WEBM, MP4)
# dan rekaman HP/browser.
ALLOWED_FORMAT_TOKENS = frozenset(
    {"mp3", "wav", "ogg", "webm", "matroska", "mp4", "m4a", "mov", "3gp", "flac", "aac"}
)
PLAYBACK_BITRATE = "64k"
# Bitrate rata-rata (ukuran berkas / durasi header) di bawah ini tidak masuk akal untuk audio
# ucapan (codec ucapan terendah, AMR-NB, 4,75 kbps): header berbohong, misalnya berkas terpotong
# yang tetap membawa durasi asli. Durasi lalu diukur dengan dekode penuh.
MIN_PLAUSIBLE_BPS = 3000


@dataclass(frozen=True)
class CommandResult:
    returncode: int
    stdout: bytes
    stderr: bytes


class CommandRunner(Protocol):
    async def run(self, argv: Sequence[str], timeout: float) -> CommandResult: ...


ErrorCode = Literal["audio_decode_failed", "internal"]


class MediaError(Exception):
    def __init__(self, code: ErrorCode, message: str) -> None:
        super().__init__(message)
        self.code = code
        self.message = message


class CommandTimeout(Exception):
    pass


class SubprocessRunner:
    async def run(self, argv: Sequence[str], timeout: float) -> CommandResult:
        proc = await asyncio.create_subprocess_exec(
            *argv,
            stdin=asyncio.subprocess.DEVNULL,
            stdout=asyncio.subprocess.PIPE,
            stderr=asyncio.subprocess.PIPE,
        )
        try:
            stdout, stderr = await asyncio.wait_for(proc.communicate(), timeout)
        except TimeoutError as exc:
            proc.kill()
            await proc.wait()
            raise CommandTimeout(f"{argv[0]} melewati batas {timeout:g} detik") from exc
        except asyncio.CancelledError:
            proc.kill()
            await proc.wait()
            raise
        return CommandResult(proc.returncode or 0, stdout, stderr)


def _seconds(value: Any) -> float | None:
    try:
        seconds = float(value)
    except (TypeError, ValueError):
        return None
    return seconds if seconds > 0 else None


class Media:
    def __init__(
        self,
        runner: CommandRunner,
        ffmpeg: str,
        ffprobe: str,
        probe_concurrency: int,
        transcode_concurrency: int,
        probe_timeout: float,
        transcode_timeout: float,
    ) -> None:
        self._runner = runner
        self._ffmpeg = ffmpeg
        self._ffprobe = ffprobe
        self._probe_sem = asyncio.Semaphore(probe_concurrency)
        self._transcode_sem = asyncio.Semaphore(transcode_concurrency)
        self._probe_timeout = probe_timeout
        self._transcode_timeout = transcode_timeout

    async def _run(
        self, sem: asyncio.Semaphore, argv: list[str], timeout: float, code: ErrorCode
    ) -> CommandResult:
        async with sem:
            try:
                result = await self._runner.run(argv, timeout)
            except CommandTimeout as exc:
                raise MediaError(code, f"Pemrosesan audio melewati batas waktu: {exc}") from exc
        if result.returncode != 0:
            log.warning("%s gagal (%s): %s", argv[0], result.returncode, result.stderr[-500:])
        return result

    async def probe_duration_ms(self, path: Path) -> int:
        """Pastikan berkas berisi audio berformat yang didukung dan kembalikan durasinya."""
        argv = [
            self._ffprobe, "-v", "error", "-print_format", "json",
            "-show_format", "-show_streams", str(path),
        ]  # fmt: skip
        result = await self._run(self._probe_sem, argv, self._probe_timeout, "audio_decode_failed")
        if result.returncode != 0:
            raise MediaError("audio_decode_failed", "Berkas tidak dapat dibaca sebagai audio.")
        try:
            info = json.loads(result.stdout or b"{}")
        except ValueError as exc:
            raise MediaError("audio_decode_failed", "Keluaran ffprobe tidak terbaca.") from exc
        fmt = info.get("format") or {}
        format_name = str(fmt.get("format_name", ""))
        if not ALLOWED_FORMAT_TOKENS.intersection(format_name.split(",")):
            raise MediaError(
                "audio_decode_failed",
                f"Format tidak didukung ({format_name or 'tidak dikenal'}). "
                "Gunakan MP3, M4A, WAV, OGG, WEBM, atau MP4.",
            )
        audio = [s for s in info.get("streams") or [] if s.get("codec_type") == "audio"]
        if not audio:
            raise MediaError("audio_decode_failed", "Berkas tidak berisi audio.")
        seconds = _seconds(fmt.get("duration")) or _seconds(audio[0].get("duration"))
        size = _seconds(fmt.get("size"))
        if seconds is not None and size and size * 8 / seconds < MIN_PLAUSIBLE_BPS:
            log.warning(
                "durasi header %.0f detik tidak sesuai ukuran %d byte; diukur ulang", seconds, size
            )
            seconds = None
        if seconds is None:
            seconds = await self._measure_seconds(path)
        return round(seconds * 1000)

    async def _measure_seconds(self, path: Path) -> float:
        """Durasi dengan mendekode seluruh audio (WebM MediaRecorder sering tanpa durasi)."""
        argv = [
            self._ffmpeg, "-nostdin", "-v", "error", "-i", str(path),
            "-map", "0:a:0", "-f", "null", "-progress", "pipe:1", "-",
        ]  # fmt: skip
        result = await self._run(
            self._probe_sem, argv, self._transcode_timeout, "audio_decode_failed"
        )
        if result.returncode != 0:
            raise MediaError("audio_decode_failed", "Audio tidak dapat didekode.")
        last: float | None = None
        for line in result.stdout.decode(errors="replace").splitlines():
            key, _, value = line.partition("=")
            if key == "out_time_us" and value.strip().isdigit():
                last = int(value) / 1_000_000
        if not last:
            raise MediaError("audio_decode_failed", "Durasi audio tidak dapat ditentukan.")
        return last

    async def normalize_wav(self, sources: list[Path], dst: Path) -> None:
        """Tahap normalize (R5.1): WAV PCM 16-bit 16 kHz mono dengan loudnorm. Beberapa sumber
        (kontrak 2.1 `upload_ids`) digabung berurutan lewat dekode sebelum loudnorm."""
        argv = [self._ffmpeg, "-nostdin", "-v", "error", "-y"]
        for src in sources:
            argv += ["-i", str(src)]
        if len(sources) == 1:
            argv += ["-map", "0:a:0", "-af", "loudnorm"]
        else:
            streams = "".join(f"[{i}:a:0]" for i in range(len(sources)))
            graph = f"{streams}concat=n={len(sources)}:v=0:a=1,loudnorm[a]"
            argv += ["-filter_complex", graph, "-map", "[a]"]
        argv += ["-vn", "-ac", "1", "-ar", "16000", "-c:a", "pcm_s16le", "-f", "wav", str(dst)]
        result = await self._run(self._transcode_sem, argv, self._transcode_timeout, "internal")
        if result.returncode != 0 or not dst.exists() or dst.stat().st_size == 0:
            raise MediaError("audio_decode_failed", "Normalisasi audio gagal.")

    async def concat_mp3(self, sources: list[Path], dst: Path) -> None:
        """Gabungkan beberapa berkas audio berurutan lewat dekode (filter concat, bukan sambung
        byte) menjadi MP3 64 kbps mono. Dipakai pemutar job multi-unggahan (kontrak 2.1)."""
        argv = [self._ffmpeg, "-nostdin", "-v", "error", "-y"]
        for src in sources:
            argv += ["-i", str(src)]
        streams = "".join(f"[{i}:a:0]" for i in range(len(sources)))
        argv += [
            "-filter_complex", f"{streams}concat=n={len(sources)}:v=0:a=1[a]",
            "-map", "[a]", "-ac", "1", "-c:a", "libmp3lame", "-b:a", PLAYBACK_BITRATE,
            "-f", "mp3", str(dst),
        ]  # fmt: skip
        result = await self._run(self._transcode_sem, argv, self._transcode_timeout, "internal")
        if result.returncode != 0 or not dst.exists() or dst.stat().st_size == 0:
            raise MediaError("internal", "Penggabungan audio pemutar gagal.")

    async def transcode_mp3(self, src: Path, dst: Path) -> None:
        """MP3 64 kbps mono untuk pemutar (R5.0)."""
        argv = [
            self._ffmpeg, "-nostdin", "-v", "error", "-y", "-i", str(src),
            "-map", "0:a:0", "-vn", "-ac", "1", "-c:a", "libmp3lame", "-b:a", PLAYBACK_BITRATE,
            "-f", "mp3", str(dst),
        ]  # fmt: skip
        result = await self._run(self._transcode_sem, argv, self._transcode_timeout, "internal")
        if result.returncode != 0 or not dst.exists() or dst.stat().st_size == 0:
            raise MediaError("internal", "Konversi audio pemutar gagal.")
