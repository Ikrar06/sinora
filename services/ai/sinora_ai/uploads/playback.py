"""Sajian berkas pemutar: Range (satu rentang), ETag, Last-Modified, If-None-Match, If-Range."""

from __future__ import annotations

from collections.abc import Iterator
from email.utils import formatdate
from pathlib import Path

from starlette.requests import Request
from starlette.responses import Response, StreamingResponse

from sinora_ai.errors import ApiError
from sinora_ai.uploads.ranges import parse_range


def _iter_file(path: Path, start: int, length: int) -> Iterator[bytes]:
    with path.open("rb") as src:
        src.seek(start)
        remaining = length
        while remaining > 0:
            chunk = src.read(min(64 * 1024, remaining))
            if not chunk:
                break
            remaining -= len(chunk)
            yield chunk


def _etag_matches(header: str, etag: str) -> bool:
    candidates = [c.strip().removeprefix("W/") for c in header.split(",")]
    return "*" in candidates or etag in candidates


def serve_file(request: Request, path: Path, media_type: str, etag_value: str | None) -> Response:
    stat = path.stat()
    size = stat.st_size
    etag = f'"{etag_value}"' if etag_value else None
    last_modified = formatdate(stat.st_mtime, usegmt=True)
    headers = {
        "Accept-Ranges": "bytes",
        "Last-Modified": last_modified,
        "Cache-Control": "private, no-cache",
    }
    if etag:
        headers["ETag"] = etag

    if_none_match = request.headers.get("if-none-match")
    if etag and if_none_match and _etag_matches(if_none_match, etag):
        return Response(status_code=304, headers=headers)

    range_header = request.headers.get("range")
    if_range = request.headers.get("if-range")
    if range_header and if_range and if_range.strip() not in (etag, last_modified):
        range_header = None  # berkas berubah sejak klien menyimpan potongan: kirim utuh

    try:
        span = parse_range(range_header, size)
    except ApiError:
        return Response(status_code=416, headers={**headers, "Content-Range": f"bytes */{size}"})
    if span is None:
        headers["Content-Length"] = str(size)
        return StreamingResponse(_iter_file(path, 0, size), media_type=media_type, headers=headers)
    start, end = span
    length = end - start + 1
    headers["Content-Range"] = f"bytes {start}-{end}/{size}"
    headers["Content-Length"] = str(length)
    return StreamingResponse(
        _iter_file(path, start, length), status_code=206, media_type=media_type, headers=headers
    )
