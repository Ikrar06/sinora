"""Autentikasi kontrak 2.1 (B6.2): Bearer `AI_API_KEY` dari server web, JWT HS256 (`AI_JWT_SECRET`)
dari browser. `401 token_expired` hanya untuk JWT yang sah tetapi kedaluwarsa; selain itu
`401 token_invalid`."""

from __future__ import annotations

import hmac
import time
from collections.abc import Callable

import jwt
from fastapi import Depends, Request
from pydantic import ValidationError

from sinora_ai.config import JWT_MAX_TTL_S, Settings
from sinora_ai.errors import ApiError
from sinora_ai.schemas import Scope, TokenClaims

# Toleransi jam untuk token tanpa iat (exp - now tidak boleh melebihi 15 menit + toleransi).
CLOCK_SKEW_S = 30


def settings_dep(request: Request) -> Settings:
    settings: Settings = request.app.state.settings
    return settings


def _bearer(request: Request) -> str:
    header = request.headers.get("authorization", "")
    scheme, _, value = header.partition(" ")
    if scheme.lower() != "bearer" or not value.strip():
        raise ApiError(401, "token_invalid", "Header Authorization Bearer tidak ada.")
    return value.strip()


def decode_token(token: str, secret: str, now: float | None = None) -> TokenClaims:
    """Verifikasi JWT HS256 dan batas masa berlaku 15 menit. Tidak memeriksa scope."""
    current = time.time() if now is None else now
    try:
        payload = jwt.decode(
            token,
            secret,
            algorithms=["HS256"],
            options={"require": ["exp", "sub"], "verify_exp": False},
        )
    except jwt.InvalidTokenError as exc:
        raise ApiError(401, "token_invalid", "Token tidak valid.") from exc
    try:
        claims = TokenClaims.model_validate(payload)
    except ValidationError as exc:
        raise ApiError(401, "token_invalid", "Klaim token tidak sesuai kontrak.") from exc
    if claims.exp <= current:
        raise ApiError(401, "token_expired", "Token kedaluwarsa. Minta token baru ke web.")
    if claims.iat is not None:
        too_long = claims.exp - claims.iat > JWT_MAX_TTL_S
    else:
        too_long = claims.exp - current > JWT_MAX_TTL_S + CLOCK_SKEW_S
    if too_long:
        raise ApiError(401, "token_invalid", "Masa berlaku token lebih dari 15 menit.")
    return claims


def check_scope(claims: TokenClaims, scope: Scope) -> None:
    if claims.scope != scope:
        raise ApiError(403, "token_scope", f"Token ini bukan untuk scope {scope}.")


def check_meeting(claims: TokenClaims, meeting_id: str) -> None:
    if claims.sub != meeting_id:
        raise ApiError(403, "forbidden_meeting", "Token tidak berlaku untuk rapat ini.")


def jwt_header(scope: Scope) -> Callable[..., TokenClaims]:
    """Dependensi FastAPI: JWT dari header Authorization dengan scope tertentu."""

    def dependency(request: Request, settings: Settings = Depends(settings_dep)) -> TokenClaims:
        claims = decode_token(_bearer(request), settings.jwt_secret)
        check_scope(claims, scope)
        return claims

    return dependency


def _is_api_key(value: str, settings: Settings) -> bool:
    return hmac.compare_digest(value.encode(), settings.api_key.encode())


def require_api_key(request: Request, settings: Settings = Depends(settings_dep)) -> None:
    """Dependensi FastAPI: Bearer AI_API_KEY dari server web."""
    if not _is_api_key(_bearer(request), settings):
        raise ApiError(401, "token_invalid", "Kunci API server tidak cocok.")


def jwt_or_api_key(scope: Scope) -> Callable[..., TokenClaims | None]:
    """Dependensi FastAPI: Bearer AI_API_KEY (server, hasil None) atau JWT dengan scope tertentu."""

    def dependency(
        request: Request, settings: Settings = Depends(settings_dep)
    ) -> TokenClaims | None:
        value = _bearer(request)
        if _is_api_key(value, settings):
            return None
        claims = decode_token(value, settings.jwt_secret)
        check_scope(claims, scope)
        return claims

    return dependency
