"""Backend pipeline tanpa Redis: enqueue diganti eksekusi inline (thread) memakai
`worker.tasks.execute` yang sama dengan worker, ffmpeg palsu (FakeMedia), dan perekam callback."""

import asyncio
import json
import os
import threading
from collections.abc import Iterator
from contextlib import contextmanager
from pathlib import Path
from typing import Any

import httpx
import pytest
from fastapi.testclient import TestClient

from sinora_ai.callback import SIGNATURE_HEADER, TIMESTAMP_HEADER, sign
from sinora_ai.jobs.store import JobStore
from sinora_ai.schemas import STAGES
from sinora_ai.worker.run import WorkerLock, horse_killed_handler, recover_orphans
from sinora_ai.worker.tasks import execute
from tests.conftest import (
    API_HEADERS,
    CALLBACK_SECRET,
    FAKE_MP3,
    CallbackRecorder,
    FakeMedia,
    app_client,
    complete,
    job_request,
    make_settings,
    make_token,
    upload_parts,
    validate_contract,
    validate_error,
    wait_for,
    wav_bytes,
)

PIPELINE = list(STAGES[:-1])


class InlineQueue:
    """Pengganti RQ: jalankan `execute` di thread (seperti proses anak worker)."""

    def __init__(self, tmp_path: Path, fake: FakeMedia, recorder: CallbackRecorder, **over: Any):
        self.settings = make_settings(tmp_path, mode="real", jobs_backend="pipeline", **over)
        self.fake = fake
        self.recorder = recorder
        self.auto = True
        self.pending: list[str] = []
        self.threads: list[threading.Thread] = []

    def __call__(self, job_id: str) -> None:
        if self.auto:
            self.run(job_id)
        else:
            self.pending.append(job_id)

    def run(self, job_id: str) -> None:
        transport = httpx.MockTransport(self.recorder.handler)
        thread = threading.Thread(
            target=lambda: asyncio.run(execute(job_id, self.settings, self.fake, transport))
        )
        thread.start()
        self.threads.append(thread)

    def join(self) -> None:
        for thread in self.threads:
            thread.join(10)


@contextmanager
def pipeline_client(
    tmp_path: Path, fake: FakeMedia | None = None, **over: Any
) -> Iterator[tuple[TestClient, InlineQueue, CallbackRecorder]]:
    recorder = CallbackRecorder()
    queue = InlineQueue(tmp_path, fake or FakeMedia(), recorder, **over)
    with app_client(
        tmp_path,
        recorder,
        command_runner=queue.fake,
        enqueue=queue,
        mode="real",
        jobs_backend="pipeline",
        **over,
    ) as client:
        try:
            yield client, queue, recorder
        finally:
            queue.join()


def _ready_upload(client: TestClient) -> str:
    upload_id = upload_parts(client, wav_bytes(), parts=1)
    assert complete(client, upload_id, 1).status_code == 200
    return upload_id


def _status(client: TestClient, job_id: str) -> dict[str, Any]:
    r = client.get(f"/v1/jobs/{job_id}", headers=API_HEADERS)
    assert r.status_code == 200, r.text
    body: dict[str, Any] = r.json()
    validate_contract(body, "ai_job_status.schema.json")
    return body


def _wait(client: TestClient, job_id: str, status: str) -> dict[str, Any]:
    wait_for(lambda: _status(client, job_id)["status"] == status, timeout=10)
    return _status(client, job_id)


def _submit(client: TestClient, title: str = "Rapat Koordinasi", **over: Any) -> str:
    r = client.post(
        "/v1/jobs", json=job_request(_ready_upload(client), title, **over), headers=API_HEADERS
    )
    assert r.status_code == 202, r.text
    job_id: str = r.json()["job_id"]
    return job_id


def _normalize_calls(fake: FakeMedia) -> int:
    return sum(1 for c in fake.calls if "pcm_s16le" in c)


