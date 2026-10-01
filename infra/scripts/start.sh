#!/usr/bin/env bash
# Menyalakan & memastikan semua layanan SINORA (Web, AI GPU, Tailscale Funnel) aktif.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

echo "=== 1. Memeriksa Layanan AI GPU (systemd) ==="
systemctl --user start sinora-ai-redis sinora-ai-api sinora-ai-worker || true
systemctl --user is-active sinora-ai-api sinora-ai-worker sinora-ai-redis

echo ""
echo "=== 2. Memeriksa Web & Database (Docker) ==="
docker compose -f "$root/infra/docker-compose.yml" --profile shared-hosting-like up -d mysql web cron

echo ""
echo "=== 3. Memeriksa Tailscale Funnel ==="
tailscale funnel --bg 8000
tailscale funnel --bg --https=8443 8100

echo ""
echo "============================================================"
echo " SINORA SIAP DIGUNAKAN UNTUK DEMO & PENGEMBANGAN"
echo "============================================================"
echo " - Lokal (Laptop GPU) : http://localhost:8000"
echo " - MacBook (Tailnet)  : http://100.100.104.44:8000"
echo " - MacBook (Publik)   : https://sinora-gpu.tail243a8b.ts.net"
echo " - Layanan AI GPU     : https://sinora-gpu.tail243a8b.ts.net:8443"
echo "============================================================"
