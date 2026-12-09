#!/usr/bin/env bash
# Membangun vendor/ (tanpa dev) dan public/build di apps/web lewat container, tanpa PHP,
# Composer, atau Node di komputer. Dibutuhkan profil shared-hosting-like setelah clone baru
# atau setelah composer.lock / package-lock.json / sumber aset berubah. Langkahnya sama dengan
# infra/docker/web.Dockerfile. Di Linux/WSL berkas hasil dimiliki user yang menjalankan skrip.
#
# Pemakaian: bash infra/scripts/build-web.sh [--jika-berubah | --cek]
#   (tanpa opsi)    bangun vendor dan aset
#   --jika-berubah  bangun hanya yang masukannya berubah sejak build terakhir (dipakai start.sh)
#   --cek           hanya laporkan; keluar 0 bila keduanya terbaru, 1 bila perlu dibangun
#
# Penanda build: sidik SHA-256 masukan disimpan di vendor/.sinora-build dan
# public/build/.sinora-build setelah langkahnya berhasil. Masukan vendor: composer.json dan
# composer.lock. Masukan aset: sidik vendor (CSS Flux dibaca dari vendor), package.json,
# package-lock.json, vite.config.js, dan resources/ (Tailwind memindai view untuk kelas CSS).
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
web="$root/apps/web"

mode=semua
case "${1:-}" in
  "") ;;
  --jika-berubah) mode=jika-berubah ;;
  --cek) mode=cek ;;
  -h|--help) sed -n '2,15p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
  *) echo "Opsi tidak dikenal: $1 (pakai --jika-berubah atau --cek)" >&2; exit 2 ;;
esac

# Sidik gabungan isi berkas (path relatif apps/web); path yang tidak ada dilewati.
sidik() {
  local ada=() p
  for p in "$@"; do [ -e "$web/$p" ] && ada+=("$p"); done
  (
    cd "$web"
    if [ "${#ada[@]}" -gt 0 ]; then
      find "${ada[@]}" -type f -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum
    fi
  ) | sha256sum | cut -c1-64
}

sidik_vendor="$(sidik composer.json composer.lock)"
sidik_aset="$( { echo "$sidik_vendor"; sidik package.json package-lock.json vite.config.js resources; } | sha256sum | cut -c1-64)"
penanda_vendor="$web/vendor/.sinora-build"
penanda_aset="$web/public/build/.sinora-build"

terbaru() { # terbaru <berkas-hasil> <berkas-penanda> <sidik>
  [ -f "$1" ] && [ -f "$2" ] && [ "$(cat "$2")" = "$3" ]
}

perlu_vendor=1
perlu_aset=1
if [ "$mode" != semua ]; then
  terbaru "$web/vendor/autoload.php" "$penanda_vendor" "$sidik_vendor" && perlu_vendor=0
  terbaru "$web/public/build/manifest.json" "$penanda_aset" "$sidik_aset" && perlu_aset=0
  # Mesin pengembang: vendor dengan paket dev (Pest, Pint) dipasang `composer install` biasa.
  # Jangan diganti otomatis dengan --no-dev karena tes lokal akan rusak.
  if [ "$perlu_vendor" -eq 1 ] && grep -qs '"dev": true' "$web/vendor/composer/installed.json"; then
    perlu_vendor=0
    echo "vendor: berisi paket dev (lingkungan pengembang), tidak dibangun ulang otomatis; jalankan composer install sendiri bila composer.lock berubah."
  fi
fi

if [ "$mode" = cek ]; then
  [ "$perlu_vendor" -eq 1 ] && echo "vendor: perlu dibangun" || echo "vendor: terbaru"
  [ "$perlu_aset" -eq 1 ] && echo "aset: perlu dibangun" || echo "aset: terbaru"
  [ "$perlu_vendor" -eq 0 ] && [ "$perlu_aset" -eq 0 ]
  exit
fi

if [ "$perlu_vendor" -eq 0 ] && [ "$perlu_aset" -eq 0 ]; then
  echo "vendor dan aset web sudah terbaru; tidak ada yang dibangun."
  exit 0
fi

command -v docker >/dev/null || { echo "docker tidak ditemukan. Jalankan Docker terlebih dahulu." >&2; exit 1; }

# Git Bash di Windows: jangan ubah path container (/app) dan pakai path Windows untuk bind mount.
web_mount="$web"
if [ -n "${MSYSTEM:-}" ]; then
  export MSYS_NO_PATHCONV=1
  web_mount="$(cd "$web" && pwd -W)"
fi

user_args=()
if [ "$(uname -s)" = "Linux" ]; then
  user_args=(--user "$(id -u):$(id -g)")
fi

if [ "$perlu_vendor" -eq 1 ]; then
  echo "composer install (tanpa dev)"
  docker run --rm "${user_args[@]}" -v "$web_mount:/app" -w /app -e COMPOSER_HOME=/tmp/composer composer:2 \
    composer install --no-dev --no-interaction --no-progress --prefer-dist \
    --optimize-autoloader --no-scripts --ignore-platform-req='ext-*'
  echo "$sidik_vendor" > "$penanda_vendor"
fi

if [ "$perlu_aset" -eq 1 ]; then
  echo "npm ci + npm run build"
  docker run --rm "${user_args[@]}" -v "$web_mount:/app" -w /app -e HOME=/tmp -e npm_config_cache=/tmp/npm node:22-slim \
    sh -c 'npm ci --no-audit --no-fund && npm run build'
  test -f "$web/public/build/manifest.json" || { echo "public/build/manifest.json tidak terbentuk." >&2; exit 1; }
  echo "$sidik_aset" > "$penanda_aset"
fi

echo "Selesai: apps/web/vendor dan apps/web/public/build siap untuk profil shared-hosting-like."
echo "vendor dibangun ulang dengan --no-scripts: jalankan php artisan package:discover di container web (start.sh melakukannya)."