def test_job_melewati_semua_tahap_dengan_checkpoint(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, queue, recorder):
        job_id = _submit(client)
        final = _wait(client, job_id, "succeeded")
        assert final["stage"] == "done"
        assert final["progress"] == 1.0
        queue.join()
        folder = tmp_path / "data" / "jobs" / job_id
        for stage in PIPELINE:
            data = json.loads((folder / f"stage_{stage}.json").read_text())
            assert data["stage"] == stage
            assert data["version"] == 1
        result = client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS).json()
        validate_contract(result, "ai_result.schema.json")
        assert result["job_id"] == job_id
        assert result["audio"]["duration_ms"] == 32974
        assert len(result["segments"]) == 2  # satu segmen stub per 30 detik
        assert [s["id"] for s in result["segments"]] == [1, 2]
        assert result["speakers"][0]["label"] == "SPK_1"
        assert result["items"][0]["id"] == "I1"
        assert result["narrative"][0]["no"] == 1
        assert not result["narrative"][0]["flagged"]
        assert set(result["timings_ms"]) == set(PIPELINE)
        assert result["models"]["stt"] == "faster-whisper/large-v3-turbo"
        for stage in ("diarize", "transcribe", "extract", "compose"):
            assert f"Tahap {stage} masih stub" in result["warnings"]
        assert "Tahap segment masih stub" not in result["warnings"]
        # clean nyata: tanpa peringatan stub, text_clean hasil aturan
        assert "Tahap clean masih stub" not in result["warnings"]
        assert all(s["text_clean"] for s in result["segments"])

    events = recorder.events()
    assert events == [("job.progress", s) for s in PIPELINE] + [("job.succeeded", "done")]
    seqs = [p["seq"] for p in recorder.payloads()]
    assert seqs == sorted(seqs) and len(set(seqs)) == len(seqs)
    for request in recorder.requests:
        ts = request.headers[TIMESTAMP_HEADER]
        assert request.headers[SIGNATURE_HEADER] == sign(ts, request.content, CALLBACK_SECRET)
        validate_contract(json.loads(request.content), "ai_job_status.schema.json")


def test_gagal_di_tengah_lalu_retry_melanjutkan_dari_checkpoint(tmp_path: Path) -> None:
    fake = FakeMedia()
    with pipeline_client(tmp_path, fake) as (client, queue, recorder):
        job_id = _submit(client, "[fail:transcribe] Rapat Uji")
        failed = _wait(client, job_id, "failed")
        assert failed["stage"] == "transcribe"
        assert failed["error"]["code"] == "STT_FAILED"
        validate_error(
            client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS), 409, "job_not_finished"
        )
        queue.join()
        folder = tmp_path / "data" / "jobs" / job_id
        assert (folder / "stage_diarize.json").exists()
        assert not (folder / "stage_transcribe.json").exists()
        normalize_mtime = (folder / "stage_normalize.json").stat().st_mtime_ns
        normalize_calls = _normalize_calls(fake)
        before = len(recorder.requests)

        r = client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS)
        assert r.status_code == 202
        assert r.json()["job_id"] == job_id
        assert r.json()["seq"] > failed["seq"]
        done = _wait(client, job_id, "succeeded")
        queue.join()
        assert done["started_at"] == failed["started_at"]
        assert (folder / "stage_normalize.json").stat().st_mtime_ns == normalize_mtime
        assert _normalize_calls(fake) == normalize_calls  # normalize tidak diulang
        resumed = [stage for _, stage in recorder.events()[before:]]
        assert resumed == [*PIPELINE[PIPELINE.index("transcribe") :], "done"]


def test_checkpoint_rusak_membuat_tahap_diulang(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, queue, _):
        job_id = _submit(client, "[fail:extract] Rapat Uji")
        _wait(client, job_id, "failed")
        queue.join()
        diarize = tmp_path / "data" / "jobs" / job_id / "stage_diarize.json"
        diarize.write_text("{rusak")
        client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS)
        _wait(client, job_id, "succeeded")
        queue.join()
        assert json.loads(diarize.read_text())["stage"] == "diarize"


@pytest.mark.parametrize(
    ("stage", "code"),
    [
        ("normalize", "AUDIO_DECODE_FAILED"),
        ("diarize", "DIARIZATION_FAILED"),
        ("compose", "LLM_UNAVAILABLE"),
        ("validate", "LLM_INVALID_OUTPUT"),
    ],
)
def test_kode_galat_per_tahap(tmp_path: Path, stage: str, code: str) -> None:
    with pipeline_client(tmp_path) as (client, _, recorder):
        job_id = _submit(client, f"[fail:{stage}] Rapat Uji")
        failed = _wait(client, job_id, "failed")
        assert (failed["stage"], failed["error"]["code"]) == (stage, code)
        wait_for(lambda: recorder.events()[-1:] == [("job.failed", stage)])


