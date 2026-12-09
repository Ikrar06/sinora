#!/usr/bin/env bash
# Memulihkan cadangan buatan backup.sh (KNF-18, ROLE_C_PLATFORM.md C5.5). Memeriksa SHA256SUMS,
# meminta konfirmasi, lalu MENIMPA basis data dan isi storage/app/private (dan data AI bila
# --ai-data diberikan). Panduan: docs/manual/pemulihan.md.
#
# Pemakaian:
#   bash infra/scripts/restore.sh FOLDER_CADANGAN [--env apps/web/.env] [--storage DIR] [--ai-data DIR] [--yes]
#   bash infra/scripts/restore.sh FOLDER_CADANGAN --compose [--yes]
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
if [ -n "${MSYSTEM:-}" ]; then
  export MSYS_NO_PATHCONV=1
  root="$(cd "$root" && pwd -W)"
fi
mode=native
env_file="$root/apps/web/.env"
storage_dir="$root/apps/web/storage/app/private"
ai_data=""
yes=0
src=""

while [ $# -gt 0 ]; do
  case "$1" in
    --compose) mode=compose ;;
    --env) env_file="$2"; shift ;;
    --storage) storage_dir="$2"; shift ;;
    --ai-data) ai_data="$2"; shift ;;
    --yes) yes=1 ;;
    -h|--help) sed -n '2,8p' "$0"; exit 0 ;;
    -*) echo "Opsi tidak dikenal: $1" >&2; exit 2 ;;
    *) src="$1" ;;
  esac
  shift
done

[ -n "$src" ] || { echo "Sebutkan folder cadangan, misalnya backups/daily/sinora-20261001-020000." >&2; exit 2; }
[ -f "$src/SHA256SUMS" ] || { echo "Bukan folder cadangan SINORA (SHA256SUMS tidak ada): $src" >&2; exit 1; }

env_get() {
  local v
  v="$(grep -E "^$2=" "$1" | tail -n 1 | cut -d= -f2-)" || true
  v="${v%\"}"; v="${v#\"}"; v="${v%\'}"; v="${v#\'}"
  printf '%s' "$v"
}

# Semua tabel dihapus dulu agar tabel yang dibuat setelah cadangan tidak tertinggal (migrate ulang
# sesudah pemulihan gagal "table already exists" bila tabel itu masih ada).
drop_all_tables="SET SESSION group_concat_max_len = 1000000; SET FOREIGN_KEY_CHECKS = 0;
SET @t = (SELECT GROUP_CONCAT(CONCAT('\`', table_name, '\`')) FROM information_schema.tables WHERE table_schema = DATABASE());
SET @s = IF(@t IS NULL, 'DO 0', CONCAT('DROP TABLE ', @t));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st; SET FOREIGN_KEY_CHECKS = 1;"

echo "Memeriksa checksum"
( cd "$src" && sha256sum -c --quiet SHA256SUMS ) || { echo "Checksum tidak cocok; cadangan rusak, pemulihan dibatalkan." >&2; exit 1; }
# Diperiksa sebelum menimpa apa pun.
if [ -n "$ai_data" ] && [ ! -f "$src/ai-data.tar.gz" ]; then
  echo "Cadangan ini tidak memuat data AI; jalankan tanpa --ai-data." >&2; exit 1
fi

if [ "$yes" != 1 ]; then
  echo "Basis data dan storage/app/private akan DITIMPA dengan isi $src."
  read -r -p "Ketik PULIHKAN untuk melanjutkan: " answer
  [ "$answer" = PULIHKAN ] || { echo "Dibatalkan."; exit 1; }
fi

if [ "$mode" = compose ]; then
  dc=(docker compose -f "$root/infra/docker-compose.yml")
  # Urutan sama dengan docker compose: COMPOSE_PROJECT_NAME di lingkungan, lalu infra/.env.
  # Tanpa ini, DB dipulihkan ke proyek di lingkungan tetapi storage proyek lain yang dikosongkan.
  project="${COMPOSE_PROJECT_NAME:-$(env_get "$root/infra/.env" COMPOSE_PROJECT_NAME)}"
  volume="${project:-sinora}_web_storage"

  echo "1/3 basis data (container mysql)"
  # Variabel diperluas di dalam container.
  # shellcheck disable=SC2016
  { echo "$drop_all_tables"; gzip -dc "$src/db.sql.gz"; } | "${dc[@]}" exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot --default-character-set=utf8mb4 "$MYSQL_DATABASE"'

  echo "2/3 storage/app/private (volume $volume)"
  # Isi lama dikosongkan dulu agar berkas yang tidak ada di cadangan ikut hilang; kepemilikan
  # mengikuti folder volume (www-data dengan WEB_UID/WEB_GID).
  docker run --rm -i -v "$volume:/s" alpine sh -c 'o="$(stat -c %u:%g /s)" && find /s -mindepth 1 -delete && tar xzf - -C /s && chown -R "$o" /s' < "$src/storage.tar.gz"
else
  [ -f "$env_file" ] || { echo "Berkas .env tidak ditemukan: $env_file" >&2; exit 1; }
  client="$(command -v mysql || command -v mariadb || true)"
  [ -n "$client" ] || { echo "Klien mysql/mariadb tidak ditemukan." >&2; exit 1; }

  echo "1/3 basis data ($(env_get "$env_file" DB_DATABASE))"
  cnf="$(mktemp)"
  trap 'rm -f "$cnf"' EXIT
  ( umask 077; printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' \
      "$(env_get "$env_file" DB_HOST)" "$(env_get "$env_file" DB_PORT)" \
      "$(env_get "$env_file" DB_USERNAME)" "$(env_get "$env_file" DB_PASSWORD)" > "$cnf" )
  { echo "$drop_all_tables"; gzip -dc "$src/db.sql.gz"; } | "$client" --defaults-extra-file="$cnf" --default-character-set=utf8mb4 "$(env_get "$env_file" DB_DATABASE)"

  echo "2/3 $storage_dir"
  mkdir -p "$storage_dir"
  find "$storage_dir" -mindepth 1 -delete
  # Dibaca lewat stdin: tar membaca path "C:/..." sebagai host jarak jauh.
  tar xzf - -C "$storage_dir" < "$src/storage.tar.gz"
fi

if [ -n "$ai_data" ]; then
  echo "3/3 teks layanan AI ke $ai_data (audio tidak ikut dicadangkan)"
  mkdir -p "$ai_data"
  tar xzf - -C "$ai_data" < "$src/ai-data.tar.gz"
else
  echo "3/3 data AI dilewati (tanpa --ai-data)"
fi

echo "Pemulihan selesai dari $src. Bersihkan cache aplikasi: php artisan optimize:clear"
