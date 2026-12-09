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
# Setelah git pull, vendor/ dan public/build (diabaikan Git) tidak ikut berubah. Bangun ulang
# bila composer.lock, package-lock.json, atau sumber aset berubah; tanpa ini paket baru
# (misalnya chillerlan/php-qrcode untuk PDF ber-QR) tidak terpasang. Butuh internet hanya bila
# ada yang berubah; bila gagal (offline), web tetap dinyalakan dengan vendor lama.
bash "$root/infra/scripts/build-web.sh" --jika-berubah || \
    echo "Peringatan: vendor atau aset web gagal dibangun; web memakai versi lama. Ulangi saat online: bash infra/scripts/build-web.sh"

# up -d juga membuat ulang web dan cron bila variabel di infra/.env berubah (misalnya APP_URL).
"${dc[@]}" up -d mysql web cron

web_status() { curl -s -o /dev/null -w "%{http_code}" --max-time 5 "http://127.0.0.1:$web_port/login" || true; }

# Container yang baru dibuat menjalankan chown lalu Apache; tunggu sampai menjawab (maksimal
# 30 detik) supaya "belum siap" tidak disangka bind mount putus.
tunggu_web() {
    local i code=000
    for i in $(seq 1 30); do
        code="$(web_status)"
        [ "$code" != "000" ] && break
        [ "$i" -lt 30 ] && sleep 1
    done
    echo "$code"
}

# Di WSL/Docker Desktop, bind mount apps/web kadang belum tersambung bila container
# dimulai sebelum sistem berkas siap: index.php tidak terlihat dan Apache menjawab 404.
http_code="$(tunggu_web)"
need_recreate=0
# Path relatif terhadap workdir /var/www/html: Git Bash mengubah argumen berawalan / menjadi
# path Windows sehingga pemeriksaan selalu gagal.
if ! "${dc[@]}" exec -T web test -f public/index.php 2>/dev/null; then
    echo "Peringatan: public/index.php belum terbaca di dalam container web."
    need_recreate=1
fi
if [ "$http_code" = "404" ] || [ "$http_code" = "000" ]; then
    echo "Peringatan: web menjawab HTTP $http_code."
    need_recreate=1
fi

if [ "$need_recreate" -eq 1 ]; then
    # cron memakai bind mount yang sama; tanpa dibuat ulang, antrean (termasuk penerbitan PDF)
    # tidak melihat aplikasi.
    echo "Membuat ulang container web dan cron agar bind mount tersambung..."
    "${dc[@]}" up -d --force-recreate web cron
    http_code="$(tunggu_web)"
    echo "Status web setelah pemulihan: HTTP $http_code"
fi

# Berkas yang dibuat perintah sebagai root (misalnya `docker compose exec web php artisan ...`)
# tidak dapat ditulis Apache; laravel.log milik root membuat setiap Log::warning menjadi 500.
tidak_tertulis="$("${dc[@]}" exec -T -u www-data web find storage bootstrap/cache ! -writable -print 2>/dev/null || true)"
if [ -n "$tidak_tertulis" ]; then
    echo "Memulihkan pemilik $(printf '%s\n' "$tidak_tertulis" | wc -l | tr -d ' ') berkas di storage/ dan bootstrap/cache yang tidak dapat ditulis www-data..."
    "${dc[@]}" exec -T web chown -R www-data:www-data storage bootstrap/cache || \
        echo "Peringatan: chown gagal. Periksa WEB_UID dan WEB_GID di infra/.env (Linux/WSL)."
fi

# Perintah artisan sebagai www-data agar tidak meninggalkan berkas milik root. package:discover
# wajib setelah vendor diganti (build-web.sh memakai --no-scripts) dan aman diulang.
artisan() { "${dc[@]}" exec -T -u www-data web php artisan "$@"; }
artisan package:discover >/dev/null || \
    echo "Peringatan: php artisan package:discover gagal; lihat: docker compose -f infra/docker-compose.yml --profile shared-hosting-like logs web"
# Migrasi baru dari git pull (mis. tabel notifications, #116) tidak jalan sendiri; tanpa ini
# dasbor galat 500. mysql sudah sehat karena web bergantung pada service_healthy.
if ! artisan migrate --force --no-interaction; then
    echo "Peringatan: php artisan migrate gagal. Halaman yang memakai tabel baru bisa galat 500; lihat keluaran di atas."
fi
artisan view:clear >/dev/null 2>&1 || true
artisan config:clear >/dev/null 2>&1 || true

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
