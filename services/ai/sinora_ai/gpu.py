"""Manajemen GPU (R5.9): muat dan lepas model, pencatat VRAM. torch diimpor malas.

Belum dipakai model sungguhan di B-M1-02; orchestrator sudah mencatat VRAM sebelum dan sesudah
setiap tahap. Tanpa torch atau CUDA, semua fungsi tetap berjalan dan VRAM dicatat `n/a`.
"""

from __future__ import annotations

import gc
import importlib
import logging
from collections.abc import Callable, Iterator
from contextlib import contextmanager
from dataclasses import dataclass
from typing import Any, TypeVar

log = logging.getLogger(__name__)
T = TypeVar("T")
_MIB = 1024 * 1024


@dataclass(frozen=True)
class Vram:
    device: str
    free_mib: int
    total_mib: int
    peak_mib: int

    @property
    def used_mib(self) -> int:
        return self.total_mib - self.free_mib


def _torch() -> Any | None:
    try:
        return importlib.import_module("torch")
    except ImportError:
        return None


def cuda_available() -> bool:
    torch = _torch()
    return bool(torch is not None and torch.cuda.is_available())


def vram() -> Vram | None:
    """VRAM GPU 0 saat ini, atau None bila torch/CUDA tidak ada."""
    torch = _torch()
    if torch is None or not torch.cuda.is_available():
        return None
    free, total = torch.cuda.mem_get_info()
    peak = torch.cuda.max_memory_allocated()
    return Vram(torch.cuda.get_device_name(0), free // _MIB, total // _MIB, peak // _MIB)


def log_vram(tag: str) -> Vram | None:
    info = vram()
    if info is None:
        log.info("VRAM %s: n/a", tag)
    else:
        log.info(
            "VRAM %s: terpakai %s MiB dari %s MiB, puncak proses %s MiB",
            tag,
            info.used_mib,
            info.total_mib,
            info.peak_mib,
        )
    return info


def release() -> None:
    """Lepas memori setelah tahap: gc, lalu kosongkan cache CUDA dan reset puncak bila ada."""
    gc.collect()
    torch = _torch()
    if torch is not None and torch.cuda.is_available():
        torch.cuda.empty_cache()
        torch.cuda.reset_peak_memory_stats()


@contextmanager
def loaded(loader: Callable[[], T], name: str) -> Iterator[T]:
    """Muat model, catat VRAM, lalu lepas saat keluar blok (juga saat galat)."""
    log_vram(f"sebelum muat {name}")
    model: T | None = loader()
    try:
        log_vram(f"setelah muat {name}")
        assert model is not None
        yield model
    finally:
        del model
        release()
        log_vram(f"setelah lepas {name}")


def is_oom(exc: BaseException) -> bool:
    """CUDA out of memory (torch.cuda.OutOfMemoryError atau pesan serupa) atau MemoryError."""
    if isinstance(exc, MemoryError):
        return True
    return "out of memory" in str(exc).lower()
