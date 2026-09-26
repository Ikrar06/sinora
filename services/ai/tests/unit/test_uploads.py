import hashlib
import struct

from fastapi.testclient import TestClient

from sinora_ai.config import PART_SIZE_BYTES
from sinora_ai.mock.probe import FALLBACK_DURATION_MS
from tests.conftest import (
    API_HEADERS,
    MEETING,
    bearer,
    make_token,
    split,
    upload_ready,
    validate_contract,
    validate_error,
    wav_bytes,
)

UP = bearer(make_token())


def _create(client: TestClient, size: int | None, mime: str = "audio/wav") -> str:
    r = client.post(
        "/v1/uploads",
        json={"meeting_id": MEETING, "filename": "rapat.wav", "mime": mime, "size_bytes": size},
        headers=UP,
    )
    assert r.status_code == 201, r.text
    validate_contract(r.json(), "upload_status.schema.json")
    assert r.json()["status"] == "receiving"
    assert r.json()["part_size_bytes"] == PART_SIZE_BYTES
    upload_id: str = r.json()["upload_id"]
    return upload_id


def test_create_put_complete(client: TestClient) -> None:
    data = wav_bytes(seconds=2.5)
    upload_id = _create(client, len(data))
    for no, chunk in enumerate(split(data, 3), start=1):
        r = client.put(f"/v1/uploads/{upload_id}/parts/{no}", content=chunk, headers=UP)
        assert r.status_code == 200
        validate_contract(r.json(), "upload_status.schema.json")
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 3}, headers=UP)
    assert r.status_code == 200, r.text
    body = r.json()
    validate_contract(body, "upload_status.schema.json")
    assert body["status"] == "ready"
    assert body["received_parts"] == [1, 2, 3]
    assert body["received_bytes"] == len(data)
    assert body["sha256"] == hashlib.sha256(data).hexdigest()
    assert body["duration_ms"] == 2500
    assert body["playback_ready"] is True
    # complete kedua idempoten
    again = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 3}, headers=UP)
    assert again.json() == body


def test_put_idempoten(client: TestClient) -> None:
    upload_id = _create(client, None)
    for _ in range(3):
        r = client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"abc", headers=UP)
    assert r.json()["received_parts"] == [1]
    assert r.json()["received_bytes"] == 3
    # isi terakhir menang
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"abcd", headers=UP)
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 1}, headers=UP)
    assert r.json()["sha256"] == hashlib.sha256(b"abcd").hexdigest()
    assert r.json()["duration_ms"] == FALLBACK_DURATION_MS


def test_lanjut_setelah_token_kedaluwarsa(client: TestClient) -> None:
    data = wav_bytes(seconds=2)
    chunks = split(data, 4)
    upload_id = _create(client, len(data))
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=chunks[0], headers=UP)
    client.put(f"/v1/uploads/{upload_id}/parts/2", content=chunks[1], headers=UP)

    expired = bearer(make_token(ttl=-1))
    r = client.put(f"/v1/uploads/{upload_id}/parts/3", content=chunks[2], headers=expired)
    validate_error(r, 401, "token_expired")

    fresh = bearer(make_token())
    status = client.get(f"/v1/uploads/{upload_id}", headers=fresh)
    validate_contract(status.json(), "upload_status.schema.json")
    received = status.json()["received_parts"]
    assert received == [1, 2]
    # klien mengirim hanya bagian yang belum ada di received_parts
    for no in range(1, 5):
        if no in received:
            continue
        r = client.put(f"/v1/uploads/{upload_id}/parts/{no}", content=chunks[no - 1], headers=fresh)
        assert r.status_code == 200
    # mengirim ulang bagian yang sudah diterima tetap aman (idempoten)
    r = client.put(f"/v1/uploads/{upload_id}/parts/2", content=chunks[1], headers=fresh)
    assert r.json()["received_parts"] == [1, 2, 3, 4]
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 4}, headers=fresh)
    assert r.status_code == 200
    assert r.json()["sha256"] == hashlib.sha256(data).hexdigest()


