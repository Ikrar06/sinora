"""Klien Ollama lokal (R5.4 sampai R5.7, ADR-002): keluaran terstruktur JSON schema.

- `POST /api/chat` dengan `format` = JSON schema dari model Pydantic, `think: false`,
  `options.temperature` dan `options.num_ctx` dari konfigurasi, `stream: false`.
- Galat jaringan, timeout, atau HTTP 5xx diulang `retries` kali dengan jeda naik, lalu
  `LlmUnavailable`.
- Keluaran yang bukan JSON atau tidak lolos skema diulang **sekali** dengan pesan galatnya,
  lalu `LlmInvalidOutput`.
- Selama tahap berjalan model dibiarkan termuat (`keep_alive` = `stage_keep_alive`);
  `unload()` dipanggil di akhir tahap dengan `keep_alive: 0` agar VRAM lepas (R5.9).

Tidak ada panggilan ke layanan AI eksternal: `base_url` default `http://127.0.0.1:11434`. Penyedia
eksternal opsional ada di `gemini_client.py` (ADR-006, di luar Brida).
"""

from __future__ import annotations

import asyncio
import json
import logging
from typing import Any

import httpx
from pydantic import ValidationError

from sinora_ai.engines.base import LlmInvalidOutput, LlmUnavailable, M

log = logging.getLogger(__name__)


class OllamaClient:
    def __init__(
        self,
        model: str,
        base_url: str = "http://127.0.0.1:11434",
        *,
        temperature: float = 0.0,
        num_ctx: int = 16384,
        think: bool = False,
        timeout_seconds: float = 300.0,
        retries: int = 2,
        backoff_seconds: float = 1.0,
        stage_keep_alive: str = "10m",
        transport: httpx.AsyncBaseTransport | None = None,
    ) -> None:
        self.model = model
        self.name = f"ollama/{model}"
        self._base = base_url.rstrip("/")
        self._options = {"temperature": temperature, "num_ctx": num_ctx}
        self._think = think
        self._timeout = timeout_seconds
        self._retries = retries
        self._backoff = backoff_seconds
        self._keep_alive = stage_keep_alive
        self._transport = transport

    def _client(self) -> httpx.AsyncClient:
        return httpx.AsyncClient(timeout=self._timeout, transport=self._transport)

    async def generate(self, *, system: str, prompt: str, schema: type[M]) -> M:
        messages: list[dict[str, str]] = [
            {"role": "system", "content": system},
            {"role": "user", "content": prompt},
        ]
        json_schema = schema.model_json_schema()
        content = await self._chat(messages, json_schema)
        try:
            return _parse(content, schema)
        except (ValueError, ValidationError) as first:
            log.warning("keluaran LLM tidak valid, diulang sekali: %s", _short(first))
            messages += [
                {"role": "assistant", "content": content},
                {
                    "role": "user",
                    "content": (
                        "Keluaran sebelumnya tidak sesuai skema JSON: "
                        f"{_short(first)}. Balas ulang hanya dengan JSON yang sesuai skema."
                    ),
                },
            ]
            content = await self._chat(messages, json_schema)
            try:
                return _parse(content, schema)
            except (ValueError, ValidationError) as second:
                raise LlmInvalidOutput(
                    f"Keluaran LLM tidak sesuai skema: {_short(second)}"
                ) from second

    async def unload(self) -> None:
        payload = {"model": self.model, "keep_alive": 0}
        try:
            async with self._client() as client:
                await client.post(f"{self._base}/api/generate", json=payload)
        except httpx.HTTPError as exc:  # pelepasan gagal tidak menggagalkan job
            log.warning("gagal melepas model %s: %s", self.model, exc)

    async def _chat(self, messages: list[dict[str, str]], json_schema: dict[str, Any]) -> str:
        payload = {
            "model": self.model,
            "messages": messages,
            "stream": False,
            "format": json_schema,
            "think": self._think,
            "options": self._options,
            "keep_alive": self._keep_alive,
        }
        last: str = ""
        for attempt in range(self._retries + 1):
            if attempt:
                await asyncio.sleep(self._backoff * 2 ** (attempt - 1))
            try:
                async with self._client() as client:
                    response = await client.post(f"{self._base}/api/chat", json=payload)
            except httpx.HTTPError as exc:
                last = f"{type(exc).__name__}: {exc}"
                continue
            if response.status_code >= 500:
                last = f"HTTP {response.status_code}: {response.text[:200]}"
                continue
            if response.status_code >= 400:
                raise LlmUnavailable(
                    f"Ollama menolak permintaan (HTTP {response.status_code}): "
                    f"{response.text[:200]}"
                )
            try:
                body = response.json()
                content = body["message"]["content"]
            except (ValueError, KeyError, TypeError) as exc:
                raise LlmInvalidOutput(f"Respons Ollama tidak dikenali: {exc}") from exc
            if not isinstance(content, str):
                raise LlmInvalidOutput("Respons Ollama tanpa teks.")
            return content
        raise LlmUnavailable(f"Ollama tidak dapat dihubungi di {self._base} ({last}).")


def _parse(content: str, schema: type[M]) -> M:
    return schema.model_validate(json.loads(content))


def _short(exc: Exception) -> str:
    return " ".join(str(exc).split())[:300]
