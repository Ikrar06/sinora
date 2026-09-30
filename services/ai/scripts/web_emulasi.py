"""Emulasi alur web → layanan AI sesuai kontrak 2.1 (web belum punya klien AI).

Pemakaian (dari services/ai, supaya jwt/httpx/jsonschema tersedia):
  uv run python ~/sinora-lab/scripts/web_emulasi.py --audio X.wav --out laporan.json [--base URL]

Memeriksa: JWT per scope (sub, scope, iat, exp ≤ 15 menit), unggahan bertahap yang dilanjutkan
dari received_parts setelah token kedaluwarsa (401 token_expired), PUT idempoten, complete,
Idempotency-Key (200 sama, 409 konflik), callback HMAC(timestamp.body) + batas 5 menit + seq naik,
status/hasil valid skema, playback job dengan Range, dan pemetaan AiResult ke data web.
"""

from __future__ import annotations

import argparse
import hashlib
import hmac
import itertools
import json
import math
import os
import threading
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any

import httpx
import jsonschema
import jwt
from referencing import Registry, Resource

CONTRACTS = Path(
    os.environ.get("SINORA_AI_CONTRACTS_DIR") or (Path(__file__).resolve().parents[2] / "contracts")
)


def schema_validator(name: str) -> jsonschema.Draft202012Validator:
    resources = []
    for p in (CONTRACTS / "schemas").glob("*.json"):
        s = json.loads(p.read_text())
        resources.append((s.get("$id", p.name), Resource.from_contents(s)))
        resources.append((p.name, Resource.from_contents(s)))
    registry = Registry().with_resources(resources)
    schema = json.loads((CONTRACTS / "schemas" / name).read_text())
    return jsonschema.Draft202012Validator(schema, registry=registry)


def token(secret: str, meeting: str, scope: str, ttl: int = 600) -> str:
    now = int(time.time())
    return jwt.encode(
        {"sub": meeting, "scope": scope, "iat": now, "exp": now + ttl}, secret, "HS256"
    )


class Callbacks:
    def __init__(self, secret: str) -> None:
        self.secret = secret.encode()
        self.events: list[dict[str, Any]] = []
        self.rejected: list[str] = []
        self.last_seq: dict[str, int] = {}
        self.stale_ignored = 0

    def handle(self, headers: Any, body: bytes) -> int:
        ts = headers.get("X-Sinora-Timestamp", "")
        sig = headers.get("X-Sinora-Signature", "")
        expected = (
            "sha256=" + hmac.new(self.secret, ts.encode() + b"." + body, hashlib.sha256).hexdigest()
        )
        if not hmac.compare_digest(sig, expected):
            self.rejected.append("signature")
            return 401
        if not ts.isdigit() or abs(time.time() - int(ts)) > 300:
            self.rejected.append("timestamp")
            return 401
        data = json.loads(body)
        schema_validator("ai_job_status.schema.json").validate(data)
        job = data["job_id"]
        if data["seq"] <= self.last_seq.get(job, 0):
            self.stale_ignored += 1  # web mengabaikan status basi
        else:
            self.last_seq[job] = data["seq"]
        self.events.append(
            {
                "event": data.get("event"),
                "seq": data["seq"],
                "stage": data.get("stage"),
                "status": data["status"],
            }
        )
        return 204


