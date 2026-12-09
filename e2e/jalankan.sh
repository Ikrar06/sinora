#!/usr/bin/env bash
# Menjalankan tes E2E SINORA terhadap stack compose terpisah (proyek sinora-e2e, port 8010/8110/3316)
# sehingga stack demo/pengembangan di 8000/8100 tidak terganggu. Web profil shared-hosting-like
# (PHP + MySQL + cron) dan AI mock.
#
# Pemakaian:  bash e2e/jalankan.sh [argumen playwright]   (mis. --headed, -g "alur utama")
#   E2E_TETAP_HIDUP=1  stack tidak dimatikan setelah tes (untuk debug)
#   E2E_PLAYWRIGHT=npx paksa npx; bawaan: npx Linux bila tersedia, selain itu image Docker Playwright
#                      (nilai lain, misalnya docker, memaksa image Docker)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

envfile="$root/e2e/.env.e2e"
bash infra/scripts/gen-secrets.sh "$envfile" >/dev/null

export COMPOSE_PROJECT_NAME=sinora-e2e
export WEB_FORWARD_PORT=8010 AI_FORWARD_PORT=8110 DB_FORWARD_PORT=3316 WEB_BIND_IP=127.0.0.1
export APP_URL=http://localhost:8010 AI_PUBLIC_URL=http://localhost:8110 AI_PUBLIC_URL_BY_HOST='' AI_CORS_ORIGINS=''
export WEB_AI_SERVICE_URL=http://ai-mock:8100 WEB_AI_CALLBACK_URL=http://web/api/internal/ai/callback
export APP_ENV=local APP_DEBUG=true SESSION_SECURE_COOKIE='' SINORA_AI_MOCK_STAGE_SECONDS=1
WEB_UID="$(id -u)" WEB_GID="$(id -g)"
export WEB_UID WEB_GID

dc=(docker compose --env-file "$envfile" -p sinora-e2e -f infra/docker-compose.yml --profile shared-hosting-like)
export E2E_BASE_URL=http://localhost:8010

# Bangun vendor/aset bila belum ada atau masukannya berubah (vendor berisi paket dev dibiarkan).
bash infra/scripts/build-web.sh --jika-berubah

selesai() {
  if [ "${E2E_TETAP_HIDUP:-}" != 1 ]; then "${dc[@]}" down -v --remove-orphans >/dev/null 2>&1 || true; fi
}
trap selesai EXIT

"${dc[@]}" up -d --build --wait --wait-timeout 300
"${dc[@]}" exec -T web php artisan migrate:fresh --force
"${dc[@]}" exec -T web php artisan db:seed --class=DemoUserSeeder --force

cd e2e
# npx milik Windows yang terlihat dari WSL (/mnt/c/...) tidak dipakai: ia berjalan di luar Linux
# dan tidak bisa bekerja di path WSL.
npx_host="$(command -v npx || true)"
case "$npx_host" in /mnt/*) npx_host='' ;; esac
if [ "${E2E_PLAYWRIGHT:-}" = npx ] || { [ -z "${E2E_PLAYWRIGHT:-}" ] && [ -n "$npx_host" ]; }; then
  npm ci --no-audit --no-fund
  if [ -n "${CI:-}" ]; then npx playwright install --with-deps chromium; else npx playwright install chromium; fi
  npx playwright test "$@"
else
  # Tanpa Node di host: image resmi Playwright, jaringan host agar localhost:8010/8110 terjangkau.
  versi="$(sed -n 's/.*"@playwright\/test": "\([0-9.]*\)".*/\1/p' package.json)"
  docker run --rm --network host --ipc host --user "$(id -u):$(id -g)" -e HOME=/tmp \
    -v "$root:/repo" -w /repo/e2e -e E2E_BASE_URL -e CI \
    "mcr.microsoft.com/playwright:v$versi-noble" \
    sh -c 'npm ci --no-audit --no-fund && npx playwright test "$@"' -- "$@"
fi
