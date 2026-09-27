"""Prompt berversi (`<nama>_v<n>.md`). Isian memakai `string.Template` (`$nama`), tanpa Jinja2.

Setiap tahap mencatat nama prompt yang dipakai di checkpoint-nya, dan perubahan prompt disertai
hasil tes regresi (`.claude/rules/ai.md`).
"""

from __future__ import annotations

from importlib.resources import files
from string import Template


def load(name: str) -> str:
    return files(__package__).joinpath(f"{name}.md").read_text(encoding="utf-8")


def render(name: str, **values: object) -> str:
    """Isi placeholder `$nama`; placeholder yang tidak diisi menjadi galat (KeyError)."""
    return Template(load(name)).substitute({k: str(v) for k, v in values.items()})
