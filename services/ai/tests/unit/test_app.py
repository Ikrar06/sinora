import json
from pathlib import Path

import pytest
from fastapi.testclient import TestClient
from jsonschema import Draft202012Validator

from sinora_ai import schemas
from sinora_ai.api.main import create_app
from sinora_ai.config import Settings
from tests.conftest import (
    APP_URL,
    CONTRACTS,
    CallbackRecorder,
    app_client,
    make_settings,
    make_token,
    openapi,
)


def test_health_sesuai_openapi(client: TestClient) -> None:
    r = client.get("/v1/health")
    assert r.status_code == 200
    schema = openapi()["paths"]["/v1/health"]["get"]["responses"]["200"]["content"][
        "application/json"
    ]["schema"]
    Draft202012Validator(schema).validate(r.json())
    assert r.json()["mode"] == "mock"
    assert r.json()["device"] == "cpu"


def test_cors_hanya_app_url(client: TestClient) -> None:
    preflight = {
        "Access-Control-Request-Method": "PUT",
        "Access-Control-Request-Headers": "authorization,content-type",
    }
    ok = client.options("/v1/uploads/upl_x/parts/1", headers={"Origin": APP_URL, **preflight})
    assert ok.status_code == 200
    assert ok.headers["access-control-allow-origin"] == APP_URL
    bad = client.options("/v1/uploads", headers={"Origin": "http://evil.test", **preflight})
    assert "access-control-allow-origin" not in bad.headers
    simple = client.get("/v1/health", headers={"Origin": APP_URL})
    assert simple.headers["access-control-allow-origin"] == APP_URL
    assert "Content-Range" in simple.headers["access-control-expose-headers"]


def test_backend_pipeline_wajib_mode_real(tmp_path: Path) -> None:
    with pytest.raises(RuntimeError, match="wajib SINORA_AI_MODE=real"):
        create_app(make_settings(tmp_path, jobs_backend="pipeline", redis_url="redis://x:1/0"))


def test_backend_pipeline_wajib_redis_url_tanpa_default(tmp_path: Path) -> None:
    with pytest.raises(RuntimeError, match="butuh REDIS_URL"):
        create_app(make_settings(tmp_path, jobs_backend="pipeline", mode="real"))


def test_kontrak_tidak_ada_menolak_start(tmp_path: Path) -> None:
    with pytest.raises(RuntimeError, match="Berkas kontrak tidak ditemukan"):
        create_app(make_settings(tmp_path, contracts_dir=tmp_path / "tidak-ada"))


def test_mode_real_butuh_ffmpeg(tmp_path: Path) -> None:
    with pytest.raises(RuntimeError, match="butuh ffmpeg-tidak-ada"):
        create_app(make_settings(tmp_path, mode="real", ffmpeg_bin="ffmpeg-tidak-ada"))


def test_settings_dari_env(monkeypatch: pytest.MonkeyPatch, tmp_path: Path) -> None:
    monkeypatch.setenv("AI_API_KEY", "k")
    monkeypatch.setenv("AI_JWT_SECRET", "j")
    monkeypatch.setenv("AI_CALLBACK_SECRET", "c")
    monkeypatch.setenv("APP_URL", "https://sinora.example.go.id/")
    monkeypatch.setenv("SINORA_AI_DATA_DIR", str(tmp_path))
    monkeypatch.setenv("SINORA_AI_MOCK_STAGE_SECONDS", "0.5")
    cfg = Settings()
    assert cfg.allowed_origin == "https://sinora.example.go.id"
    assert cfg.data_dir == tmp_path
    assert cfg.mock_stage_seconds == 0.5


@pytest.mark.parametrize(
    ("model", "fixture"),
    [
        (schemas.UploadCreateRequest, "upload_create_request.example.json"),
        (schemas.UploadStatus, "upload_status_receiving.example.json"),
        (schemas.UploadStatus, "upload_status_ready.example.json"),
        (schemas.AiJobRequest, "ai_job_request.example.json"),
        (schemas.AiJobStatus, "ai_job_status.example.json"),
        (schemas.TokenClaims, "ai_token_claims.example.json"),
    ],
)
def test_model_menerima_fixture_kontrak(model: type, fixture: str) -> None:
    data = json.loads((CONTRACTS / "fixtures" / fixture).read_text(encoding="utf-8"))
    model.model_validate(data)  # type: ignore[attr-defined]


# ---------- AI_CORS_ORIGINS: origin web tambahan lewat konfigurasi, bukan kode ----------


def test_origin_bawaan_hanya_app_url(tmp_path: Path) -> None:
    cfg = make_settings(tmp_path)
    assert cfg.allowed_origins == [APP_URL]  # tanpa daftar bawaan di kode


def test_cors_origins_dari_env_digabung_tanpa_duplikat(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    for key, value in {"AI_API_KEY": "k", "AI_JWT_SECRET": "j", "AI_CALLBACK_SECRET": "c"}.items():
        monkeypatch.setenv(key, value)
    monkeypatch.setenv("APP_URL", "http://localhost:8000/")
    monkeypatch.setenv(
        "AI_CORS_ORIGINS",
        " https://web.example.ts.net/ ,http://localhost:8000, ,http://100.64.0.1:8000",
    )
    monkeypatch.setenv("SINORA_AI_DATA_DIR", str(tmp_path))
    assert Settings().allowed_origins == [
        "http://localhost:8000",  # APP_URL pertama
        "https://web.example.ts.net",  # garis miring akhir dibuang
        "http://100.64.0.1:8000",  # duplikat APP_URL dan entri kosong dilewati
    ]


@pytest.mark.parametrize(
    "bad", ["*", "https://*.example.com", "web.example.com", "https://a.test/path", "ftp://a.test"]
)
def test_cors_origins_tidak_valid_ditolak_saat_start(tmp_path: Path, bad: str) -> None:
    with pytest.raises(ValueError, match="AI_CORS_ORIGINS"):
        make_settings(tmp_path, cors_origins=bad)


def test_cors_dan_websocket_mengikuti_daftar_origin(tmp_path: Path) -> None:
    extra = "https://web.example.ts.net"
    with app_client(tmp_path, CallbackRecorder(), cors_origins=extra) as c:
        pre = {"Access-Control-Request-Method": "POST"}
        for origin in (APP_URL, extra):
            r = c.options("/v1/uploads", headers={"Origin": origin, **pre})
            assert r.headers["access-control-allow-origin"] == origin
        bad = c.options("/v1/uploads", headers={"Origin": "http://evil.test", **pre})
        assert "access-control-allow-origin" not in bad.headers
        with c.websocket_connect(f"/v1/live?token={make_token(scope='live')}",
                                 headers={"origin": extra}) as ws:  # fmt: skip
            assert ws.receive_json()["type"] == "ready"
