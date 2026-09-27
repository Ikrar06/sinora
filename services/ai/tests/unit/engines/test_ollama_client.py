from __future__ import annotations

import asyncio
import json
from typing import Any

import httpx
import pytest
from pydantic import BaseModel

from sinora_ai.engines.base import LlmInvalidOutput, LlmUnavailable
from sinora_ai.llm.ollama_client import OllamaClient


class Out(BaseModel):
    jawaban: str
    angka: int


def client(handler: Any, **kw: Any) -> OllamaClient:
    return OllamaClient(
        "qwen3.5:9b",
        "http://ollama.test:11434/",
        transport=httpx.MockTransport(handler),
        backoff_seconds=0,
        **kw,
    )


def chat_reply(content: str) -> httpx.Response:
    return httpx.Response(200, json={"message": {"role": "assistant", "content": content}})


def run(coro: Any) -> Any:
    return asyncio.run(coro)


def test_permintaan_sesuai_adr002_dan_keluaran_terstruktur() -> None:
    seen: list[dict[str, Any]] = []

    def handler(request: httpx.Request) -> httpx.Response:
        assert request.url == "http://ollama.test:11434/api/chat"
        seen.append(json.loads(request.content))
        return chat_reply('{"jawaban": "iye", "angka": 174}')

    c = client(handler, temperature=0, num_ctx=16384)
    out = run(c.generate(system="SIS", prompt="TANYA", schema=Out))
    assert out == Out(jawaban="iye", angka=174)
    body = seen[0]
    assert body["model"] == "qwen3.5:9b"
    assert body["stream"] is False
    assert body["think"] is False
    assert body["options"] == {"temperature": 0, "num_ctx": 16384}
    assert body["format"] == Out.model_json_schema()
    assert body["messages"] == [
        {"role": "system", "content": "SIS"},
        {"role": "user", "content": "TANYA"},
    ]
    assert body["keep_alive"] == "10m"
    assert c.name == "ollama/qwen3.5:9b"


def test_keluaran_tidak_valid_diulang_sekali_dengan_pesan_galat() -> None:
    replies = iter(['{"jawaban": "iye"}', '{"jawaban": "iye", "angka": 3}'])
    seen: list[dict[str, Any]] = []

    def handler(request: httpx.Request) -> httpx.Response:
        seen.append(json.loads(request.content))
        return chat_reply(next(replies))

    out = run(client(handler).generate(system="s", prompt="p", schema=Out))
    assert out.angka == 3
    retry_msgs = seen[1]["messages"]
    assert retry_msgs[2] == {"role": "assistant", "content": '{"jawaban": "iye"}'}
    assert "tidak sesuai skema" in retry_msgs[3]["content"]


def test_keluaran_tetap_tidak_valid_jadi_llm_invalid_output() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        return chat_reply("bukan json")

    with pytest.raises(LlmInvalidOutput, match="tidak sesuai skema"):
        run(client(handler).generate(system="s", prompt="p", schema=Out))


def test_respons_tanpa_message() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        return httpx.Response(200, json={"done": True})

    with pytest.raises(LlmInvalidOutput, match="tidak dikenali"):
        run(client(handler).generate(system="s", prompt="p", schema=Out))
    with pytest.raises(LlmInvalidOutput, match="tanpa teks"):
        run(
            client(lambda r: httpx.Response(200, json={"message": {"content": 5}})).generate(
                system="s", prompt="p", schema=Out
            )
        )


def test_galat_server_diulang_lalu_berhasil() -> None:
    replies = iter([httpx.Response(503, text="sibuk"), chat_reply('{"jawaban": "a", "angka": 1}')])
    out = run(client(lambda r: next(replies)).generate(system="s", prompt="p", schema=Out))
    assert out.angka == 1


def test_server_mati_jadi_llm_unavailable() -> None:
    calls = 0

    def handler(request: httpx.Request) -> httpx.Response:
        nonlocal calls
        calls += 1
        raise httpx.ConnectError("ditolak", request=request)

    with pytest.raises(LlmUnavailable, match="tidak dapat dihubungi"):
        run(client(handler, retries=2).generate(system="s", prompt="p", schema=Out))
    assert calls == 3


def test_galat_4xx_langsung_llm_unavailable() -> None:
    calls = 0

    def handler(request: httpx.Request) -> httpx.Response:
        nonlocal calls
        calls += 1
        return httpx.Response(404, text="model tidak ada")

    with pytest.raises(LlmUnavailable, match="HTTP 404"):
        run(client(handler).generate(system="s", prompt="p", schema=Out))
    assert calls == 1


def test_unload_keep_alive_nol_dan_galat_diabaikan() -> None:
    seen: list[tuple[str, dict[str, Any]]] = []

    def handler(request: httpx.Request) -> httpx.Response:
        seen.append((request.url.path, json.loads(request.content)))
        return httpx.Response(200, json={})

    run(client(handler).unload())
    assert seen == [("/api/generate", {"model": "qwen3.5:9b", "keep_alive": 0})]

    def broken(request: httpx.Request) -> httpx.Response:
        raise httpx.ConnectError("mati", request=request)

    run(client(broken).unload())  # tidak melempar
