import asyncio
import hashlib
import hmac
import json

import httpx

from sinora_ai.callback import SIGNATURE_HEADER, CallbackSender, encode, sign
from tests.conftest import CallbackRecorder


def test_sign_vektor_manual() -> None:
    # Dihitung terpisah dengan openssl:
    # printf '%s' '{"event":"job.progress"}' | openssl dgst -sha256 -hmac rahasia-uji
    expected = "f9f02925fb906e5d9b5051899f3389c41243274c5f4b816d234230e3bb1d6927"
    assert sign(b'{"event":"job.progress"}', "rahasia-uji") == f"sha256={expected}"


def test_encode_ringkas_utf8() -> None:
    assert encode({"a": "Ruang Rapat Lt. 2", "n": 1}) == b'{"a":"Ruang Rapat Lt. 2","n":1}'


def _send(recorder: CallbackRecorder, retries: int) -> bool:
    async def run() -> bool:
        sender = CallbackSender("rahasia", retries, 0.0, httpx.MockTransport(recorder.handler))
        try:
            return await sender.send("http://web.test/cb", {"event": "job.progress", "x": "é"})
        finally:
            await sender.aclose()

    return asyncio.run(run())


def test_callback_bertanda_tangan() -> None:
    recorder = CallbackRecorder()
    assert _send(recorder, 0)
    request = recorder.requests[0]
    expected = hmac.new(b"rahasia", request.content, hashlib.sha256).hexdigest()
    assert request.headers[SIGNATURE_HEADER] == f"sha256={expected}"
    assert request.headers["content-type"] == "application/json"
    assert json.loads(request.content)["x"] == "é"


def test_callback_retry_setelah_500() -> None:
    recorder = CallbackRecorder(fail_first=2)
    assert _send(recorder, 2)
    assert len(recorder.requests) == 3


def test_callback_menyerah() -> None:
    recorder = CallbackRecorder(fail_first=10)
    assert not _send(recorder, 1)
    assert len(recorder.requests) == 2


def test_callback_host_tak_terjangkau() -> None:
    def boom(request: httpx.Request) -> httpx.Response:
        raise httpx.ConnectError("tidak terjangkau", request=request)

    async def run() -> bool:
        sender = CallbackSender("rahasia", 1, 0.0, httpx.MockTransport(boom))
        try:
            return await sender.send("http://web.test/cb", {})
        finally:
            await sender.aclose()

    assert not asyncio.run(run())
