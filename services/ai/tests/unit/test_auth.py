import time

import pytest
from fastapi.testclient import TestClient

from sinora_ai.api.auth import decode_token
from sinora_ai.errors import ApiError
from tests.conftest import (
    JWT_SECRET,
    MEETING,
    OTHER_MEETING,
    bearer,
    make_token,
    upload_ready,
    validate_error,
)


def test_token_valid() -> None:
    claims = decode_token(make_token(scope="live"), JWT_SECRET)
    assert claims.sub == MEETING
    assert claims.scope == "live"


@pytest.mark.parametrize(
    ("token", "code"),
    [
        (make_token(ttl=-5), "token_expired"),
        (make_token(secret="kunci-lain"), "token_invalid"),
        (make_token(ttl=901), "token_invalid"),
        (make_token(ttl=1200, include_iat=False), "token_invalid"),
        (make_token(scope="admin"), "token_invalid"),
        ("bukan.jwt", "token_invalid"),
    ],
    ids=["kedaluwarsa", "tanda-tangan", "ttl-iat", "ttl-tanpa-iat", "scope-asing", "rusak"],
)
def test_token_ditolak(token: str, code: str) -> None:
    with pytest.raises(ApiError) as exc:
        decode_token(token, JWT_SECRET)
    assert exc.value.status == 401
    assert exc.value.code == code


def test_token_tanpa_iat_dalam_batas() -> None:
    assert decode_token(make_token(ttl=600, include_iat=False), JWT_SECRET).exp > time.time()


def test_http_token_kedaluwarsa_401(client: TestClient) -> None:
    upload = upload_ready(client)
    r = client.get(f"/v1/uploads/{upload['upload_id']}", headers=bearer(make_token(ttl=-1)))
    validate_error(r, 401, "token_expired")
    assert r.headers["www-authenticate"] == "Bearer"


def test_http_scope_salah_403(client: TestClient) -> None:
    upload = upload_ready(client)
    r = client.get(
        f"/v1/uploads/{upload['upload_id']}", headers=bearer(make_token(scope="playback"))
    )
    validate_error(r, 403, "token_scope")


def test_http_meeting_salah_403(client: TestClient) -> None:
    upload = upload_ready(client)
    r = client.get(
        f"/v1/uploads/{upload['upload_id']}", headers=bearer(make_token(sub=OTHER_MEETING))
    )
    validate_error(r, 403, "forbidden_meeting")


def test_http_create_meeting_berbeda_403(client: TestClient) -> None:
    r = client.post(
        "/v1/uploads",
        json={
            "meeting_id": OTHER_MEETING,
            "filename": "a.wav",
            "mime": "audio/wav",
            "size_bytes": 10,
        },
        headers=bearer(make_token()),
    )
    validate_error(r, 403, "forbidden_meeting")


def test_http_tanpa_header_401(client: TestClient) -> None:
    validate_error(client.get("/v1/jobs/job_x"), 401, "token_invalid")


def test_endpoint_secret_menolak_jwt(client: TestClient) -> None:
    validate_error(client.get("/v1/jobs/job_x", headers=bearer(make_token())), 401, "token_invalid")
