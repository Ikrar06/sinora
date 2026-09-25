import json

import pytest
from fastapi.testclient import TestClient
from starlette.websockets import WebSocketDisconnect

from tests.conftest import APP_URL, make_token, validate_contract

ORIGIN = {"origin": APP_URL}


def test_live_ready_partial_final_stop(client: TestClient) -> None:
    url = f"/v1/live?token={make_token(scope='live')}"
    with client.websocket_connect(url, headers=ORIGIN) as ws:
        messages = [ws.receive_json() for _ in range(5)]
        for message in messages:
            validate_contract(message, "live_messages.schema.json")
        assert [m["type"] for m in messages] == ["ready", "partial", "final", "partial", "final"]
        assert messages[2]["text"].startswith(messages[1]["text"])
        assert messages[3]["start_ms"] == messages[2]["end_ms"]
        ws.send_bytes(b"\0" * 8000)  # frame PCM diabaikan
        ws.send_text(json.dumps({"type": "stop"}))
        with pytest.raises(WebSocketDisconnect) as exc:
            while True:
                ws.receive_json()
        assert exc.value.code == 1000


@pytest.mark.parametrize(
    ("token", "code"),
    [
        (make_token(scope="live", ttl=-1), "token_expired"),
        (make_token(scope="upload"), "token_scope"),
        ("rusak", "token_invalid"),
    ],
)
def test_live_token_ditolak(client: TestClient, token: str, code: str) -> None:
    with client.websocket_connect(f"/v1/live?token={token}", headers=ORIGIN) as ws:
        message = ws.receive_json()
        validate_contract(message, "live_messages.schema.json")
        assert message["type"] == "error"
        assert message["code"] == code
        with pytest.raises(WebSocketDisconnect) as exc:
            ws.receive_json()
        assert exc.value.code == 1008


@pytest.mark.parametrize("headers", [{"origin": "http://evil.test"}, {}])
def test_live_origin_ditolak(client: TestClient, headers: dict[str, str]) -> None:
    url = f"/v1/live?token={make_token(scope='live')}"
    with pytest.raises(WebSocketDisconnect) as exc, client.websocket_connect(url, headers=headers):
        pass
    assert exc.value.code == 1008
