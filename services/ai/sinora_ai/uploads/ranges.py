"""Header Range satu rentang (RFC 9110) untuk playback."""

from __future__ import annotations

import re

from sinora_ai.errors import ApiError

_RANGE = re.compile(r"^bytes=(\d*)-(\d*)$")


def parse_range(header: str | None, size: int) -> tuple[int, int] | None:
    """Kembalikan (awal, akhir) inklusif, atau None jika tanpa Range. Rentang tak valid → 416."""
    if header is None or not header.strip():
        return None
    match = _RANGE.match(header.strip())
    if match is None or size == 0:
        raise ApiError(416, "range_not_satisfiable", "Range tidak valid.")
    first, last = match.groups()
    if first == "" and last == "":
        raise ApiError(416, "range_not_satisfiable", "Range tidak valid.")
    if first == "":
        length = int(last)
        if length == 0:
            raise ApiError(416, "range_not_satisfiable", "Range tidak valid.")
        return max(size - length, 0), size - 1
    start = int(first)
    end = size - 1 if last == "" else min(int(last), size - 1)
    if start >= size or start > end:
        raise ApiError(416, "range_not_satisfiable", "Range di luar ukuran berkas.")
    return start, end