def serve_callbacks(cb: Callbacks, port: int) -> ThreadingHTTPServer:
    class H(BaseHTTPRequestHandler):
        def do_POST(self) -> None:
            body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
            self.send_response(cb.handle(self.headers, body))
            self.end_headers()

        def log_message(self, *a: Any) -> None:
            pass

    srv = ThreadingHTTPServer(("127.0.0.1", port), H)
    threading.Thread(target=srv.serve_forever, daemon=True).start()
    return srv


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--audio", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--base", default="http://127.0.0.1:8100")
    ap.add_argument("--callback-port", type=int, default=8899)
    ap.add_argument(
        "--callback-url", default=None, help="timpa URL callback (uji web tak terjangkau)"
    )
    ap.add_argument("--timeout", type=float, default=3600)
    ap.add_argument("--title", default="Uji emulasi web")
    args = ap.parse_args()

    api_key, jwt_secret, cb_secret = (
        os.environ[k] for k in ("AI_API_KEY", "AI_JWT_SECRET", "AI_CALLBACK_SECRET")
    )
    origin = os.environ.get("APP_URL", "http://localhost:8000")
    meeting = "01EMULASI" + uuid.uuid4().hex[:17].upper()
    audio = Path(args.audio).read_bytes()
    report: dict[str, Any] = {"audio": args.audio, "bytes": len(audio), "checks": {}}
    checks = report["checks"]
    cb = Callbacks(cb_secret)
    srv = serve_callbacks(cb, args.callback_port)
    http = httpx.Client(base_url=args.base, timeout=120, headers={"Origin": origin})
    server_auth = {"Authorization": f"Bearer {api_key}"}
    up_status = schema_validator("upload_status.schema.json")
    t0 = time.monotonic()

    # 1. Buat unggahan (browser, JWT scope upload)
    tok = token(jwt_secret, meeting, "upload")
    r = http.post(
        "/v1/uploads",
        headers={"Authorization": f"Bearer {tok}"},
        json={
            "meeting_id": meeting,
            "filename": Path(args.audio).name,
            "mime": "audio/wav",
            "size_bytes": len(audio),
        },
    )
    r.raise_for_status()
    st = r.json()
    up_status.validate(st)
    upload_id, part = st["upload_id"], st["part_size_bytes"]
    total = math.ceil(len(audio) / part)
    checks["cors_allow_origin"] = r.headers.get("access-control-allow-origin") == origin

    # 2. Bagian pertama, lalu token kedaluwarsa → 401 token_expired → lanjut dari received_parts
    def put(n: int, tk: str) -> httpx.Response:
        return http.put(
            f"/v1/uploads/{upload_id}/parts/{n}",
            headers={"Authorization": f"Bearer {tk}"},
            content=audio[(n - 1) * part : n * part],
        )

    put(1, tok).raise_for_status()
    expired = jwt.encode(
        {
            "sub": meeting,
            "scope": "upload",
            "iat": int(time.time()) - 120,
            "exp": int(time.time()) - 60,
        },
        jwt_secret,
        "HS256",
    )
    r = put(min(2, total), expired)
    checks["token_expired_401"] = r.status_code == 401 and "token_expired" in r.text
    long_ttl = token(jwt_secret, meeting, "upload", ttl=3600)
    r = put(1, long_ttl)
    checks["token_ttl_over_15m_401_invalid"] = r.status_code == 401 and "token_invalid" in r.text
    wrong_scope = token(jwt_secret, meeting, "live")
    checks["wrong_scope_403"] = put(1, wrong_scope).status_code == 403
    tok = token(jwt_secret, meeting, "upload")
    r = http.get(f"/v1/uploads/{upload_id}", headers=server_auth)
    st = r.json()
    up_status.validate(st)
    done = set(st["received_parts"])
    checks["resume_received_parts"] = done == {1}
    checks["put_idempotent"] = put(1, tok).status_code in (200, 204)
    for n in range(1, total + 1):
        if n in done:
            continue
        if n % 50 == 0:
            tok = token(jwt_secret, meeting, "upload")
        put(n, tok).raise_for_status()
    report["upload_s"] = round(time.monotonic() - t0, 1)
    r = http.post(
        f"/v1/uploads/{upload_id}/complete",
        headers={"Authorization": f"Bearer {tok}"},
        json={"total_parts": total},
    )
    report["complete_status"] = r.status_code
    st = r.json()
    up_status.validate(st)
    report["upload"] = {k: st[k] for k in ("status", "duration_ms", "playback_ready")}
    if st["status"] != "ready":
        report["upload_error"] = st.get("error")
        Path(args.out).write_text(json.dumps(report, indent=2, ensure_ascii=False))
        print(json.dumps(report, indent=2, ensure_ascii=False))
        return

    # 3. Buat job (server, Bearer AI_API_KEY, Idempotency-Key)
    body = json.loads((CONTRACTS / "fixtures/ai_job_request.example.json").read_text())
    body.update(
        meeting_id=meeting,
        upload_id=upload_id,
        callback_url=args.callback_url or f"http://127.0.0.1:{args.callback_port}/cb",
    )
    body["meeting"]["title"] = args.title
    body["meeting"]["agenda"] = None
    key = str(uuid.uuid4())
    r1 = http.post("/v1/jobs", headers={**server_auth, "Idempotency-Key": key}, json=body)
    r2 = http.post("/v1/jobs", headers={**server_auth, "Idempotency-Key": key}, json=body)
    r3 = http.post(
        "/v1/jobs",
        headers={**server_auth, "Idempotency-Key": key},
        json={**body, "language": "id", "glossary": []},
    )
    job_id = r1.json()["job_id"]
    checks["job_created_202"] = r1.status_code == 202
    checks["idempotent_same_200"] = r2.status_code == 200 and r2.json()["job_id"] == job_id
    checks["idempotency_conflict_409"] = r3.status_code == 409
    checks["jobs_without_bearer_401"] = http.post("/v1/jobs", json=body).status_code == 401

    # 4. Tunggu selesai (polling cadangan, seperti scheduler web)
    status_v = schema_validator("ai_job_status.schema.json")
    polled = []
    while True:
        s = http.get(f"/v1/jobs/{job_id}", headers=server_auth).json()
        status_v.validate(s)
        polled.append((s["stage"], s["seq"]))
        if s["status"] in ("succeeded", "failed") or time.monotonic() - t0 > args.timeout:
            break
        time.sleep(2)
    report["job_status"] = s["status"]
    report["job_error"] = s.get("error")
    report["total_s"] = round(time.monotonic() - t0, 1)
    time.sleep(3)  # beri waktu callback terakhir
    report["callbacks"] = {
        "count": len(cb.events),
        "rejected": cb.rejected,
        "stale_ignored": cb.stale_ignored,
        "events": [e["event"] for e in cb.events][-3:],
    }
    checks["seq_monotonic_polling"] = all(b[1] >= a[1] for a, b in itertools.pairwise(polled))
    if s["status"] == "succeeded":
        res = http.get(f"/v1/jobs/{job_id}/result", headers=server_auth).json()
        schema_validator("ai_result.schema.json").validate(res)
        checks["result_schema_valid"] = True
        report["result"] = {
            "schema_version": res.get("schema_version"),
            "segments": len(res["segments"]),
            "items": len(res["items"]),
            "narrative": len(res["narrative"]),
            "flagged_paragraphs": sum(p["flagged"] for p in res["narrative"]),
            "flagged_items": sum(i["flagged"] for i in res["items"]),
            "timings_ms": res.get("timings_ms"),
        }
        # Pemetaan ke data web: narrative → minute_items(section=jalannya_rapat);
        # bertanda mengunci salin.
        jalannya = [
            {"section": "jalannya_rapat", "no": p["no"], "text": p["text"], "locked": p["flagged"]}
            for p in res["narrative"]
        ]
        checks["web_import_jalannya_rapat"] = bool(jalannya) and [
            j["no"] for j in jalannya
        ] == list(range(1, len(jalannya) + 1))
        report["salin_terkunci"] = any(j["locked"] for j in jalannya)
        # Playback job (JWT scope playback, ?token=) dengan Range
        ptok = token(jwt_secret, meeting, "playback")
        pr = http.get(
            f"/v1/jobs/{job_id}/playback", params={"token": ptok}, headers={"Range": "bytes=0-1023"}
        )
        checks["job_playback_range_206"] = (
            pr.status_code == 206 and pr.headers.get("content-type") == "audio/mpeg"
        )
    srv.shutdown()
    Path(args.out).write_text(json.dumps(report, indent=2, ensure_ascii=False))
    print(json.dumps(report, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
