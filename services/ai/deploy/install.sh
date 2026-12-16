#!/usr/bin/env bash
# Pasang layanan AI SINORA sebagai service systemd pengguna di WSL (PC GPU).
#
#   services/ai/deploy/install.sh            # pasang unit + buat ~/.config/sinora-ai/ai.env bila belum ada
#   systemctl --user enable --now sinora-ai-redis sinora-ai-api sinora-ai-worker
#
# Rahasia hanya ditulis ke ~/.config/sinora-ai/ai.env (izin 600), tidak pernah ke repo.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
CONF="$HOME/.config/sinora-ai"
UNITS="$HOME/.config/systemd/user"
mkdir -p "$CONF" "$UNITS"
chmod 700 "$CONF"

if [ ! -f "$CONF/ai.env" ]; then
    umask 077
    cat > "$CONF/ai.env" <<EOF
# SINORA AI (PC GPU). Jangan di-commit. Samakan tiga rahasia dengan .env web (kirim lewat DM).
AI_API_KEY=$(openssl rand -hex 32)
AI_JWT_SECRET=$(openssl rand -hex 32)
AI_CALLBACK_SECRET=$(openssl rand -hex 32)
# Origin web yang memakai AI (CORS dan Origin WebSocket). Satu nilai, persis (skema + host + port).
APP_URL=http://localhost:8000
# Origin web tambahan (opsional, dipisah koma), misalnya web yang juga dibuka lewat nama Funnel/tailnet:
# AI_CORS_ORIGINS=https://sinora-gpu.<tailnet>.ts.net,http://localhost:8000
SINORA_AI_MODE=real
SINORA_AI_JOBS_BACKEND=pipeline
SINORA_AI_REAL_ENGINES=all
HF_HUB_OFFLINE=1
REDIS_URL=redis://127.0.0.1:6390/0
SINORA_AI_OLLAMA_URL=http://127.0.0.1:11434
SINORA_AI_DATA_DIR=$HOME/.local/share/sinora-ai
# LLM eksternal (ADR-006) mati. JANGAN diisi di instalasi Brida: transkrip akan dikirim ke luar.
# SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya
# GEMINI_API_KEY=
EOF
    echo "Dibuat: $CONF/ai.env (rahasia baru, izin 600). Ubah APP_URL sesuai web yang dipakai."
else
    echo "Tetap: $CONF/ai.env sudah ada (tidak ditimpa)."
fi

install -m 644 "$HERE"/systemd/sinora-ai-*.service "$UNITS/"
systemctl --user daemon-reload
echo "Unit terpasang di $UNITS. Nyalakan: systemctl --user enable --now sinora-ai-redis sinora-ai-api sinora-ai-worker"

if [ "$(loginctl show-user "$USER" -p Linger --value 2>/dev/null)" != "yes" ]; then
    echo "Agar service tetap jalan tanpa terminal terbuka, jalankan sekali: sudo loginctl enable-linger $USER"
fi
