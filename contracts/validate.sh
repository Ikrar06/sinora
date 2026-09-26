#!/usr/bin/env bash
# Validasi semua fixture terhadap skemanya dan spesifikasi OpenAPI.
# Pemakaian: contracts/validate.sh   (butuh check-jsonschema dan openapi-spec-validator,
# atau uv: skrip memakai uvx bila perintah tidak ditemukan)
set -euo pipefail
cd "$(dirname "$0")"

run() {
  local tool="$1"; shift
  if command -v "$tool" >/dev/null 2>&1; then
    "$tool" "$@"
  else
    uvx --from "$tool" "$tool" "$@"
  fi
}

check() {
  local schema="$1"; shift
  echo "== $schema"
  run check-jsonschema --schemafile "schemas/$schema" "$@"
}

check ai_job_request.schema.json fixtures/ai_job_request.example.json \
  fixtures/ai_job_request_multi.example.json
check ai_job_status.schema.json fixtures/ai_job_status.example.json \
  fixtures/ai_callback_succeeded.example.json fixtures/ai_callback_failed.example.json
check ai_result.schema.json fixtures/ai_result.example.json
check notula_pdf_data.schema.json fixtures/notula_pdf_data.example.json \
  fixtures/notula_pdf_data.minimal.example.json
check upload_create_request.schema.json fixtures/upload_create_request.example.json
check upload_status.schema.json fixtures/upload_status_receiving.example.json \
  fixtures/upload_status_ready.example.json fixtures/upload_status_deleted.example.json
check ai_token_claims.schema.json fixtures/ai_token_claims.example.json

echo "== live_messages.schema.json (per baris)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
n=0
while IFS= read -r line; do
  [ -z "$line" ] && continue
  n=$((n + 1))
  printf '%s\n' "$line" > "$tmp/msg_$n.json"
done < fixtures/live_messages.example.jsonl
run check-jsonschema --schemafile schemas/live_messages.schema.json "$tmp"/msg_*.json

echo "== ai_callback_signed.example.json (tanda tangan 2.1 dan body)"
python3 - "$tmp/callback_body.json" <<'PY'
import hashlib, hmac, json, sys
fx = json.load(open("fixtures/ai_callback_signed.example.json", encoding="utf-8"))
ts = fx["headers"]["X-Sinora-Timestamp"]
expected = hmac.new(fx["callback_secret"].encode(), (ts + "." + fx["body"]).encode(), hashlib.sha256).hexdigest()
if fx["headers"]["X-Sinora-Signature"] != "sha256=" + expected:
    sys.exit("tanda tangan contoh callback tidak cocok")
open(sys.argv[1], "w", encoding="utf-8").write(fx["body"])
print("ok -- tanda tangan cocok")
PY
run check-jsonschema --schemafile schemas/ai_job_status.schema.json "$tmp/callback_body.json"

echo "== openapi/ai-service.yaml"
run openapi-spec-validator openapi/ai-service.yaml
