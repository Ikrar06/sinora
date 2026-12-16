"""GeminiClient (ADR-006) dengan transport palsu: tanpa panggilan ke Google."""

from __future__ import annotations

import asyncio
import json
from typing import Any

import httpx
import pytest
from pydantic import BaseModel

from sinora_ai.engines.base import LlmInvalidOutput, LlmUnavailable
from sinora_ai.llm.gemini_client import GeminiClient

KEY = "kunci-uji"


class Out(BaseModel):
    jawaban: str
    angka: int


def client(handler: Any, **kw: Any) -> GeminiClient:
    return GeminiClient(
        "gemini-uji",
        KEY,
        "https://gemini.test/v1beta/",
        transport=httpx.MockTransport(handler),
        backoff_seconds=0,
        **kw,
    )


def reply(text: str, **extra: Any) -> httpx.Response:
    candidate = {"content": {"role": "model", "parts": [{"text": text}]}, **extra}
    return httpx.Response(200, json={"candidates": [candidate]})


def run(coro: Any) -> Any:
    return asyncio.run(coro)


def test_permintaan_terstruktur_dan_kunci_di_header() -> None:
    seen: list[httpx.Request] = []

    def handler(request: httpx.Request) -> httpx.Response:
        seen.append(request)
        return reply('{"jawaban": "iye", "angka": 174}')

    c = client(handler, temperature=0)
    out = run(c.generate(system="SIS", prompt="TANYA", schema=Out))
    assert out == Out(jawaban="iye", angka=174)
    request = seen[0]
    assert str(request.url) == "https://gemini.test/v1beta/models/gemini-uji:generateContent"
    assert request.headers["x-goog-api-key"] == KEY
    assert KEY not in str(request.url)  # kunci tidak pernah di URL (log, riwayat proxy)
    body = json.loads(request.content)
    assert body["systemInstruction"] == {"parts": [{"text": "SIS"}]}
    assert body["contents"] == [{"role": "user", "parts": [{"text": "TANYA"}]}]
    assert body["generationConfig"] == {
        "temperature": 0,
        "responseMimeType": "application/json",
        "responseJsonSchema": Out.model_json_schema(),
    }
    assert c.name == "gemini/gemini-uji"


def test_keluaran_salah_skema_diulang_sekali_dengan_pesan_galat() -> None:
    bodies: list[dict[str, Any]] = []
    replies = iter(['{"jawaban": "iye"}', '{"jawaban": "iye", "angka": 1}'])

    def handler(request: httpx.Request) -> httpx.Response:
        bodies.append(json.loads(request.content))
        return reply(next(replies))

    out = run(client(handler).generate(system="S", prompt="P", schema=Out))
    assert out.angka == 1
    second = bodies[1]["contents"]
    assert [c["role"] for c in second] == ["user", "model", "user"]
    assert "tidak sesuai skema" in second[2]["parts"][0]["text"]


def test_dua_kali_salah_skema_menjadi_llm_invalid_output() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        return reply("bukan json")

    with pytest.raises(LlmInvalidOutput, match="Gemini tidak sesuai skema"):
        run(client(handler).generate(system="S", prompt="P", schema=Out))


def test_429_dan_5xx_diulang_lalu_berhasil() -> None:
    codes = iter([429, 503])

    def handler(request: httpx.Request) -> httpx.Response:
        code = next(codes, 200)
        if code != 200:
            return httpx.Response(code, json={"error": {"message": "sibuk"}})
        return reply('{"jawaban": "a", "angka": 2}')

    assert run(client(handler).generate(system="S", prompt="P", schema=Out)).angka == 2


def test_galat_berulang_menjadi_llm_unavailable() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        raise httpx.ConnectError("putus")

    with pytest.raises(LlmUnavailable, match="tidak dapat dihubungi"):
        run(client(handler, retries=1).generate(system="S", prompt="P", schema=Out))


def test_4xx_langsung_ditolak_dengan_pesan_gemini() -> None:
    calls = 0

    def handler(request: httpx.Request) -> httpx.Response:
        nonlocal calls
        calls += 1
        return httpx.Response(400, json={"error": {"message": "API key not valid"}})

    with pytest.raises(LlmUnavailable, match=r"HTTP 400.*API key not valid"):
        run(client(handler).generate(system="S", prompt="P", schema=Out))
    assert calls == 1


def test_respons_diblokir_atau_tanpa_teks() -> None:
    def blocked(request: httpx.Request) -> httpx.Response:
        return httpx.Response(200, json={"promptFeedback": {"blockReason": "SAFETY"}})

    with pytest.raises(LlmInvalidOutput, match="SAFETY"):
        run(client(blocked).generate(system="S", prompt="P", schema=Out))

    def empty(request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            200, json={"candidates": [{"content": {"parts": []}, "finishReason": "MAX_TOKENS"}]}
        )

    with pytest.raises(LlmInvalidOutput, match="MAX_TOKENS"):
        run(client(empty).generate(system="S", prompt="P", schema=Out))


def test_bagian_pikiran_tidak_ikut_diparse() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        parts = [
            {"text": "menimbang...", "thought": True},
            {"text": '{"jawaban": "b", "angka": 3}'},
        ]
        return httpx.Response(200, json={"candidates": [{"content": {"parts": parts}}]})

    assert run(client(handler).generate(system="S", prompt="P", schema=Out)).angka == 3


def test_kunci_kosong_ditolak_dan_unload_tanpa_jaringan() -> None:
    with pytest.raises(LlmUnavailable, match="GEMINI_API_KEY"):
        GeminiClient("gemini-uji", "  ")

    def handler(request: httpx.Request) -> httpx.Response:
        raise AssertionError("unload tidak boleh memanggil jaringan")

    run(client(handler).unload())
