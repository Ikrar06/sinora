import asyncio
import json
import time
from pathlib import Path
from typing import Any

import httpx
from fastapi.testclient import TestClient

from sinora_ai.callback import SIGNATURE_HEADER, TIMESTAMP_HEADER, sign
from sinora_ai.schemas import STAGES
from tests.conftest import (
    API_HEADERS,
    CALLBACK_SECRET,
    CALLBACK_URL,
    CONTRACTS,
    OTHER_MEETING,
    CallbackRecorder,
    app_client,
    bearer,
    job_request,
    make_token,
    upload_ready,
    validate_contract,
    validate_error,
    wait_for,
)


def _status(client: TestClient, job_id: str) -> dict[str, Any]:
    r = client.get(f"/v1/jobs/{job_id}", headers=API_HEADERS)
    assert r.status_code == 200
    body: dict[str, Any] = r.json()
    validate_contract(body, "ai_job_status.schema.json")
    return body


def _submit(client: TestClient, title: str = "Rapat Koordinasi") -> str:
    upload = upload_ready(client)
    r = client.post("/v1/jobs", json=job_request(upload["upload_id"], title), headers=API_HEADERS)
    assert r.status_code == 202, r.text
    assert r.json()["status"] == "queued"
    job_id: str = r.json()["job_id"]
    return job_id


def _wait_status(client: TestClient, job_id: str, status: str) -> dict[str, Any]:
    wait_for(lambda: _status(client, job_id)["status"] == status)
    return _status(client, job_id)


def test_stage_mengikuti_kontrak() -> None:
    schema = json.loads((CONTRACTS / "schemas" / "ai_job_status.schema.json").read_text())
    assert list(STAGES) == schema["$defs"]["Stage"]["enum"]


def test_permintaan_contoh_kontrak_valid() -> None:
    validate_contract(job_request("upl_abc"), "ai_job_request.schema.json")


def test_job_sukses_dan_callback(client: TestClient, recorder: CallbackRecorder) -> None:
    job_id = _submit(client)
    final = _wait_status(client, job_id, "succeeded")
    assert final["stage"] == "done"
    assert final["progress"] == 1.0
    assert final["finished_at"] is not None

    wait_for(lambda: len(recorder.requests) == len(STAGES))
    events = recorder.events()
    assert events == [("job.progress", s) for s in STAGES[:-1]] + [("job.succeeded", "done")]
    progress = [p["progress"] for p in recorder.payloads()]
    assert progress == sorted(progress)
    for request in recorder.requests:
        assert str(request.url) == CALLBACK_URL
        timestamp = request.headers[TIMESTAMP_HEADER]
        assert abs(int(timestamp) - time.time()) < 60
        assert request.headers[SIGNATURE_HEADER] == sign(
            timestamp, request.content, CALLBACK_SECRET
        )
        payload = json.loads(request.content)
        validate_contract(payload, "ai_job_status.schema.json")
        assert payload["job_id"] == job_id


def test_result(client: TestClient) -> None:
    job_id = _submit(client)
    _wait_status(client, job_id, "succeeded")
    r = client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS)
    assert r.status_code == 200
    result = r.json()
    validate_contract(result, "ai_result.schema.json")
    assert result["schema_version"] == "2.0"
    assert result["job_id"] == job_id
    assert result["meeting_id"] == job_request("x")["meeting_id"]
    assert len(result["narrative"]) == 8
    # Kontrak 2.2: mock menyertakan contoh kata kurang yakin agar editor bisa menyorotnya
    marked = [s for s in result["segments"] if s.get("low_confidence")]
    assert marked
    for seg in marked:
        for span in seg["low_confidence"]:
            assert seg["text_raw"][span["start"] : span["end"]].strip() != ""


def test_result_sebelum_selesai(tmp_path: Path, recorder: CallbackRecorder) -> None:
    with app_client(tmp_path, recorder, mock_stage_seconds=5) as slow:
        job_id = _submit(slow)
        r = slow.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS)
        validate_error(r, 409, "job_not_finished")
        assert _status(slow, job_id)["status"] in ("queued", "running")


def test_gagal_lalu_retry(client: TestClient, recorder: CallbackRecorder) -> None:
    job_id = _submit(client, "[fail] Rapat Uji Gagal")
    failed = _wait_status(client, job_id, "failed")
    assert failed["stage"] == "extract"
    assert failed["error"] == {
        "code": "LLM_UNAVAILABLE",
        "message": failed["error"]["message"],
        "stage": "extract",
    }
    validate_error(
        client.get(f"/v1/jobs/{job_id}/result", headers=API_HEADERS), 409, "job_not_finished"
    )
    wait_for(lambda: recorder.events()[-1:] == [("job.failed", "extract")])
    before = len(recorder.requests)

    r = client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS)
    assert r.status_code == 202
    validate_contract(r.json(), "ai_job_status.schema.json")
    assert r.json()["error"] is None

    done = _wait_status(client, job_id, "succeeded")
    assert done["started_at"] == failed["started_at"]
    wait_for(lambda: recorder.events()[-1:] == [("job.succeeded", "done")])
    resumed = [stage for _, stage in recorder.events()[before:]]
    assert resumed == ["extract", "compose", "validate", "done"]


