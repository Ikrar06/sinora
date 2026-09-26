"""Mode real dengan ffmpeg palsu: complete, playback latar, persistensi, pembersihan, keamanan."""

import asyncio
import hashlib
import os
import threading
import time
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient

from sinora_ai.api.main import SAMPLE_RESULT_WARNING
from sinora_ai.schemas import UploadCreateRequest
from sinora_ai.uploads.cleanup import purge_stale
from sinora_ai.uploads.store import UploadStore
from tests.conftest import (
    FAKE_MP3,
    MEETING,
    SECRET_HEADERS,
    CallbackRecorder,
    FakeMedia,
    app_client,
    bearer,
    complete,
    job_request,
    make_token,
    playback_url,
    upload_parts,
    upload_status,
    validate_contract,
    validate_error,
    wait_for,
    wav_bytes,
)


def _real(tmp_path: Path, fake: FakeMedia, **over: Any) -> Any:
    return app_client(tmp_path, CallbackRecorder(), command_runner=fake, mode="real", **over)


def _wait_playback(client: TestClient, upload_id: str) -> dict[str, Any]:
    wait_for(lambda: upload_status(client, upload_id)["playback_ready"])
    return upload_status(client, upload_id)


def test_complete_real_lalu_playback_mp3(tmp_path: Path) -> None:
    gate = threading.Event()
    fake = FakeMedia(gate=gate)
    data = wav_bytes(seconds=2)
    with _real(tmp_path, fake) as client:
        upload_id = upload_parts(client, data, parts=2)
        r = complete(client, upload_id, 2)
        assert r.status_code == 200, r.text
        body = r.json()
        validate_contract(body, "upload_status.schema.json")
        assert body["status"] == "ready"
        assert body["duration_ms"] == 32974  # dari ffprobe (palsu), bukan header WAV
        assert body["sha256"] == hashlib.sha256(data).hexdigest()
        assert body["playback_ready"] is False
        validate_error(client.get(playback_url(upload_id)), 409, "playback_not_ready")

        gate.set()
        _wait_playback(client, upload_id)
        full = client.get(playback_url(upload_id))
        assert full.status_code == 200
        assert full.content == FAKE_MP3
        assert full.headers["content-type"] == "audio/mpeg"
        assert full.headers["etag"] == f'"{hashlib.sha256(FAKE_MP3).hexdigest()}"'
        assert "last-modified" in full.headers
        part = client.get(playback_url(upload_id), headers={"Range": "bytes=3-9"})
        assert part.status_code == 206
        assert part.content == FAKE_MP3[3:10]
    kinds = [FakeMedia.kind(c) for c in fake.calls]
    assert kinds == ["probe", "transcode"]
    assert not (tmp_path / "data" / "uploads" / upload_id / "parts").exists()


def test_etag_304_dan_if_range(tmp_path: Path) -> None:
    with _real(tmp_path, FakeMedia()) as client:
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        complete(client, upload_id, 1)
        _wait_playback(client, upload_id)
        first = client.get(playback_url(upload_id))
        etag, modified = first.headers["etag"], first.headers["last-modified"]

        cached = client.get(playback_url(upload_id), headers={"If-None-Match": etag})
        assert cached.status_code == 304
        assert cached.content == b""
        assert cached.headers["etag"] == etag

        for validator in (etag, modified):
            ok = client.get(
                playback_url(upload_id), headers={"Range": "bytes=0-3", "If-Range": validator}
            )
            assert ok.status_code == 206
        stale = client.get(
            playback_url(upload_id), headers={"Range": "bytes=0-3", "If-Range": '"lama"'}
        )
        assert stale.status_code == 200
        assert stale.content == FAKE_MP3


def test_etag_di_mode_mock(client: TestClient) -> None:
    data = wav_bytes()
    upload_id = upload_parts(client, data, parts=1)
    complete(client, upload_id, 1)
    r = client.get(playback_url(upload_id))
    assert r.headers["etag"] == f'"{hashlib.sha256(data).hexdigest()}"'


@pytest.mark.parametrize(
    ("fake", "code", "fragment"),
    [
        (FakeMedia(probe_rc=1), "audio_decode_failed", "tidak dapat dibaca"),
        (FakeMedia(timeout_for={"probe"}), "audio_decode_failed", "batas waktu"),
        (
            FakeMedia(probe={"format": {"format_name": "png_pipe"}, "streams": []}),
            "audio_decode_failed",
            "Format tidak didukung",
        ),
        (
            FakeMedia(
                probe={
                    "format": {"format_name": "wav", "duration": "14400.5"},
                    "streams": [{"codec_type": "audio"}],
                }
            ),
            "audio_too_long",
            "4 jam",
        ),
    ],
    ids=["probe-gagal", "probe-timeout", "format-tidak-didukung", "lebih-4-jam"],
)
def test_complete_ditolak(tmp_path: Path, fake: FakeMedia, code: str, fragment: str) -> None:
    with _real(tmp_path, fake) as client:
        upload_id = upload_parts(client, wav_bytes(), parts=2)
        r = complete(client, upload_id, 2)
        validate_error(r, 422, code)
        assert fragment in r.json()["error"]["message"]
        status = upload_status(client, upload_id)
        assert status["status"] == "failed"
        assert status["error"]["code"] == code
        assert status["received_parts"] == [1, 2]
        again = complete(client, upload_id, 2)
        validate_error(again, 409, "upload_completed")
        validate_error(client.get(playback_url(upload_id)), 409, "playback_not_ready")
    assert not any(FakeMedia.kind(c) == "transcode" for c in fake.calls)


