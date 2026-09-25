"""Pembuat JWT uji untuk pengembangan. Di produksi, web yang menerbitkan token.

Pemakaian: AI_SHARED_SECRET=... uv run python -m sinora_ai.devtoken upload <meeting_id> [--ttl 900]
"""

from __future__ import annotations

import argparse
import os
import sys
import time
from collections.abc import Sequence

import jwt

from sinora_ai.config import JWT_MAX_TTL_S


def make(secret: str, scope: str, meeting_id: str, ttl: int, now: int | None = None) -> str:
    issued = int(time.time()) if now is None else now
    claims = {"sub": meeting_id, "scope": scope, "iat": issued, "exp": issued + ttl}
    return jwt.encode(claims, secret, algorithm="HS256")


def main(argv: Sequence[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Buat JWT uji untuk layanan AI SINORA.")
    parser.add_argument("scope", choices=["upload", "live", "playback"])
    parser.add_argument("meeting_id")
    parser.add_argument("--ttl", type=int, default=JWT_MAX_TTL_S, help="detik, maks 900")
    args = parser.parse_args(argv)
    secret = os.environ.get("AI_SHARED_SECRET", "")
    if not secret:
        print("AI_SHARED_SECRET belum di-set.", file=sys.stderr)
        return 2
    if not 0 < args.ttl <= JWT_MAX_TTL_S:
        print("--ttl harus 1 sampai 900 detik.", file=sys.stderr)
        return 2
    print(make(secret, args.scope, args.meeting_id, args.ttl))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