def test_normalisasi_gagal_audio_decode(tmp_path: Path) -> None:
    fake = FakeMedia()
    with pipeline_client(tmp_path, fake) as (client, _, _r):
        upload_id = _ready_upload(client)
        fake.transcode_rc = 1  # ffmpeg normalize gagal
        r = client.post("/v1/jobs", json=job_request(upload_id), headers=API_HEADERS)
        failed = _wait(client, r.json()["job_id"], "failed")
        assert failed["error"]["code"] == "AUDIO_DECODE_FAILED"


def test_unggahan_hilang_sebelum_normalize(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, queue, _):
        queue.auto = False
        job_id = _submit(client)
        upload_id = queue_request_upload(tmp_path, job_id)
        client.app.state.uploads.delete_files(upload_id)  # retensi langsung di disk
        queue.run(job_id)
        failed = _wait(client, job_id, "failed")
        assert (failed["stage"], failed["error"]["code"]) == ("normalize", "AUDIO_NOT_FOUND")


def queue_request_upload(tmp_path: Path, job_id: str) -> str:
    return JobStore(tmp_path / "data").request(job_id).sources()[0]


def test_audio_normalisasi_hilang_di_tengah(tmp_path: Path) -> None:
    with pipeline_client(tmp_path, stub_stage_seconds=0.3) as (client, _, _r):
        job_id = _submit(client)
        wav = tmp_path / "data" / "jobs" / job_id / "normalized.wav"
        wait_for(lambda: wav.exists(), timeout=10)
        wav.unlink()
        failed = _wait(client, job_id, "failed")
        assert failed["error"]["code"] == "AUDIO_NOT_FOUND"


def test_upload_belum_ready_ditolak(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, _, _r):
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        r = client.post("/v1/jobs", json=job_request(upload_id), headers=API_HEADERS)
        validate_error(r, 409, "upload_not_ready")


def test_pemutar_job_dan_retensi(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, queue, _):
        queue.auto = False
        job_id = _submit(client)
        url = f"/v1/jobs/{job_id}/playback?token={make_token(scope='playback')}"
        validate_error(client.get(url), 409, "playback_not_ready")
        upload_id = queue_request_upload(tmp_path, job_id)
        validate_error(
            client.delete(f"/v1/uploads/{upload_id}", headers=API_HEADERS), 409, "upload_in_use"
        )
        queue.run(job_id)
        _wait(client, job_id, "succeeded")
        queue.join()
        r = client.get(url)
        assert r.status_code == 200
        assert r.content == FAKE_MP3
        assert "etag" in r.headers
        folder = tmp_path / "data" / "jobs" / job_id
        assert client.delete(f"/v1/uploads/{upload_id}", headers=API_HEADERS).status_code == 204
        assert not (folder / "normalized.wav").exists()
        assert not (folder / "playback.mp3").exists()
        assert (folder / "result.json").exists()  # teks tetap
        validate_error(client.get(url), 409, "upload_deleted")
        assert client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS).status_code == 200


def test_idempotency_key_tahan_restart(tmp_path: Path) -> None:
    headers = {**API_HEADERS, "Idempotency-Key": "rapat-1-rekaman-1"}
    with pipeline_client(tmp_path) as (client, queue, _):
        queue.auto = False
        body = job_request(_ready_upload(client))
        first = client.post("/v1/jobs", json=body, headers=headers)
        assert first.status_code == 202
    with pipeline_client(tmp_path) as (client, queue, _):
        queue.auto = False
        again = client.post("/v1/jobs", json=body, headers=headers)
        assert again.status_code == 200
        assert again.json() == {"job_id": first.json()["job_id"], "status": "queued"}
        changed = dict(body, callback_url="http://web.test/lain")
        validate_error(
            client.post("/v1/jobs", json=changed, headers=headers), 409, "idempotency_conflict"
        )
        assert queue.pending == []


