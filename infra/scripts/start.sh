#!/usr/bin/env bash
# Menyalakan & memastikan semua layanan SINORA (Web, AI GPU, Tailscale Funnel) aktif dan sehat.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

echo "=== 1. Memeriksa Layanan AI GPU (systemd) ==="
systemctl --user start sinora-ai-redis sinora-ai-api sinora-ai-worker || true
systemctl --user is-active sinora-ai-api sinora-ai-worker sinora-ai-redis

echo ""
echo "=== 2. Memeriksa Web & Database (Docker) ==="
docker compose -f "$root/infra/docker-compose.yml" --profile shared-hosting-like up -d mysql web cron

# Validasi bind mount dan respons web.
# Di WSL/Docker Desktop, bind mount host kadang belum tersambung jika container dimulai sebelum file system siap.
need_recreate=0
if ! docker exec sinora-web-1 test -f /var/www/html/public/index.php 2>/dev/null; then
    echo "Peringatan: Berkas public/index.php belum terbaca di dalam kontainer web."
    need_recreate=1
fi

http_code=$(curl -s -o /dev/null -w "%{http_code}" --max-time 4 http://127.0.0.1:8000/ || true)
if [ "$http_code" = "404" ] || [ "$http_code" = "000" ]; then
    echo "Peringatan: Web server mengembalikan HTTP $http_code (Apache tidak menemukan document root)."
    need_recreate=1
fi

if [ "$need_recreate" -eq 1 ]; then
    echo "Membuat ulang kontainer web agar bind mount tersambung dengan benar..."
    docker compose -f "$root/infra/docker-compose.yml" --profile shared-hosting-like up -d --force-recreate web
    sleep 2
    http_code=$(curl -s -o /dev/null -w "%{http_code}" --max-time 5 http://127.0.0.1:8000/ || true)
    echo "Status web server setelah pemulihan: HTTP $http_code"
fi

# Bersihkan cache view & config jika kontainer sehat
docker exec sinora-web-1 php artisan view:clear >/dev/null 2>&1 || true
docker exec sinora-web-1 php artisan config:clear >/dev/null 2>&1 || true

echo ""
echo "=== 3. Memeriksa Tailscale Funnel ==="
tailscale funnel --bg 8000 || true
tailscale funnel --bg --https=8443 8100 || true

echo ""
echo "============================================================"
echo " SINORA SIAP DIGUNAKAN UNTUK DEMO & PENGEMBANGAN"
echo "============================================================"
echo " - Lokal (Laptop GPU) : http://localhost:8000"
echo " - MacBook (Tailnet)  : http://100.100.104.44:8000"
echo " - MacBook (Publik)   : https://sinora-gpu.tail243a8b.ts.net"
echo " - Layanan AI GPU     : https://sinora-gpu.tail243a8b.ts.net:8443"
echo "============================================================"
