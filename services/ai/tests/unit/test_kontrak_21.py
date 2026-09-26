"""Fitur kontrak 2.1 (issue #7): rahasia terpisah, Bearer server di GET upload, upload_ids,
seq/updated_at, Idempotency-Key, dan pemutar per job."""

import struct
import threading
from pathlib import Path
from typing import Any

import pytest
from fastapi.testclient import TestClient

from tests.conftest import (
    API_HEADERS,
    API_KEY,
    APP_URL,
    CALLBACK_SECRET,
    FAKE_MP3,
    MEETING,
    OTHER_MEETING,
    CallbackRecorder,
    FakeMedia,
    app_client,
    bearer,
    complete,
    job_request,
    make_token,
    upload_parts,
    upload_ready,
    upload_status,
    validate_contract,
    validate_error,
    wait_for,
    wav_bytes,
)


def _status(client: TestClient, job_id: str) -> dict[str, Any]:
    r = client.get(f"/v1/jobs/{job_id}", headers=API_HEADERS)
    assert r.status_code == 200, r.text
    body: dict[str, Any] = r.json()
    validate_contract(body, "ai_job_status.schema.json")
    return body


def _multi(upload_ids: list[str], **over: Any) -> dict[str, Any]:
    body = job_request(upload_ids[0], **over)
    del body["upload_id"]
    body["upload_ids"] = upload_ids
    validate_contract(body, "ai_job_request.schema.json")
    return body


def _job_playback(job_id: str, meeting: str = MEETING, scope: str = "playback") -> str:
    return f"/v1/jobs/{job_id}/playback?token={make_token(scope=scope, sub=meeting)}"


# ---------- butir 11: rahasia terpisah ----------


def test_jwt_bertanda_kunci_lain_ditolak(client: TestClient) -> None:
    upload = upload_ready(client)
    for secret in (API_KEY, CALLBACK_SECRET):
        r = client.get(
            f"/v1/uploads/{upload['upload_id']}", headers=bearer(make_token(secret=secret))
        )
        validate_error(r, 401, "token_invalid")


def test_kunci_api_bukan_rahasia_lain(client: TestClient) -> None:
    for wrong in (CALLBACK_SECRET, make_token()):
        validate_error(client.get("/v1/jobs/job_x", headers=bearer(wrong)), 401, "token_invalid")


# ---------- butir 8: GET upload dengan Bearer server ----------


def test_get_upload_dengan_kunci_api(client: TestClient) -> None:
    upload = upload_ready(client)
    r = client.get(f"/v1/uploads/{upload['upload_id']}", headers=API_HEADERS)
    assert r.status_code == 200
    validate_contract(r.json(), "upload_status.schema.json")
    assert r.json()["status"] == "ready"
    # Bearer server tidak berlaku untuk endpoint browser lain.
    r = client.put(f"/v1/uploads/{upload['upload_id']}/parts/1", content=b"x", headers=API_HEADERS)
    validate_error(r, 401, "token_invalid")


# ---------- butir 6: upload_ids ----------


def test_job_dari_beberapa_unggahan(client: TestClient) -> None:
    first, second = upload_ready(client), upload_ready(client)
    r = client.post(
        "/v1/jobs", json=_multi([first["upload_id"], second["upload_id"]]), headers=API_HEADERS
    )
    assert r.status_code == 202, r.text
    wait_for(lambda: _status(client, r.json()["job_id"])["status"] == "succeeded")


@pytest.mark.parametrize(
    "mutate",
    [
        lambda b: b.update(upload_ids=[b["upload_id"]]),  # keduanya
        lambda b: b.pop("upload_id"),  # tidak ada
        lambda b: (b.pop("upload_id"), b.update(upload_ids=[])),  # kosong
        lambda b: b.update(upload_ids=[b.pop("upload_id")] * 2),  # ganda
    ],
    ids=["keduanya", "tidak-ada", "kosong", "ganda"],
)
def test_sumber_unggahan_tidak_valid(client: TestClient, mutate: Any) -> None:
    body = job_request(upload_ready(client)["upload_id"])
    mutate(body)
    validate_error(client.post("/v1/jobs", json=body, headers=API_HEADERS), 422, "validation_error")


