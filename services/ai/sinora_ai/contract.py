"""Validasi terhadap skema kontrak saat runtime (R5.8), dari SINORA_AI_CONTRACTS_DIR."""

from __future__ import annotations

import json
from functools import lru_cache
from pathlib import Path
from typing import Any

from jsonschema import Draft202012Validator
from referencing import Registry, Resource

REQUIRED_FILES = ("schemas/ai_result.schema.json", "fixtures/ai_result.example.json")


def missing_contract_files(contracts_dir: Path) -> list[str]:
    """Berkas kontrak wajib yang tidak ada (kosong berarti lengkap)."""
    return [name for name in REQUIRED_FILES if not (contracts_dir / name).is_file()]


@lru_cache(maxsize=4)
def _validator(contracts_dir: Path, schema_file: str) -> Draft202012Validator:
    resources = []
    for path in sorted((contracts_dir / "schemas").glob("*.schema.json")):
        schema = json.loads(path.read_text(encoding="utf-8"))
        resource = Resource.from_contents(schema)
        resources += [(schema["$id"], resource), (path.name, resource)]
    schema = json.loads((contracts_dir / "schemas" / schema_file).read_text(encoding="utf-8"))
    return Draft202012Validator(
        schema,
        registry=Registry().with_resources(resources),
        format_checker=Draft202012Validator.FORMAT_CHECKER,
    )


def schema_errors(instance: Any, contracts_dir: Path, schema_file: str) -> list[str]:
    validator = _validator(contracts_dir.resolve(), schema_file)
    errors = sorted(validator.iter_errors(instance), key=lambda e: list(e.path))
    return [f"{'/'.join(str(p) for p in e.path) or '(akar)'}: {e.message}" for e in errors]