def test_callback_lambat_tidak_menahan_tahap(tmp_path: Path) -> None:
    async def slow(request: httpx.Request) -> httpx.Response:
        await asyncio.sleep(30)  # web tidak menjawab; kurir dibatalkan saat aplikasi ditutup
        return httpx.Response(204)

    with app_client(tmp_path, CallbackRecorder(), httpx.MockTransport(slow)) as c:
        job_id = _submit(c)
        assert _wait_status(c, job_id, "succeeded")["stage"] == "done"


def test_retry_bukan_failed(client: TestClient) -> None:
    job_id = _submit(client)
    _wait_status(client, job_id, "succeeded")
    validate_error(
        client.post(f"/v1/jobs/{job_id}/retry", headers=API_HEADERS), 409, "job_not_failed"
    )


def test_job_tidak_ada(client: TestClient) -> None:
    validate_error(client.get("/v1/jobs/job_x", headers=API_HEADERS), 404, "job_not_found")
    validate_error(client.post("/v1/jobs/job_x/retry", headers=API_HEADERS), 404, "job_not_found")


def test_upload_belum_ready(client: TestClient) -> None:
    r = client.post(
        "/v1/uploads",
        json={
            "meeting_id": job_request("x")["meeting_id"],
            "filename": "a.wav",
            "mime": "audio/wav",
            "size_bytes": None,
        },
        headers=bearer(make_token()),
    )
    upload_id = r.json()["upload_id"]
    r = client.post("/v1/jobs", json=job_request(upload_id), headers=API_HEADERS)
    validate_error(r, 409, "upload_not_ready")


def test_upload_rapat_lain(client: TestClient) -> None:
    upload = upload_ready(client, meeting=OTHER_MEETING)
    r = client.post("/v1/jobs", json=job_request(upload["upload_id"]), headers=API_HEADERS)
    validate_error(r, 409, "forbidden_meeting")


def test_upload_tidak_ada(client: TestClient) -> None:
    r = client.post("/v1/jobs", json=job_request("upl_TidakAda"), headers=API_HEADERS)
    validate_error(r, 404, "upload_not_found")


def test_upload_dihapus(client: TestClient) -> None:
    upload = upload_ready(client)
    client.delete(f"/v1/uploads/{upload['upload_id']}", headers=API_HEADERS)
    r = client.post("/v1/jobs", json=job_request(upload["upload_id"]), headers=API_HEADERS)
    validate_error(r, 409, "upload_deleted")


def test_permintaan_tidak_valid(client: TestClient) -> None:
    upload = upload_ready(client)
    bad = job_request(upload["upload_id"], language="en")
    validate_error(client.post("/v1/jobs", json=bad, headers=API_HEADERS), 422, "validation_error")
    bad = job_request(upload["upload_id"], callback_url="ftp://web/cb")
    validate_error(client.post("/v1/jobs", json=bad, headers=API_HEADERS), 422, "validation_error")


def test_delete_saat_job_berjalan_ditolak(tmp_path: Path, recorder: CallbackRecorder) -> None:
    """Kontrak 2.1: 409 upload_in_use selama job queued/running; boleh setelah job selesai."""
    with app_client(tmp_path, recorder, mock_stage_seconds=0.05) as c:
        upload = upload_ready(c)
        r = c.post("/v1/jobs", json=job_request(upload["upload_id"]), headers=API_HEADERS)
        job_id = r.json()["job_id"]
        validate_error(
            c.delete(f"/v1/uploads/{upload['upload_id']}", headers=API_HEADERS),
            409,
            "upload_in_use",
        )
        assert _wait_status(c, job_id, "succeeded")["stage"] == "done"
        assert (
            c.delete(f"/v1/uploads/{upload['upload_id']}", headers=API_HEADERS).status_code == 204
        )


def test_callback_gagal_tidak_menghentikan_job(tmp_path: Path) -> None:
    recorder = CallbackRecorder(fail_first=1000)
    with app_client(tmp_path, recorder) as c:
        job_id = _submit(c)
        _wait_status(c, job_id, "succeeded")
        # setiap callback dicoba 1 + callback_retries (2) kali
        wait_for(lambda: len(recorder.requests) == len(STAGES) * 3)
