import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "scripts"))

import download_public
import manifest


def rec(**overrides):
    base = {
        "id": "dpr_a",
        "source": "dpr",
        "split": "dev",
        "url": "https://example.test/a",
        "clip": {"start": "01:00", "end": "11:00"},
        "permission": "rapat terbuka",
        "commit_annotations": True,
    }
    base.update(overrides)
    return base


def test_manifest_repo_valid():
    assert manifest.load()


def test_rekaman_valid_tanpa_galat():
    assert manifest.validate({"recordings": [rec()]}) == []


@pytest.mark.parametrize(
    ("overrides", "pesan"),
    [
        ({"id": "Salah-ID"}, "id wajib"),
        ({"source": "youtube"}, "source harus"),
        ({"split": "latih"}, "split harus"),
        ({"permission": ""}, "permission"),
        ({"url": None}, "url wajib"),
        ({"source": "brida", "url": None}, "tidak boleh di-commit"),
        ({"clip": {"start": "10:00", "end": "05:00"}}, "sebelum clip.end"),
        ({"clip": {"start": "1 menit", "end": "05:00"}}, "clip tidak valid"),
    ],
)
def test_galat_validasi(overrides, pesan):
    errors = manifest.validate({"recordings": [rec(**overrides)]})
    assert any(pesan in e for e in errors), errors


def test_id_ganda():
    errors = manifest.validate({"recordings": [rec(), rec()]})
    assert any("id ganda" in e for e in errors)


def test_parse_time():
    assert manifest.parse_time("01:30") == 90
    assert manifest.parse_time("1:02:03") == 3723


def test_plan_hanya_sumber_publik_dan_ffmpeg_memotong():
    steps = download_public.plan([rec(), rec(id="sim1", source="simulasi", url=None, clip=None)])
    assert [s["id"] for s in steps] == ["dpr_a"]
    args = download_public.ffmpeg_args(steps[0])
    assert args[args.index("-ss") + 1] == "60" and args[args.index("-to") + 1] == "660"
    assert ["-ac", "1", "-ar", "16000"] == args[args.index("-ac") : args.index("-ar") + 2]


def test_plan_tanpa_clip_tidak_memotong():
    steps = download_public.plan([rec(clip=None)])
    assert "-ss" not in download_public.ffmpeg_args(steps[0])
