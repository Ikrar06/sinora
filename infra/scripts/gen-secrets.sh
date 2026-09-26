#!/usr/bin/env bash
# Membuat infra/.env dari infra/env/.env.example, menambah kunci baru yang belum ada,
# dan mengisi rahasia yang masih kosong (APP_KEY, AI_API_KEY, AI_JWT_SECRET,
# AI_CALLBACK_SECRET, DB_PASSWORD, DB_ROOT_PASSWORD). Nilai yang sudah terisi tidak ditimpa,
# jadi aman dijalankan berulang.
# Pemakaian: bash infra/scripts/gen-secrets.sh [path-berkas-env]
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
example="$root/infra/env/.env.example"
target="${1:-$root/infra/.env}"

command -v openssl >/dev/null || { echo "openssl tidak ditemukan. Pasang openssl terlebih dahulu." >&2; exit 1; }

if [ ! -f "$target" ]; then
  cp "$example" "$target"
  echo "Membuat $target dari .env.example"
fi

# Tambahkan kunci dari .env.example yang belum ada di berkas target (misalnya setelah kontrak berubah).
while IFS= read -r line; do
  key="${line%%=*}"
  if ! grep -q "^$key=" "$target"; then
    printf '%s\n' "$line" >> "$target"
    echo "Menambah kunci baru $key"
  fi
done < <(grep -E '^[A-Z_][A-Z0-9_]*=' "$example")

# Beri tahu kunci lama yang sudah tidak ada di .env.example (tidak dihapus otomatis).
while IFS= read -r line; do
  key="${line%%=*}"
  grep -q "^$key=" "$example" || echo "Peringatan: $key tidak dipakai lagi, hapus manual dari $target" >&2
done < <(grep -E '^[A-Z_][A-Z0-9_]*=' "$target")

# Isi KEY=nilai hanya jika baris KEY= di berkas masih kosong.
set_if_empty() {
  local key="$1" value="$2" tmp
  tmp="$(mktemp)"
  awk -v k="$key" -v v="$value" '
    index($0, k "=") == 1 && length($0) == length(k) + 1 { print k "=" v; next }
    { print }
  ' "$target" > "$tmp"
  if ! cmp -s "$tmp" "$target"; then
    cat "$tmp" > "$target"
    echo "Mengisi $key"
  fi
  rm -f "$tmp"
}

set_if_empty APP_KEY "base64:$(openssl rand -base64 32)"
# Kontrak 2.1: tiga rahasia terpisah untuk layanan AI (bukan satu AI_SHARED_SECRET).
set_if_empty AI_API_KEY "$(openssl rand -hex 32)"
set_if_empty AI_JWT_SECRET "$(openssl rand -hex 32)"
set_if_empty AI_CALLBACK_SECRET "$(openssl rand -hex 32)"
set_if_empty DB_PASSWORD "$(openssl rand -hex 16)"
set_if_empty DB_ROOT_PASSWORD "$(openssl rand -hex 16)"

echo "Selesai. Rahasia ada di $target (jangan di-commit)."
