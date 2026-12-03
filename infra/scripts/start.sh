#!/usr/bin/env bash
# Menyalakan dan memeriksa layanan demo SINORA di PC GPU: AI (systemd --user),
# web + MySQL + cron (compose profil shared-hosting-like), dan Tailscale Funnel.
# Pemakaian: bash infra/scripts/start.sh
# Port web dibaca dari WEB_FORWARD_PORT di infra/.env (bawaan 8000); AI 8100, Funnel AI 8443.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
env_file="$root/infra/.env"
dc=(docker compose -f "$root/infra/docker-compose.yml" --profile shared-hosting-like)

# Nilai dari infra/.env tanpa men-source seluruh berkas (bisa memuat nilai berspasi).
env_value() {
    [ -f "$env_file" ] || return 0
    sed -n "s/^$1=//p" "$env_file" | tail -n 1 | tr -d '"'"'"
}

web_port="$(env_value WEB_FORWARD_PORT)"
web_port="${web_port:-8000}"
ai_port=8100
ai_funnel_port=8443

if [ ! -f "$env_file" ]; then
    echo "infra/.env belum ada. Jalankan dulu: bash infra/scripts/gen-secrets.sh" >&2
    exit 1
fi
command -v docker >/dev/null || { echo "docker tidak ditemukan. Nyalakan Docker Desktop atau pasang Docker Engine." >&2; exit 1; }

echo "=== 1. Layanan AI GPU (systemd --user) ==="
if command -v systemctl >/dev/null && systemctl --user show-environment >/dev/null 2>&1; then
    systemctl --user start sinora-ai-redis sinora-ai-api sinora-ai-worker || true
    systemctl --user is-active sinora-ai-redis sinora-ai-api sinora-ai-worker || \
        echo "Peringatan: ada layanan AI yang tidak aktif. Lihat: journalctl --user -u sinora-ai-api -u sinora-ai-worker -n 50"
else
    echo "Lewati: systemd --user tidak tersedia. Di WSL, aktifkan systemd=true di /etc/wsl.conf,"
    echo "lalu pasang unit AI (services/ai/docs/setup-wsl2-gpu.md). Web tetap dinyalakan."
fi

echo ""
echo "=== 2. Web dan database (Docker) ==="
"${dc[@]}" up -d mysql web cron

web_status() { curl -s -o /dev/null -w "%{http_code}" --max-time 5 "http://127.0.0.1:$web_port/login" || true; }

# Di WSL/Docker Desktop, bind mount apps/web kadang belum tersambung bila container
# dimulai sebelum sistem berkas siap: index.php tidak terlihat dan Apache menjawab 404.
need_recreate=0
if ! "${dc[@]}" exec -T web test -f /var/www/html/public/index.php 2>/dev/null; then
    echo "Peringatan: public/index.php belum terbaca di dalam container web."
    need_recreate=1
fi
http_code="$(web_status)"
if [ "$http_code" = "404" ] || [ "$http_code" = "000" ]; then
    echo "Peringatan: web menjawab HTTP $http_code."
    need_recreate=1
fi

if [ "$need_recreate" -eq 1 ]; then
    echo "Membuat ulang container web agar bind mount tersambung..."
    "${dc[@]}" up -d --force-recreate web
    sleep 2
    http_code="$(web_status)"
    echo "Status web setelah pemulihan: HTTP $http_code"
fi

"${dc[@]}" exec -T web php artisan view:clear >/dev/null 2>&1 || true
"${dc[@]}" exec -T web php artisan config:clear >/dev/null 2>&1 || true

echo ""
echo "=== 3. Tailscale Funnel ==="
tailnet_ip=""
funnel_host=""
if command -v tailscale >/dev/null && tailscale status >/dev/null 2>&1; then
    tailscale funnel --bg "$web_port" || echo "Peringatan: Funnel web gagal dinyalakan."
    tailscale funnel --bg --https="$ai_funnel_port" "$ai_port" || echo "Peringatan: Funnel AI gagal dinyalakan."
    tailnet_ip="$(tailscale ip -4 2>/dev/null | head -n 1 || true)"
    funnel_host="$(tailscale status --json 2>/dev/null \
        | python3 -c 'import json,sys; print(json.load(sys.stdin)["Self"]["DNSName"].rstrip("."))' 2>/dev/null || true)"
else
    echo "Lewati: tailscale tidak ada atau belum login (tailscale up). Hanya akses lokal yang tersedia."
fi

echo ""
echo "============================================================"
echo " SINORA siap (web HTTP $http_code)"
echo "============================================================"
echo " - Lokal            : http://localhost:$web_port"
web_bind_ip="$(env_value WEB_BIND_IP)"
if [ -n "$tailnet_ip" ]; then
    if [ "$web_bind_ip" = "$tailnet_ip" ]; then
        echo " - Tailnet          : http://$tailnet_ip:$web_port"
    else
        echo " - Tailnet          : belum terbit (isi WEB_BIND_IP=$tailnet_ip di infra/.env, lalu jalankan ulang)"
    fi
fi
if [ -n "$funnel_host" ]; then
    echo " - Publik (Funnel)  : https://$funnel_host"
    echo " - Layanan AI       : https://$funnel_host:$ai_funnel_port"
fi
echo "============================================================"
