#!/usr/bin/env bash
# Tailscale Funnel untuk ai-api (PC GPU). Satu perintah menyalakan atau mematikan akses publik.
#
#   services/ai/deploy/funnel.sh on       # https://<mesin>.<tailnet>.ts.net:8443 → 127.0.0.1:8100
#   services/ai/deploy/funnel.sh off      # matikan akses publik AI (layanan lokal tetap jalan)
#   services/ai/deploy/funnel.sh status   # tampilkan pemetaan Funnel dan URL
#   services/ai/deploy/funnel.sh url      # cetak URL publik AI saja
#
# Butuh: tailscaled berjalan, sudah login, operator diset (`sudo tailscale set --operator=$USER`),
# serta HTTPS certificates dan Funnel aktif di admin console. Port Funnel yang diizinkan Tailscale:
# 443, 8443, 10000. AI memakai 8443; 443 disisakan untuk web saat demo.
set -euo pipefail
PORT_PUBLIK="${SINORA_AI_FUNNEL_PORT:-8443}"
TARGET="${SINORA_AI_LOCAL_URL:-http://127.0.0.1:8100}"

host() {
    tailscale status --json | python3 -c 'import json,sys; print(json.load(sys.stdin)["Self"]["DNSName"].rstrip("."))'
}

case "${1:-status}" in
on)
    # --bg: konfigurasi disimpan tailscaled dan tetap aktif setelah restart.
    tailscale funnel --bg --https="$PORT_PUBLIK" "$TARGET"
    echo "AI publik: https://$(host):$PORT_PUBLIK"
    ;;
off)
    tailscale funnel --https="$PORT_PUBLIK" off
    echo "Funnel AI (port $PORT_PUBLIK) dimatikan."
    ;;
status)
    tailscale funnel status
    ;;
url)
    echo "https://$(host):$PORT_PUBLIK"
    ;;
*)
    echo "Pemakaian: $0 on|off|status|url" >&2
    exit 2
    ;;
esac