@pytest.mark.parametrize("fake", [FakeMedia(transcode_rc=1), FakeMedia(timeout_for={"transcode"})])
def test_konversi_gagal_tidak_mematikan_layanan(tmp_path: Path, fake: FakeMedia) -> None:
    with _real(tmp_path, fake) as client:
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        assert complete(client, upload_id, 1).status_code == 200
        wait_for(lambda: upload_status(client, upload_id)["error"] is not None)
        status = upload_status(client, upload_id)
        assert status["status"] == "ready"
        assert status["playback_ready"] is False
        assert status["error"] == {"code": "internal", "message": "Konversi audio pemutar gagal."}
        r = client.get(playback_url(upload_id))
        validate_error(r, 409, "playback_not_ready")
        assert "gagal" in r.json()["error"]["message"]
        # Unggahan tetap bisa diproses, dan layanan tetap melayani.
        job = client.post("/v1/jobs", json=job_request(upload_id), headers=SECRET_HEADERS)
        assert job.status_code == 202
        assert client.get("/v1/health").status_code == 200
    assert not list((tmp_path / "data" / "uploads" / upload_id).glob("*.mp3"))


def test_status_bertahan_setelah_restart(tmp_path: Path) -> None:
    gate = threading.Event()
    first = FakeMedia(gate=gate)
    with _real(tmp_path, first) as client:
        receiving = upload_parts(client, b"bagian-satu", parts=1)
        ready = upload_parts(client, wav_bytes(), parts=1)
        complete(client, ready, 1)
        deleted = upload_parts(client, wav_bytes(), parts=1)
        complete(client, deleted, 1)
        client.delete(f"/v1/uploads/{deleted}", headers=SECRET_HEADERS)
        first.probe_rc = 1
        failed = upload_parts(client, wav_bytes(), parts=1)
        complete(client, failed, 1)
        before = {u: upload_status(client, u) for u in (receiving, ready, deleted, failed)}
        assert before[failed]["status"] == "failed"
        assert before[ready]["playback_ready"] is False  # konversi tertahan saat layanan mati

    fresh = FakeMedia()
    with _real(tmp_path, fresh) as client:
        after = _wait_playback(client, ready)
        assert {**after, "playback_ready": False} == before[ready]
        for upload_id in (receiving, deleted, failed):
            assert upload_status(client, upload_id) == before[upload_id]
        # unggahan receiving dapat dilanjutkan setelah restart
        headers = bearer(make_token())
        client.put(f"/v1/uploads/{receiving}/parts/2", content=b"dua", headers=headers)
        assert upload_status(client, receiving)["received_parts"] == [1, 2]
    assert [FakeMedia.kind(c) for c in fresh.calls] == ["transcode"]


def test_hapus_saat_konversi(tmp_path: Path) -> None:
    gate = threading.Event()
    with _real(tmp_path, FakeMedia(gate=gate)) as client:
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        complete(client, upload_id, 1)
        assert client.delete(f"/v1/uploads/{upload_id}", headers=SECRET_HEADERS).status_code == 204
        gate.set()
        time.sleep(0.2)
        status = upload_status(client, upload_id)
        assert status["status"] == "deleted"
        assert status["playback_ready"] is False
    folder = tmp_path / "data" / "uploads" / upload_id
    assert sorted(p.name for p in folder.iterdir()) == ["meta.json"]


def test_delete_menghapus_semua_berkas(tmp_path: Path) -> None:
    with _real(tmp_path, FakeMedia()) as client:
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        complete(client, upload_id, 1)
        _wait_playback(client, upload_id)
        folder = tmp_path / "data" / "uploads" / upload_id
        assert (folder / "playback.mp3").exists()
        assert (folder / "original.bin").exists()
        assert client.delete(f"/v1/uploads/{upload_id}", headers=SECRET_HEADERS).status_code == 204
        assert sorted(p.name for p in folder.iterdir()) == ["meta.json"]
        validate_error(client.get(playback_url(upload_id)), 409, "playback_not_ready")


def test_pembersihan_unggahan_basi(tmp_path: Path) -> None:
    store = UploadStore(tmp_path / "data")

    async def scenario() -> list[str]:
        req = {"meeting_id": MEETING, "filename": "a.wav", "mime": "audio/wav", "size_bytes": None}
        stale = store.create(UploadCreateRequest.model_validate(req))
        await store.put_part(stale, 1, b"lama")
        fresh = store.create(UploadCreateRequest.model_validate(req))
        done = store.create(UploadCreateRequest.model_validate(req))
        done.status = "ready"
        old = time.time() - 25 * 3600
        for meta in (stale, done):
            meta.updated_at = old
            os.utime(store.paths.parts(meta.upload_id), (old, old))
        removed = await purge_stale(store, 24 * 3600)
        assert {m.upload_id for m in store.all()} == {fresh.upload_id, done.upload_id}
        assert not store.paths.dir(stale.upload_id).exists()
        return removed

    assert len(asyncio.run(scenario())) == 1


