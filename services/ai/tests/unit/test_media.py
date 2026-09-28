import asyncio
import sys
import time
from pathlib import Path

import pytest

from sinora_ai.uploads.media import CommandTimeout, Media, MediaError, SubprocessRunner
from tests.conftest import FakeMedia


def _media(fake: FakeMedia, probe_concurrency: int = 2) -> Media:
    return Media(
        fake,
        ffmpeg="ffmpeg",
        ffprobe="ffprobe",
        probe_concurrency=probe_concurrency,
        transcode_concurrency=1,
        probe_timeout=5,
        transcode_timeout=5,
    )


def _probe(fake: FakeMedia) -> int:
    return asyncio.run(_media(fake).probe_duration_ms(Path("/data/uploads/upl_x/original.bin")))


def _probe_error(fake: FakeMedia) -> MediaError:
    with pytest.raises(MediaError) as exc:
        _probe(fake)
    assert exc.value.code == "audio_decode_failed"
    return exc.value


def test_probe_sukses_dan_argv() -> None:
    fake = FakeMedia()
    assert _probe(fake) == 32974
    argv = fake.calls[0]
    assert argv[0] == "ffprobe"
    assert argv[-1] == "/data/uploads/upl_x/original.bin"
    assert "-show_streams" in argv


@pytest.mark.parametrize(
    "format_name", ["mp3", "wav", "ogg", "matroska,webm", "mov,mp4,m4a,3gp,3g2,mj2", "flac"]
)
def test_format_didukung(format_name: str) -> None:
    fake = FakeMedia()
    assert fake.probe is not None
    fake.probe["format"]["format_name"] = format_name
    assert _probe(fake) == 32974


def test_probe_gagal() -> None:
    assert "tidak dapat dibaca" in _probe_error(FakeMedia(probe_rc=1)).message


def test_probe_json_rusak() -> None:
    _probe_error(FakeMedia(probe_stdout=b"{bukan json"))


def test_format_tidak_didukung() -> None:
    fake = FakeMedia(
        probe={"format": {"format_name": "png_pipe"}, "streams": [{"codec_type": "video"}]}
    )
    assert "Format tidak didukung (png_pipe)" in _probe_error(fake).message


def test_tanpa_stream_audio() -> None:
    fake = FakeMedia(
        probe={
            "format": {"format_name": "matroska,webm", "duration": "3.0"},
            "streams": [{"codec_type": "video"}],
        }
    )
    assert "tidak berisi audio" in _probe_error(fake).message


def test_durasi_kosong_diukur_ulang() -> None:
    fake = FakeMedia(
        probe={"format": {"format_name": "matroska,webm"}, "streams": [{"codec_type": "audio"}]}
    )
    assert _probe(fake) == 5000
    assert [FakeMedia.kind(c) for c in fake.calls] == ["probe", "measure"]
    assert fake.calls[1][:2] == ["ffmpeg", "-nostdin"]


def test_durasi_dari_stream_audio() -> None:
    fake = FakeMedia(
        probe={
            "format": {"format_name": "ogg", "duration": "N/A"},
            "streams": [{"codec_type": "audio", "duration": "12.5"}],
        }
    )
    assert _probe(fake) == 12500


def test_pengukuran_gagal() -> None:
    fake = FakeMedia(
        probe={"format": {"format_name": "matroska,webm"}, "streams": [{"codec_type": "audio"}]},
        measure_rc=1,
    )
    _probe_error(fake)


def test_probe_timeout() -> None:
    assert "batas waktu" in _probe_error(FakeMedia(timeout_for={"probe"})).message


def test_transcode_gagal(tmp_path: Path) -> None:
    media = _media(FakeMedia(transcode_rc=1))
    with pytest.raises(MediaError) as exc:
        asyncio.run(media.transcode_mp3(tmp_path / "in.bin", tmp_path / "out.mp3"))
    assert exc.value.code == "internal"


def test_transcode_argv(tmp_path: Path) -> None:
    fake = FakeMedia()
    asyncio.run(_media(fake).transcode_mp3(tmp_path / "in.bin", tmp_path / "out.mp3"))
    argv = fake.calls[0]
    for flag in (["-ac", "1"], ["-c:a", "libmp3lame"], ["-b:a", "64k"]):
        i = argv.index(flag[0])
        assert argv[i : i + 2] == flag
    assert (tmp_path / "out.mp3").stat().st_size > 0


def test_batas_konkurensi_probe() -> None:
    fake = FakeMedia(delay=0.05)
    media = _media(fake, probe_concurrency=2)

    async def run() -> None:
        await asyncio.gather(*(media.probe_duration_ms(Path(f"/x/{i}")) for i in range(5)))

    asyncio.run(run())
    assert fake.max_active == 2
    assert len(fake.calls) == 5


def test_subprocess_runner_asli() -> None:
    result = asyncio.run(SubprocessRunner().run([sys.executable, "-c", "print('ok')"], 10))
    assert result.returncode == 0
    assert result.stdout.strip() == b"ok"


def test_subprocess_runner_tanpa_shell() -> None:
    # Argumen berisi karakter shell diteruskan apa adanya, tidak ditafsirkan.
    code = "import sys; print(sys.argv[1])"
    arg = "a; echo DISUSUPI $(id)"
    result = asyncio.run(SubprocessRunner().run([sys.executable, "-c", code, arg], 10))
    assert result.stdout.decode().strip() == arg


def test_subprocess_runner_timeout_membunuh_proses() -> None:
    start = time.monotonic()
    with pytest.raises(CommandTimeout):
        asyncio.run(
            SubprocessRunner().run([sys.executable, "-c", "import time; time.sleep(30)"], 0.3)
        )
    assert time.monotonic() - start < 5


@pytest.mark.parametrize(
    ("size", "calls", "expected"),
    [("300000", ["probe", "measure"], 5000),  # terpotong: ±670 bps menurut header → diukur
     ("46823519", ["probe"], 3584041)],  # rekaman utuh ±104 kbps → header dipercaya
)  # fmt: skip
def test_durasi_header_tidak_masuk_akal_diukur_ulang(
    size: str, calls: list[str], expected: int
) -> None:
    fake = FakeMedia(
        probe={
            "format": {"format_name": "matroska,webm", "duration": "3584.041", "size": size},
            "streams": [{"codec_type": "audio"}],
        }
    )
    assert _probe(fake) == expected
    assert [FakeMedia.kind(c) for c in fake.calls] == calls
