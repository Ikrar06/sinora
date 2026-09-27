"""Mesin tiruan untuk tes pipeline tanpa GPU, model, atau Ollama."""

from __future__ import annotations

import json
from collections.abc import Callable
from dataclasses import dataclass, field
from typing import Any

from pydantic import BaseModel

from sinora_ai.engines.base import LlmError, M

Responder = Callable[[str, str, type[BaseModel]], Any]
"""(system, prompt, schema) → dict/BaseModel untuk dijadikan keluaran, atau LlmError dilempar."""


@dataclass
class FakeLlm:
    responder: Responder
    name: str = "fake/llm"
    calls: list[tuple[str, str, str]] = field(default_factory=list)
    unloads: int = 0

    async def generate(self, *, system: str, prompt: str, schema: type[M]) -> M:
        self.calls.append((schema.__name__, system, prompt))
        out = self.responder(system, prompt, schema)
        if isinstance(out, LlmError):
            raise out
        if isinstance(out, BaseModel):
            return schema.model_validate(out.model_dump())
        return schema.model_validate(out)

    async def unload(self) -> None:
        self.unloads += 1

    def prompts_for(self, schema_name: str) -> list[dict[str, Any]]:
        return [json.loads(p) for s, _, p in self.calls if s == schema_name]