def test_salah_satu_unggahan_bermasalah(client: TestClient) -> None:
    ready = upload_ready(client)["upload_id"]
    other = upload_ready(client, meeting=OTHER_MEETING)["upload_id"]
    r = client.post("/v1/jobs", json=_multi([ready, other]), headers=API_HEADERS)
    validate_error(r, 409, "forbidden_meeting")
    receiving = upload_parts(client, wav_bytes(), parts=1)
    r = client.post("/v1/jobs", json=_multi([ready, receiving]), headers=API_HEADERS)
    validate_error(r, 409, "upload_not_ready")
    r = client.post("/v1/jobs", json=_multi([ready, "upl_TidakAda"]), headers=API_HEADERS)
    validate_error(r, 404, "upload_not_found")


def _wav_header(hours: float) -> bytes:
    """Header WAV 8 kHz 8-bit mono yang mengaku berdurasi `hours` jam (isi data dipotong)."""
    rate = 8000
    frames = int(hours * 3600 * rate)
    fmt = struct.pack("<HHIIHH", 1, 1, rate, rate, 1, 8)
    return (
        b"RIFF" + struct.pack("<I", 36 + frames) + b"WAVE"
        + b"fmt " + struct.pack("<I", 16) + fmt
        + b"data" + struct.pack("<I", frames) + b"\x80" * 1000
    )  # fmt: skip


def test_total_durasi_lebih_dari_empat_jam(client: TestClient) -> None:
    ids = [upload_ready(client, _wav_header(2.5), parts=1)["upload_id"] for _ in range(2)]
    r = client.post("/v1/jobs", json=_multi(ids), headers=API_HEADERS)
    validate_error(r, 422, "audio_too_long")
    assert client.post("/v1/jobs", json=_multi(ids[:1]), headers=API_HEADERS).status_code == 202


# ---------- butir 5 dan 9: seq, updated_at, retry ----------


def test_seq_naik_termasuk_lintas_retry(client: TestClient, recorder: CallbackRecorder) -> None:
    upload = upload_ready(client)
    body = job_request(upload["upload_id"], "[fail] Rapat Uji")
    job_id = client.post("/v1/jobs", json=body, headers=API_HEADERS).json()["job_id"]
    queued = _status(client, job_id)
    assert queued["seq"] >= 1
    wait_for(lambda: _status(client, job_id)["status"] == "failed")
    failed = _status(client, job_id)
    retried = client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS).json()
    assert retried["job_id"] == job_id  # retry mempertahankan job_id
    assert retried["seq"] > failed["seq"]
    wait_for(lambda: _status(client, job_id)["status"] == "succeeded")
    wait_for(lambda: recorder.events()[-1:] == [("job.succeeded", "done")])
    seqs = [p["seq"] for p in recorder.payloads()]
    assert seqs == sorted(seqs)
    assert len(set(seqs)) == len(seqs)
    for payload in recorder.payloads():
        validate_contract(payload, "ai_job_status.schema.json")
        assert payload["updated_at"].endswith("Z")


# ---------- butir 7: Idempotency-Key ----------


def test_idempotency_key(client: TestClient) -> None:
    upload = upload_ready(client)
    body = job_request(upload["upload_id"])
    headers = {**API_HEADERS, "Idempotency-Key": "rapat-01J8-rekaman-1"}
    first = client.post("/v1/jobs", json=body, headers=headers)
    assert first.status_code == 202
    again = client.post("/v1/jobs", json=body, headers=headers)
    assert again.status_code == 200
    assert again.json()["job_id"] == first.json()["job_id"]
    assert again.json()["status"] in ("queued", "running", "succeeded")

    changed = dict(body, callback_url="http://web.test/lain")
    validate_error(
        client.post("/v1/jobs", json=changed, headers=headers), 409, "idempotency_conflict"
    )
    other = client.post("/v1/jobs", json=body, headers={**API_HEADERS, "Idempotency-Key": "lain"})
    assert other.status_code == 202
    assert other.json()["job_id"] != first.json()["job_id"]
    too_long = {**API_HEADERS, "Idempotency-Key": "k" * 256}
    validate_error(client.post("/v1/jobs", json=body, headers=too_long), 422, "validation_error")


def test_tanpa_idempotency_key_selalu_job_baru(client: TestClient) -> None:
    body = job_request(upload_ready(client)["upload_id"])
    ids = {client.post("/v1/jobs", json=body, headers=API_HEADERS).json()["job_id"] for _ in "ab"}
    assert len(ids) == 2