def test_parts_missing(client: TestClient) -> None:
    upload_id = _create(client, None)
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"a", headers=UP)
    client.put(f"/v1/uploads/{upload_id}/parts/3", content=b"c", headers=UP)
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 3}, headers=UP)
    validate_error(r, 409, "parts_missing")
    assert client.get(f"/v1/uploads/{upload_id}", headers=UP).json()["status"] == "receiving"


def test_bagian_di_atas_total(client: TestClient) -> None:
    upload_id = _create(client, None)
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"a", headers=UP)
    client.put(f"/v1/uploads/{upload_id}/parts/2", content=b"b", headers=UP)
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 1}, headers=UP)
    validate_error(r, 422, "part_out_of_range")


def test_nomor_bagian_di_luar_rentang(client: TestClient) -> None:
    upload_id = _create(client, None)
    for no in (0, 10001):
        r = client.put(f"/v1/uploads/{upload_id}/parts/{no}", content=b"a", headers=UP)
        validate_error(r, 422, "part_out_of_range")


def test_ukuran_tidak_cocok(client: TestClient) -> None:
    upload_id = _create(client, 10)
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"abc", headers=UP)
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 1}, headers=UP)
    validate_error(r, 422, "size_mismatch")
    # Unggahan tetap receiving: bagian yang salah bisa dikirim ulang lalu complete lagi.
    status = client.get(f"/v1/uploads/{upload_id}", headers=UP).json()
    assert status["status"] == "receiving"
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"0123456789", headers=UP)
    ok = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 1}, headers=UP)
    assert ok.json()["status"] == "ready"


def test_bagian_terlalu_besar(client: TestClient) -> None:
    upload_id = _create(client, None)
    r = client.put(
        f"/v1/uploads/{upload_id}/parts/1", content=b"\0" * (PART_SIZE_BYTES + 1), headers=UP
    )
    validate_error(r, 413, "part_too_large")
    r = client.put(f"/v1/uploads/{upload_id}/parts/1", content=b"\0" * PART_SIZE_BYTES, headers=UP)
    assert r.status_code == 200


def test_berkas_terlalu_besar(client: TestClient) -> None:
    r = client.post(
        "/v1/uploads",
        json={
            "meeting_id": MEETING,
            "filename": "a.wav",
            "mime": "audio/wav",
            "size_bytes": 3 * 1024**3,
        },
        headers=UP,
    )
    validate_error(r, 413, "payload_too_large")


def test_mime_bukan_audio(client: TestClient) -> None:
    r = client.post(
        "/v1/uploads",
        json={
            "meeting_id": MEETING,
            "filename": "a.pdf",
            "mime": "application/pdf",
            "size_bytes": 1,
        },
        headers=UP,
    )
    validate_error(r, 422, "validation_error")


def test_put_setelah_complete(client: TestClient) -> None:
    upload = upload_ready(client)
    r = client.put(f"/v1/uploads/{upload['upload_id']}/parts/1", content=b"x", headers=UP)
    validate_error(r, 409, "upload_completed")


def test_upload_tidak_ada(client: TestClient) -> None:
    validate_error(client.get("/v1/uploads/upl_TidakAda", headers=UP), 404, "upload_not_found")
    validate_error(client.get("/v1/uploads/bukan-format", headers=UP), 404, "upload_not_found")
    validate_error(client.get("/v1/tidak-ada", headers=UP), 404, "not_found")


def _long_wav_header() -> bytes:
    """Header WAV 8 kHz 8-bit mono yang mengaku lebih dari 4 jam (isi data dipotong)."""
    rate = 8000
    frames = 4 * 3600 * rate + rate
    fmt = struct.pack("<HHIIHH", 1, 1, rate, rate, 1, 8)
    return (
        b"RIFF"
        + struct.pack("<I", 36 + frames)
        + b"WAVE"
        + b"fmt "
        + struct.pack("<I", 16)
        + fmt
        + b"data"
        + struct.pack("<I", frames)
        + b"\x80" * 1000
    )


