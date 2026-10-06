#!/usr/bin/env bash
# Perbarui layanan AI di PC GPU dengan aman (setelah ada commit baru di main).
#
#   services/ai/deploy/update.sh --cek     # hanya periksa: apakah aman diperbarui sekarang?
#   services/ai/deploy/update.sh           # pull, sinkronkan venv, doctor, restart, cek health
#
# Urutan dan alasannya:
#   1. Tolak bila ada job running/queued, antrean RQ tidak kosong, atau sesi live aktif. Restart di
#      tengah job menggagalkannya (dilanjutkan lewat retry), dan kode yang berganti saat job berjalan
#      bisa tidak cocok dengan konfigurasi di disk (kasus 30 Sep: kunci konfigurasi baru dari #58).
#   2. git pull --ff-only, lalu uv sync --extra gpu.
#   3. `sinora-ai doctor` dengan kode baru SEBELUM restart. Gagal -> berhenti dan tunjukkan cara
#      kembali; layanan lama masih berjalan (tetapi kode di disk sudah baru, jadi jangan biarkan
#      lama: pulihkan atau restart).
#   4. Restart API dan worker, tunggu /v1/health.
set -euo pipefail

REPO="${SINORA_REPO:-$HOME/sinora}"
AIENV="${SINORA_AI_ENV_FILE:-$HOME/.config/sinora-ai/ai.env}"
CEK_SAJA=0
[ "${1:-}" = "--cek" ] && CEK_SAJA=1

if [ -f "$AIENV" ]; then
    set -a
    # shellcheck disable=SC1090
    . "$AIENV"
    set +a
fi
DATA_DIR="${SINORA_AI_DATA_DIR:-$REPO/services/ai/.data}"

sibuk() {  # cetak alasan bila layanan sedang dipakai; kosong bila aman
    local alasan=() n=0 s f
    for f in "$DATA_DIR"/jobs/*/job.json; do
        [ -f "$f" ] || continue
        s=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("status",""))' "$f" 2>/dev/null || true)
        { [ "$s" = running ] || [ "$s" = queued ]; } && n=$((n + 1))
    done
    [ "$n" -gt 0 ] && alasan+=("$n job aktif atau antre")
    if [ -n "${REDIS_URL:-}" ]; then
        local py redis_out antre live
        py='import os, redis
r = redis.Redis.from_url(os.environ["REDIS_URL"], socket_connect_timeout=3)
q = r.llen("rq:queue:" + os.environ.get("SINORA_AI_QUEUE_NAME", "sinora-ai"))
print(q, 1 if r.get("sinora:live:active") else 0)'
        redis_out=$(cd "$REPO/services/ai" && uv run --no-sync python -c "$py" 2>/dev/null) || redis_out=""
        if [ -z "$redis_out" ]; then
            echo "Peringatan: antrean RQ dan sesi live tidak dapat diperiksa (Redis tidak terjangkau)." >&2
            redis_out="0 0"
        fi
        read -r antre live <<< "$redis_out"
        [ "${antre:-0}" -gt 0 ] && alasan+=("$antre job di antrean RQ")
        [ "${live:-0}" -gt 0 ] && alasan+=("sesi live aktif")
    else
        echo "Peringatan: REDIS_URL kosong, antrean dan sesi live tidak diperiksa." >&2
    fi
    local a first=1
    for a in ${alasan[@]+"${alasan[@]}"}; do
        [ "$first" -eq 1 ] || printf ', '
        printf '%s' "$a"
        first=0
    done
}

sebab="$(sibuk)"
if [ -n "$sebab" ]; then
    echo "Ditolak: layanan sedang dipakai ($sebab). Tunggu sampai kosong lalu ulangi." >&2
    exit 1
fi
echo "Aman: tidak ada job aktif, antrean kosong, dan tidak ada sesi live."
[ "$CEK_SAJA" -eq 1 ] && exit 0

cd "$REPO"
lama="$(git rev-parse --short HEAD)"
git pull --ff-only
baru="$(git rev-parse --short HEAD)"
echo "Kode: $lama -> $baru"

cd "$REPO/services/ai"
uv sync --extra gpu
# shellcheck disable=SC1091
. scripts/env.sh > /dev/null 2>&1 || true
if ! uv run --no-sync sinora-ai doctor; then
    echo "" >&2
    echo "doctor GAGAL dengan kode $baru; layanan BELUM di-restart (masih kode lama di memori)." >&2
    echo "Perbaiki penyebabnya, atau kembali: git -C $REPO checkout $lama" >&2
    exit 1
fi

systemctl --user restart sinora-ai-api sinora-ai-worker
for _ in $(seq 1 30); do
    if curl -fsS -m 3 "http://127.0.0.1:8100/v1/health" > /dev/null 2>&1; then
        echo "Layanan sehat setelah restart (kode $baru)."
        exit 0
    fi
    sleep 2
done
echo "API tidak menjawab /v1/health setelah restart: journalctl --user -u sinora-ai-api -n 50" >&2
exit 1