def test_cors_mengizinkan_idempotency_key(client: TestClient) -> None:
    r = client.options(
        "/v1/jobs",
        headers={
            "Origin": APP_URL,
            "Access-Control-Request-Method": "POST",
            "Access-Control-Request-Headers": "idempotency-key,authorization",
        },
    )
    assert r.status_code == 200


# ---------- butir 6: pemutar per job ----------


def test_pemutar_job_mock_satu_unggahan(client: TestClient) -> None:
    data = wav_bytes()
    upload = upload_ready(client, data)
    job_id = client.post(
        "/v1/jobs", json=job_request(upload["upload_id"]), headers=API_HEADERS
    ).json()["job_id"]
    r = client.get(_job_playback(job_id))
    assert r.status_code == 200
    assert r.content == data
    part = client.get(_job_playback(job_id), headers={"Range": "bytes=0-9"})
    assert part.status_code == 206
    validate_error(client.get(_job_playback(job_id, scope="upload")), 403, "token_scope")
    validate_error(
        client.get(_job_playback(job_id, meeting=OTHER_MEETING)), 403, "forbidden_meeting"
    )
    validate_error(client.get(_job_playback("job_tidak_ada")), 404, "job_not_found")


def test_pemutar_job_setelah_unggahan_dihapus(client: TestClient) -> None:
    upload = upload_ready(client)
    job_id = client.post(
        "/v1/jobs", json=job_request(upload["upload_id"]), headers=API_HEADERS
    ).json()["job_id"]
    wait_for(lambda: _status(client, job_id)["status"] == "succeeded")
    client.delete(f"/v1/uploads/{upload['upload_id']}", headers=API_HEADERS)
    validate_error(client.get(_job_playback(job_id)), 409, "upload_deleted")


def test_pemutar_job_real_menggabung_dengan_dekode(tmp_path: Path) -> None:
    gate = threading.Event()
    fake = FakeMedia(gate=gate)
    with app_client(
        tmp_path, CallbackRecorder(), command_runner=fake, mode="real", mock_stage_seconds=0
    ) as client:
        ids = []
        for _ in range(2):
            upload_id = upload_parts(client, wav_bytes(), parts=1)
            complete(client, upload_id, 1)
            ids.append(upload_id)
        gate.set()
        wait_for(lambda: all(upload_status(client, u)["playback_ready"] for u in ids))
        gate.clear()
        job_id = client.post("/v1/jobs", json=_multi(ids), headers=API_HEADERS).json()["job_id"]
        validate_error(client.get(_job_playback(job_id)), 409, "playback_not_ready")
        gate.set()
        wait_for(lambda: client.get(_job_playback(job_id)).status_code == 200)
        r = client.get(_job_playback(job_id))
        assert r.content == FAKE_MP3
        assert r.headers["content-type"] == "audio/mpeg"
        assert "etag" in r.headers
        concat = [c for c in fake.calls if "-filter_complex" in c]
        assert len(concat) == 1
        argv = concat[0]
        assert argv[argv.index("-filter_complex") + 1] == "[0:a:0][1:a:0]concat=n=2:v=0:a=1[a]"
        inputs = [argv[i + 1] for i, a in enumerate(argv) if a == "-i"]
        assert [Path(p).parent.name for p in inputs] == ids  # urutan upload_ids dipertahankan

        wait_for(lambda: _status(client, job_id)["status"] == "succeeded")
        client.delete(f"/v1/uploads/{ids[1]}", headers=API_HEADERS)
        validate_error(client.get(_job_playback(job_id)), 409, "upload_deleted")
        assert not (tmp_path / "data" / "jobs" / job_id / "playback.mp3").exists()


def test_pemutar_job_real_satu_unggahan_memakai_mp3_unggahan(tmp_path: Path) -> None:
    fake = FakeMedia()
    with app_client(tmp_path, CallbackRecorder(), command_runner=fake, mode="real") as client:
        upload_id = upload_parts(client, wav_bytes(), parts=1)
        complete(client, upload_id, 1)
        wait_for(lambda: upload_status(client, upload_id)["playback_ready"])
        job_id = client.post("/v1/jobs", json=job_request(upload_id), headers=API_HEADERS).json()[
            "job_id"
        ]
        r = client.get(_job_playback(job_id))
        assert r.status_code == 200
        assert r.content == FAKE_MP3
    assert not any("-filter_complex" in c for c in fake.calls)
