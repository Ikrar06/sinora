"""`Embedder` nyata: sentence-transformers (BGE-M3 atau multilingual-e5) di CPU (R5.5).

Vektor dinormalisasi (kosinus = hasil kali titik). Model dari cache Hugging Face
(`HF_HUB_OFFLINE=1`). Diimpor malas lewat `engines/factory.py`.
"""

from __future__ import annotations

import importlib
from collections.abc import Sequence
from typing import Any


class SentenceTransformerEmbedder:
    def __init__(self, model: str, *, device: str = "cpu", batch_size: int = 16) -> None:
        st: Any = importlib.import_module("sentence_transformers")
        self.name = model
        self._model = st.SentenceTransformer(model, device=device)
        self._batch_size = batch_size

    def embed(self, texts: Sequence[str]) -> list[list[float]]:
        if not texts:
            return []
        vectors = self._model.encode(
            list(texts), batch_size=self._batch_size, normalize_embeddings=True
        )
        return [[float(x) for x in v] for v in vectors]
