import asyncio
import hashlib
import hmac
import json
from itertools import count

import httpx

from sinora_ai.callback import SIGNATURE_HEADER, TIMESTAMP_HEADER, CallbackSender, encode, sign
from tests.conftest import CONTRACTS, CallbackRecorder


def test_sign_sesuai_vektor_uji_kontrak() -> None:
    """contracts/fixtures/ai_callback_signed.example.json: tanda tangan 2.1 dengan timestamp."""
    fx = json.loads((CONTRACTS / "fixtures" / "ai_callback_signed.example.json").read_text())
    headers = fx["headers"]
    signature = sign(headers["X-Sinora-Timestamp"], fx["body"].encode(), fx["callback_secret"])
    assert signature == headers["X-Sinora-Signature"]


def test_sign_vektor_manual() -> None:
    # Dihitung terpisah dengan openssl:
    # printf '%s' '1790326800.{"event":"job.progress"}' | openssl dgst -sha256 -hmac rahasia-uji
    expected = hmac.new(
        b"rahasia-uji", b'1790326800.{"event":"job.progress"}', hashlib.sha256
    ).hexdigest()
    assert sign("1790326800", b'{"event":"job.progress"}', "rahasia-uji") == f"sha256={expected}"


def test_encode_ringkas_utf8() -> None:
    assert encode({"a": "Ruang Rapat Lt. 2", "n": 1}) == b'{"a":"Ruang Rapat Lt. 2","n":1}'


def _send(recorder: CallbackRecorder, retries: int, clock: object = None) -> bool:
    async def run() -> bool:
        kwargs = {"clock": clock} if clock is not None else {}
        sender = CallbackSender(
            "rahasia", retries, 0.0, httpx.MockTransport(recorder.handler), **kwargs
        )
        try:
            return await sender.send("http://web.test/cb", {"event": "job.progress", "x": "é"})
        finally:
            await sender.aclose()

    return asyncio.run(run())


def test_callback_bertanda_tangan_dengan_timestamp() -> None:
    recorder = CallbackRecorder()
    assert _send(recorder, 0, clock=lambda: 1790326800.7)
    request = recorder.requests[0]
    assert request.headers[TIMESTAMP_HEADER] == "1790326800"
    expected = hmac.new(b"rahasia", b"1790326800." + request.content, hashlib.sha256).hexdigest()
    assert request.headers[SIGNATURE_HEADER] == f"sha256={expected}"
    assert request.headers["content-type"] == "application/json"
    assert json.loads(request.content)["x"] == "é"


def test_timestamp_diperbarui_setiap_percobaan() -> None:
    ticks = count(1790326800, 400)  # web menolak selisih > 5 menit; retry wajib memakai waktu baru
    recorder = CallbackRecorder(fail_first=2)
    assert _send(recorder, 2, clock=lambda: float(next(ticks)))
    stamps = [r.headers[TIMESTAMP_HEADER] for r in recorder.requests]
    assert stamps == ["1790326800", "1790327200", "1790327600"]
    for r in recorder.requests:
        assert r.headers[SIGNATURE_HEADER] == sign(
            r.headers[TIMESTAMP_HEADER], r.content, "rahasia"
        )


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
