"""Klien Gemini API (opsional, ADR-006): **hanya untuk instalasi di luar Brida**.

Mengirim teks (prompt tahap LLM berisi transkrip) ke Google. Audio, ASR, diarisasi, dan
embedding tetap lokal. Dipakai hanya bila `llm.provider: gemini` **dan** instalasi
mengizinkan LLM eksternal (`SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya`, lihat `llm/policy.py`).

- `POST {base}/models/{model}:generateContent` dengan header `x-goog-api-key`,
  `generationConfig.responseMimeType = application/json` dan `responseJsonSchema` dari model
  Pydantic, `temperature` dari konfigurasi.
- Galat jaringan, timeout, HTTP 429, atau 5xx diulang `retries` kali dengan jeda naik, lalu
  `LlmUnavailable`. HTTP 4xx lain (kunci salah, model tidak ada) langsung `LlmUnavailable`.
- Keluaran yang bukan JSON atau tidak lolos skema diulang **sekali** dengan pesan galatnya,
  lalu `LlmInvalidOutput` (sama dengan `OllamaClient`).
- `unload()` tidak melakukan apa-apa: tidak ada model di VRAM lokal.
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

DEFAULT_BASE_URL = "https://generativelanguage.googleapis.com/v1beta"


class GeminiClient:
    def __init__(
        self,
        model: str,
        api_key: str,
        base_url: str = DEFAULT_BASE_URL,
        *,
        temperature: float = 0.0,
        timeout_seconds: float = 300.0,
        retries: int = 2,
        backoff_seconds: float = 2.0,
        transport: httpx.AsyncBaseTransport | None = None,
    ) -> None:
        if not api_key.strip():
            raise LlmUnavailable("GEMINI_API_KEY kosong; isi di ai.env.")
        self.model = model
        self.name = f"gemini/{model}"
        self._key = api_key.strip()
        self._base = base_url.rstrip("/")
        self._temperature = temperature
        self._timeout = timeout_seconds
        self._retries = retries
        self._backoff = backoff_seconds
        self._transport = transport

    def _client(self) -> httpx.AsyncClient:
        return httpx.AsyncClient(timeout=self._timeout, transport=self._transport)

    async def generate(self, *, system: str, prompt: str, schema: type[M]) -> M:
        contents: list[dict[str, Any]] = [{"role": "user", "parts": [{"text": prompt}]}]
        json_schema = schema.model_json_schema()
        content = await self._generate(system, contents, json_schema)
        try:
            return _parse(content, schema)
        except (ValueError, ValidationError) as first:
            log.warning("keluaran Gemini tidak valid, diulang sekali: %s", _short(first))
            contents += [
                {"role": "model", "parts": [{"text": content}]},
                {
                    "role": "user",
                    "parts": [
                        {
                            "text": (
                                "Keluaran sebelumnya tidak sesuai skema JSON: "
                                f"{_short(first)}. Balas ulang hanya dengan JSON yang sesuai "
                                "skema."
                            )
                        }
                    ],
                },
            ]
            content = await self._generate(system, contents, json_schema)
            try:
                return _parse(content, schema)
            except (ValueError, ValidationError) as second:
                raise LlmInvalidOutput(
                    f"Keluaran Gemini tidak sesuai skema: {_short(second)}"
                ) from second

    async def unload(self) -> None:
        return None

    async def _generate(
        self, system: str, contents: list[dict[str, Any]], json_schema: dict[str, Any]
    ) -> str:
        payload = {
            "systemInstruction": {"parts": [{"text": system}]},
            "contents": contents,
            "generationConfig": {
                "temperature": self._temperature,
                "responseMimeType": "application/json",
                "responseJsonSchema": json_schema,
            },
        }
        url = f"{self._base}/models/{self.model}:generateContent"
        headers = {"x-goog-api-key": self._key}
        last = ""
        for attempt in range(self._retries + 1):
            if attempt:
                await asyncio.sleep(self._backoff * 2 ** (attempt - 1))
            try:
                async with self._client() as client:
                    response = await client.post(url, json=payload, headers=headers)
            except httpx.HTTPError as exc:
                last = type(exc).__name__  # pesan httpx bisa memuat URL; kunci ada di header
                continue
            if response.status_code == 429 or response.status_code >= 500:
                last = f"HTTP {response.status_code}: {_error_message(response)}"
                continue
            if response.status_code >= 400:
                raise LlmUnavailable(
                    f"Gemini menolak permintaan (HTTP {response.status_code}): "
                    f"{_error_message(response)}"
                )
            return _text(response)
        raise LlmUnavailable(f"Gemini tidak dapat dihubungi ({last}).")


def _text(response: httpx.Response) -> str:
    try:
        body = response.json()
    except ValueError as exc:
        raise LlmInvalidOutput(f"Respons Gemini bukan JSON: {exc}") from exc
    candidates = body.get("candidates") if isinstance(body, dict) else None
    if not candidates:
        reason = (body.get("promptFeedback") or {}).get("blockReason") if body else None
        raise LlmInvalidOutput(f"Respons Gemini tanpa kandidat (blockReason: {reason}).")
    first = candidates[0] if isinstance(candidates[0], dict) else {}
    parts = (first.get("content") or {}).get("parts") or []
    text = "".join(p.get("text", "") for p in parts if isinstance(p, dict) and not p.get("thought"))
    if not text:
        raise LlmInvalidOutput(
            f"Respons Gemini tanpa teks (finishReason: {first.get('finishReason')})."
        )
    return text


def _error_message(response: httpx.Response) -> str:
    try:
        message = response.json()["error"]["message"]
    except (ValueError, KeyError, TypeError):
        message = response.text
    return " ".join(str(message).split())[:200]


def _parse(content: str, schema: type[M]) -> M:
    return schema.model_validate(json.loads(content))


def _short(exc: Exception) -> str:
    return " ".join(str(exc).split())[:300]