def test_lebih_dari_empat_jam(client: TestClient) -> None:
    upload_id = _create(client, None)
    client.put(f"/v1/uploads/{upload_id}/parts/1", content=_long_wav_header(), headers=UP)
    r = client.post(f"/v1/uploads/{upload_id}/complete", json={"total_parts": 1}, headers=UP)
    validate_error(r, 422, "audio_too_long")
    status = client.get(f"/v1/uploads/{upload_id}", headers=UP).json()
    validate_contract(status, "upload_status.schema.json")
    assert status["status"] == "failed"
    assert status["error"]["code"] == "audio_too_long"


def _play(client: TestClient, upload_id: str, **headers: str) -> object:
    token = make_token(scope="playback")
    return client.get(f"/v1/uploads/{upload_id}/playback?token={token}", headers=headers)


def test_playback_penuh_dan_range(client: TestClient) -> None:
    data = wav_bytes(seconds=1)
    upload = upload_ready(client, data)
    uid = upload["upload_id"]
    token = make_token(scope="playback")
    url = f"/v1/uploads/{uid}/playback?token={token}"

    full = client.get(url)
    assert full.status_code == 200
    assert full.content == data
    assert full.headers["accept-ranges"] == "bytes"
    assert full.headers["content-type"] == "audio/wav"

    part = client.get(url, headers={"Range": "bytes=10-19"})
    assert part.status_code == 206
    assert part.content == data[10:20]
    assert part.headers["content-range"] == f"bytes 10-19/{len(data)}"

    tail = client.get(url, headers={"Range": "bytes=-5"})
    assert tail.content == data[-5:]
    open_end = client.get(url, headers={"Range": f"bytes={len(data) - 3}-"})
    assert open_end.content == data[-3:]

    bad = client.get(url, headers={"Range": f"bytes={len(data)}-"})
    assert bad.status_code == 416
    assert bad.headers["content-range"] == f"bytes */{len(data)}"


def test_playback_belum_siap_dan_scope(client: TestClient) -> None:
    upload_id = _create(client, None)
    token = make_token(scope="playback")
    r = client.get(f"/v1/uploads/{upload_id}/playback?token={token}")
    validate_error(r, 409, "playback_not_ready")
    wrong = make_token(scope="upload")
    r = client.get(f"/v1/uploads/{upload_id}/playback?token={wrong}")
    validate_error(r, 403, "token_scope")


def test_delete_idempoten(client: TestClient) -> None:
    upload = upload_ready(client)
    uid = upload["upload_id"]
    assert client.delete(f"/v1/uploads/{uid}", headers=API_HEADERS).status_code == 204
    assert client.delete(f"/v1/uploads/{uid}", headers=API_HEADERS).status_code == 204
    status = client.get(f"/v1/uploads/{uid}", headers=UP).json()
    validate_contract(status, "upload_status.schema.json")
    # Kontrak 2.1: bagian kosong, durasi dan sha256 tetap untuk audit.
    assert status["status"] == "deleted"
    assert status["received_parts"] == []
    assert status["received_bytes"] == 0
    assert status["duration_ms"] == upload["duration_ms"]
    assert status["sha256"] == upload["sha256"]
    assert status["playback_ready"] is False
    token = make_token(scope="playback")
    validate_error(client.get(f"/v1/uploads/{uid}/playback?token={token}"), 409, "upload_deleted")
    validate_error(
        client.put(f"/v1/uploads/{uid}/parts/1", content=b"x", headers=UP), 409, "upload_deleted"
    )
    validate_error(
        client.post(f"/v1/uploads/{uid}/complete", json={"total_parts": 1}, headers=UP),
        409,
        "upload_deleted",
    )
    assert client.delete("/v1/uploads/upl_TidakPernahAda", headers=API_HEADERS).status_code == 204


def test_delete_butuh_secret(client: TestClient) -> None:
    upload = upload_ready(client)
    r = client.delete(f"/v1/uploads/{upload['upload_id']}", headers=UP)
    validate_error(r, 401, "token_invalid")
