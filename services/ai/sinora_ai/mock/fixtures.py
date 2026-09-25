"""Hasil mock dari fixture kontrak (SINORA_AI_CONTRACTS_DIR/fixtures)."""

from __future__ import annotations

import copy
import json
from functools import lru_cache
from pathlib import Path
from typing import Any


@lru_cache(maxsize=4)
def _load(path: Path) -> dict[str, Any]:
    data: dict[str, Any] = json.loads(path.read_text(encoding="utf-8"))
    return data


def ai_result(contracts_dir: Path, job_id: str, meeting_id: str) -> dict[str, Any]:
    """AiResult 2.0 dari fixture dengan job_id dan meeting_id diganti."""
    result = copy.deepcopy(_load(contracts_dir / "fixtures" / "ai_result.example.json"))
    result["job_id"] = job_id
    result["meeting_id"] = meeting_id
    return result
