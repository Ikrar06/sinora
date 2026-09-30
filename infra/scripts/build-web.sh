#!/usr/bin/env bash
# Membangun vendor/ (tanpa dev) dan public/build di apps/web lewat container, tanpa PHP,
# Composer, atau Node di komputer. Dibutuhkan profil shared-hosting-like setelah clone baru
# atau setelah composer.lock / package-lock.json berubah. Langkahnya sama dengan
# infra/docker/web.Dockerfile. Di Linux/WSL berkas hasil dimiliki user yang menjalankan skrip.
# Pemakaian: bash infra/scripts/build-web.sh
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
web="$root/apps/web"

command -v docker >/dev/null || { echo "docker tidak ditemukan. Jalankan Docker terlebih dahulu." >&2; exit 1; }

# Git Bash di Windows: jangan ubah path container (/app) dan pakai path Windows untuk bind mount.
if [ -n "${MSYSTEM:-}" ]; then
  export MSYS_NO_PATHCONV=1
  web="$(cd "$web" && pwd -W)"
fi

user_args=()
if [ "$(uname -s)" = "Linux" ]; then
  user_args=(--user "$(id -u):$(id -g)")
fi

echo "1/2 composer install (tanpa dev)"
docker run --rm "${user_args[@]}" -v "$web:/app" -w /app -e COMPOSER_HOME=/tmp/composer composer:2 \
  composer install --no-dev --no-interaction --no-progress --prefer-dist \
  --optimize-autoloader --no-scripts --ignore-platform-req='ext-*'

echo "2/2 npm ci + npm run build"
docker run --rm "${user_args[@]}" -v "$web:/app" -w /app -e HOME=/tmp -e npm_config_cache=/tmp/npm node:22-slim \
  sh -c 'npm ci --no-audit --no-fund && npm run build'

test -f "$root/apps/web/public/build/manifest.json" || { echo "public/build/manifest.json tidak terbentuk." >&2; exit 1; }
echo "Selesai: apps/web/vendor dan apps/web/public/build siap untuk profil shared-hosting-like."