def test_pembersihan_latar_via_http(tmp_path: Path) -> None:
    fake = FakeMedia()
    over = {"upload_stale_hours": 0.2 / 3600, "cleanup_interval_seconds": 0.05}
    with _real(tmp_path, fake, **over) as client:
        stale = upload_parts(client, b"basi", parts=1)
        ready = upload_parts(client, wav_bytes(), parts=1)
        complete(client, ready, 1)
        wait_for(
            lambda: (
                client.get(f"/v1/uploads/{stale}", headers=bearer(make_token())).status_code == 404
            )
        )
        validate_error(
            client.get(f"/v1/uploads/{stale}", headers=bearer(make_token())),
            404,
            "upload_not_found",
        )
        assert upload_status(client, ready)["status"] == "ready"


def test_nama_berkas_klien_tidak_dipakai_sebagai_path(tmp_path: Path) -> None:
    fake = FakeMedia()
    with _real(tmp_path, fake) as client:
        upload_id = upload_parts(
            client, wav_bytes(), parts=1, filename="../../../etc/passwd; rm -rf ~"
        )
        complete(client, upload_id, 1)
        _wait_playback(client, upload_id)
    data_dir = (tmp_path / "data").resolve()
    for path in (tmp_path / "data").rglob("*"):
        assert path.resolve().is_relative_to(data_dir)
        assert "passwd" not in path.name
    for argv in fake.calls:
        assert not any("passwd" in a for a in argv)
        assert all(a.startswith(str(data_dir)) for a in argv if "/" in a)
    assert not (tmp_path / "etc").exists()


@pytest.mark.parametrize("bad", ["upl_" + "a" * 65, "upl_a.b", "upl_%2E%2E", "UPL_abc"])
def test_upload_id_tidak_valid(client: TestClient, bad: str) -> None:
    validate_error(
        client.get(f"/v1/uploads/{bad}", headers=bearer(make_token())), 404, "upload_not_found"
    )
    validate_error(
        client.delete(f"/v1/uploads/{bad}", headers=SECRET_HEADERS), 404, "upload_not_found"
    )


def test_total_melebihi_batas_saat_put(client: TestClient, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr("sinora_ai.uploads.store.MAX_UPLOAD_BYTES", 10)
    headers = bearer(make_token())
    r = client.post(
        "/v1/uploads",
        json={
            "meeting_id": MEETING,
            "filename": "rekam.webm",
            "mime": "audio/webm;codecs=opus",
            "size_bytes": None,
        },
        headers=headers,
    )
    upload_id = r.json()["upload_id"]
    assert (
        client.put(
            f"/v1/uploads/{upload_id}/parts/1", content=b"12345678", headers=headers
        ).status_code
        == 200
    )
    # mengganti bagian yang sama tidak dihitung dua kali
    assert (
        client.put(
            f"/v1/uploads/{upload_id}/parts/1", content=b"1234567890", headers=headers
        ).status_code
        == 200
    )
    r = client.put(f"/v1/uploads/{upload_id}/parts/2", content=b"x", headers=headers)
    validate_error(r, 413, "payload_too_large")


def test_hasil_job_mode_real_diberi_peringatan(tmp_path: Path) -> None:
    with _real(tmp_path, FakeMedia(), mock_stage_seconds=0) as client:
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        complete(client, upload_id, 1)
        job_id = client.post(
            "/v1/jobs", json=job_request(upload_id), headers=SECRET_HEADERS
        ).json()["job_id"]
        wait_for(
            lambda: (
                client.get(f"/v1/jobs/{job_id}", headers=SECRET_HEADERS).json()["status"]
                == "succeeded"
            )
        )
        result = client.get(f"/v1/jobs/{job_id}/result", headers=SECRET_HEADERS).json()
        validate_contract(result, "ai_result.schema.json")
        assert SAMPLE_RESULT_WARNING in result["warnings"]
        assert client.get("/v1/health").json()["mode"] == "real"


def test_hasil_job_mode_mock_tanpa_peringatan(client: TestClient) -> None:
    upload_id = upload_parts(client, wav_bytes(), parts=1)
    complete(client, upload_id, 1)
    job_id = client.post("/v1/jobs", json=job_request(upload_id), headers=SECRET_HEADERS).json()[
        "job_id"
    ]
    wait_for(
        lambda: (
            client.get(f"/v1/jobs/{job_id}", headers=SECRET_HEADERS).json()["status"] == "succeeded"
        )
    )
    result = client.get(f"/v1/jobs/{job_id}/result", headers=SECRET_HEADERS).json()
    assert SAMPLE_RESULT_WARNING not in result["warnings"]