def test_antrean_gagal_menandai_job_gagal(tmp_path: Path) -> None:
    def broken(job_id: str) -> None:
        raise ConnectionError("redis mati")

    recorder = CallbackRecorder()
    with app_client(
        tmp_path,
        recorder,
        command_runner=FakeMedia(),
        enqueue=broken,
        mode="real",
        jobs_backend="pipeline",
    ) as client:
        r = client.post("/v1/jobs", json=job_request(_ready_upload(client)), headers=API_HEADERS)
        validate_error(r, 500, "internal")
        (job,) = JobStore(tmp_path / "data").all()
        assert job.status == "failed"
        assert job.error is not None and job.error["code"] == "INTERNAL"


def test_status_dibaca_dari_job_json(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, queue, _):
        queue.auto = False
        job_id = _submit(client)
        status = _status(client, job_id)
        assert (status["status"], status["stage"], status["seq"]) == ("queued", "normalize", 1)
    validate_error(client_status_missing(tmp_path), 404, "job_not_found")


def client_status_missing(tmp_path: Path) -> httpx.Response:
    with pipeline_client(tmp_path) as (client, _, _r):
        return client.get("/v1/jobs/job_0000000000000000", headers=API_HEADERS)


def test_hasil_mode_pipeline_tanpa_peringatan_hasil_contoh(tmp_path: Path) -> None:
    from sinora_ai.api.main import SAMPLE_RESULT_WARNING

    with pipeline_client(tmp_path) as (client, _queue, _):
        job_id = _submit(client)
        _wait(client, job_id, "succeeded")
        result = client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS).json()
        assert SAMPLE_RESULT_WARNING not in result["warnings"]
        assert client.get("/v1/health").json()["device"] == "cuda"


# ---------- worker: job yatim, proses mati, kunci ----------


def _running_job(tmp_path: Path, client: TestClient, queue: InlineQueue) -> str:
    queue.auto = False
    job_id = _submit(client)
    store = JobStore(tmp_path / "data")
    state = store.load(job_id)
    state.status = "running"
    state.stage = "transcribe"
    store.save(state)
    return job_id


def test_job_yatim_ditandai_gagal_saat_worker_start(tmp_path: Path) -> None:
    with pipeline_client(tmp_path) as (client, queue, _):
        job_id = _running_job(tmp_path, client, queue)
        settings = make_settings(tmp_path, callback_retries=0)
        assert recover_orphans(settings) == [job_id]
        failed = _status(client, job_id)
        assert (failed["status"], failed["error"]["code"]) == ("failed", "INTERNAL")
        assert "retry" in failed["error"]["message"]
        assert recover_orphans(settings) == []
        client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS)
        queue.run(job_id)
        assert _wait(client, job_id, "succeeded")["stage"] == "done"


def test_proses_job_mati_ditandai_gagal(tmp_path: Path) -> None:
    class RqJob:
        args = ()

    with pipeline_client(tmp_path) as (client, queue, _):
        job_id = _running_job(tmp_path, client, queue)
        RqJob.args = (job_id,)
        handler = horse_killed_handler(make_settings(tmp_path, callback_retries=0))
        handler(RqJob(), 123, -9, None)
        failed = _status(client, job_id)
        assert failed["status"] == "failed"
        assert "-9" in failed["error"]["message"]


class FakeRedis:
    def __init__(self) -> None:
        self.data: dict[str, str] = {}

    def set(self, key: str, value: str, nx: bool = False, ex: int | None = None) -> bool:
        if nx and key in self.data:
            return False
        self.data[key] = value
        return True

    def get(self, key: str) -> str | None:
        return self.data.get(key)

    def expire(self, key: str, ttl: int) -> None:
        return None

    def delete(self, key: str) -> None:
        self.data.pop(key, None)


def test_kunci_satu_worker() -> None:
    redis = FakeRedis()
    first = WorkerLock(redis, 30)
    assert first.acquire()
    second = WorkerLock(redis, 30)
    assert not second.acquire()  # proses hidup (dirinya sendiri) memegang kunci
    first.release()
    assert second.acquire()
    second.release()


def test_kunci_milik_proses_mati_diambil_alih() -> None:
    import socket

    redis = FakeRedis()
    redis.data["sinora:worker:lock"] = f"{socket.gethostname()}:{2**22 + os.getpid()}"
    lock = WorkerLock(redis, 30)
    assert lock.acquire()
    assert redis.data["sinora:worker:lock"] == lock.value
