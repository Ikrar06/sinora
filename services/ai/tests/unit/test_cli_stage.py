from __future__ import annotations

import json
from pathlib import Path

import pytest

from sinora_ai import cli
from sinora_ai.jobs.store import JobStore
from sinora_ai.pipeline import stages
from sinora_ai.schemas import AiJobRequest
from sinora_ai.textproc.turns import Turn
from tests.conftest import job_request

SEGS = [
    {"id": 1, "start_ms": 0, "end_ms": 20_000, "speaker": "SPK_1",
     "text_raw": "baik rapat ini saya buka", "text_clean": "Baik, rapat ini saya buka."},
    {"id": 2, "start_ms": 20_000, "end_ms": 40_000, "speaker": "SPK_2",
     "text_raw": "iye berkas sudah masuk", "text_clean": "Iye, berkas sudah masuk."},
]  # fmt: skip


@pytest.fixture(autouse=True)
def _stub_engines(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("SINORA_AI_REAL_ENGINES", raising=False)


def work_dir(tmp_path: Path, upto: str = "segment") -> tuple[Path, str]:
    work = tmp_path / "hasil.json.work"
    store = JobStore(work)
    state = store.create(AiJobRequest.model_validate(job_request("upl_cli")))
    turns = [Turn(s["start_ms"], s["end_ms"], s["speaker"]) for s in SEGS]
    outputs = {
        "normalize": {"duration_ms": 40_000},
        "diarize": stages._diarize_output(turns, []),
        "transcribe": {"segments": SEGS},
        "clean": {"segments": SEGS},
        "segment": {"topics": [{"id": "T1", "title": "T", "start_ms": 0, "end_ms": 40_000,
                                "source": "agenda"}]},
    }  # fmt: skip
    for name, output in outputs.items():
        store.write_checkpoint(state.job_id, name, output, 1)
        if name == upto:
            break
    return work, state.job_id


def test_stage_dari_work_dir_dan_hapus_checkpoint_sesudahnya(tmp_path: Path) -> None:
    work, job_id = work_dir(tmp_path)
    store = JobStore(work)
    store.write_checkpoint(job_id, "compose", {"narrative": []}, 1)  # basi
    out = tmp_path / "extract.json"
    assert cli.main(["stage", "extract", "--work-dir", str(work), "--out", str(out)]) == 0
    data = json.loads(out.read_text(encoding="utf-8"))
    assert data["items"][0]["id"] == "I1"  # stub extract tanpa LLM nyata
    assert store.read_checkpoint(job_id, "extract") is not None
    assert store.read_checkpoint(job_id, "compose") is None


def test_stage_dari_input_checkpoint(tmp_path: Path) -> None:
    work, job_id = work_dir(tmp_path)
    source = JobStore(work).checkpoint_path(job_id, "segment")
    out = tmp_path / "diarize.json"
    assert cli.main(["stage", "segment", "--input", str(source), "--out", str(out)]) == 0
    topics = json.loads(out.read_text(encoding="utf-8"))["topics"]
    assert topics[0]["id"] == "T1"


def test_stage_tanpa_checkpoint_sebelumnya(
    tmp_path: Path, capsys: pytest.CaptureFixture[str]
) -> None:
    work, _ = work_dir(tmp_path, upto="transcribe")
    out = tmp_path / "x.json"
    assert cli.main(["stage", "extract", "--work-dir", str(work), "--out", str(out)]) == 1
    assert "Checkpoint tahap clean belum ada" in capsys.readouterr().err
    assert not out.exists()


def test_stage_argumen_salah(tmp_path: Path, capsys: pytest.CaptureFixture[str]) -> None:
    out = str(tmp_path / "x.json")
    assert cli.main(["stage", "normalize", "--work-dir", str(tmp_path), "--out", out]) == 2
    assert cli.main(["stage", "extract", "--out", out]) == 2
    assert cli.main(["stage", "extract", "--work-dir", str(tmp_path / "kosong"), "--out", out]) == 2
    assert "tidak ada" in capsys.readouterr().err
    work, _ = work_dir(tmp_path / "a")
    JobStore(work).create(AiJobRequest.model_validate(job_request("upl_dua")))
    assert cli.main(["stage", "extract", "--work-dir", str(work), "--out", out]) == 2
    assert (
        cli.main(
            ["stage", "extract", "--work-dir", str(work), "--job", "job_tidak_ada", "--out", out]
        )
        == 2
    )
