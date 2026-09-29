"""Permukaan publik mode real (dipakai lewat Funnel/tunnel): semua endpoint HTTP selain
/v1/health menolak permintaan tanpa kredensial, dan halaman dokumentasi otomatis mati."""

from __future__ import annotations

import re
from pathlib import Path

import pytest
from starlette.routing import Route

from tests.conftest import CallbackRecorder, FakeMedia, app_client


def _routes(app: object) -> list[tuple[str, str]]:
    """Semua rute HTTP, termasuk yang ada di router tersertakan (FastAPI `_IncludedRouter`)."""
    out = []
    stack = list(app.routes)  # type: ignore[attr-defined]
    while stack:
        route = stack.pop()
        inner = getattr(route, "original_router", None)
        if inner is not None:
            stack.extend(inner.routes)
        elif isinstance(route, Route) and route.methods:
            for method in sorted(route.methods - {"HEAD", "OPTIONS"}):
                out.append((method, route.path))
    return out


def test_semua_endpoint_kecuali_health_butuh_kredensial(tmp_path: Path) -> None:
    with app_client(tmp_path, CallbackRecorder(), command_runner=FakeMedia(), mode="real") as c:
        routes = _routes(c.app)
        assert ("GET", "/v1/health") in routes
        assert len(routes) >= 10  # uploads, parts, complete, playback, jobs, status, hasil, retry
        for method, path in routes:
            url = re.sub(r"\{[^}]+\}", "x1", path)
            r = c.request(method, url, json={} if method in ("POST", "PUT") else None)
            if path == "/v1/health":
                assert r.status_code == 200
            else:
                assert r.status_code == 401, (method, path, r.status_code)
                assert r.json()["error"]["code"] in ("token_invalid", "unauthorized"), path


@pytest.mark.parametrize("path", ["/docs", "/redoc", "/openapi.json"])
def test_dokumentasi_otomatis_mati_di_mode_real(tmp_path: Path, path: str) -> None:
    with app_client(tmp_path, CallbackRecorder(), command_runner=FakeMedia(), mode="real") as c:
        assert c.get(path).status_code == 404
    with app_client(tmp_path / "mock", CallbackRecorder()) as c:  # mock (pengembangan) tetap ada
        assert c.get(path).status_code == 200
