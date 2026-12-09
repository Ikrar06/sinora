#!/usr/bin/env bash
# Cadangan harian SINORA (KNF-18, ROLE_C_PLATFORM.md C5.5): dump MySQL + arsip storage/app/private
# (tanda tangan, PDF) dan, opsional, teks layanan AI tanpa audio. Hasil satu folder per cadangan
# berisi db.sql.gz, storage.tar.gz, [ai-data.tar.gz], dan SHA256SUMS. Menyimpan KEEP_DAILY
# cadangan harian (bawaan 7) dan KEEP_WEEKLY cadangan mingguan (bawaan 4, dibuat hari WEEKLY_DAY,
# bawaan 7 = Minggu). Panduan: docs/manual/pemulihan.md.
#
# Pemakaian:
#   bash infra/scripts/backup.sh [--env apps/web/.env] [--storage DIR] [--dest DIR] [--ai-data DIR]
#       Shared hosting / web native: mysqldump lokal, kredensial DB dari .env Laravel.
#   bash infra/scripts/backup.sh --compose [--dest DIR]
#       PC demo/gladi dengan profil compose shared-hosting-like (MySQL dan volume web_storage).
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
# Git Bash di Windows: path untuk docker.exe memakai bentuk C:/..., argumen container apa adanya.
if [ -n "${MSYSTEM:-}" ]; then
  export MSYS_NO_PATHCONV=1
  root="$(cd "$root" && pwd -W)"
fi
mode=native
env_file="$root/apps/web/.env"
storage_dir="$root/apps/web/storage/app/private"
dest="$root/backups"
ai_data=""

while [ $# -gt 0 ]; do
  case "$1" in
    --compose) mode=compose ;;
    --env) env_file="$2"; shift ;;
    --storage) storage_dir="$2"; shift ;;
    --dest) dest="$2"; shift ;;
    --ai-data) ai_data="$2"; shift ;;
    -h|--help) sed -n '2,13p' "$0"; exit 0 ;;
    *) echo "Opsi tidak dikenal: $1" >&2; exit 2 ;;
  esac
  shift
done

keep_daily="${KEEP_DAILY:-7}"
keep_weekly="${KEEP_WEEKLY:-4}"
weekly_day="${WEEKLY_DAY:-7}"
for n in "$keep_daily" "$keep_weekly"; do
  [[ "$n" =~ ^[1-9][0-9]*$ ]] || { echo "KEEP_DAILY dan KEEP_WEEKLY harus bilangan bulat >= 1." >&2; exit 2; }
done

# Nilai KEY dari berkas .env (tanpa tanda kutip pembungkus).
env_get() {
  local v
  v="$(grep -E "^$2=" "$1" | tail -n 1 | cut -d= -f2-)" || true
  v="${v%\"}"; v="${v#\"}"; v="${v%\'}"; v="${v#\'}"
  printf '%s' "$v"
}

name="sinora-$(date +%Y%m%d-%H%M%S)"
work="$dest/daily/$name"
mkdir -p "$dest/daily"
chmod 700 "$dest" 2>/dev/null || true
# Cadangan setengah jadi dihapus agar tidak dianggap sah saat pemulihan.
trap 'rm -rf "$work.tmp"' EXIT
mkdir -p "$work.tmp"

if [ "$mode" = compose ]; then
  command -v docker >/dev/null || { echo "docker tidak ditemukan." >&2; exit 1; }
  dc=(docker compose -f "$root/infra/docker-compose.yml")
  # Urutan sama dengan docker compose: COMPOSE_PROJECT_NAME di lingkungan, lalu infra/.env.
  # Tanpa ini, DB diambil dari proyek di lingkungan tetapi storage dari proyek di infra/.env.
  project="${COMPOSE_PROJECT_NAME:-$(env_get "$root/infra/.env" COMPOSE_PROJECT_NAME)}"
  volume="${project:-sinora}_web_storage"

  echo "1/3 mysqldump (container mysql)"
  # Kata sandi root dibaca di dalam container, tidak lewat baris perintah host.
  # shellcheck disable=SC2016
  "${dc[@]}" exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 "$MYSQL_DATABASE"' \
    | gzip -9 > "$work.tmp/db.sql.gz"

  echo "2/3 arsip storage/app/private (volume $volume)"
  docker volume inspect "$volume" >/dev/null 2>&1 || { echo "Volume $volume tidak ada; jalankan profil shared-hosting-like dulu." >&2; exit 1; }
  docker run --rm -v "$volume:/s:ro" alpine tar czf - -C /s . > "$work.tmp/storage.tar.gz"
else
  [ -f "$env_file" ] || { echo "Berkas .env tidak ditemukan: $env_file" >&2; exit 1; }
  dump="$(command -v mysqldump || command -v mariadb-dump || true)"
  [ -n "$dump" ] || { echo "mysqldump/mariadb-dump tidak ditemukan." >&2; exit 1; }
  # MySQL dengan GTID: tanpa opsi ini dump memuat SET GTID_PURGED yang butuh hak SUPER saat dipulihkan.
  gtid=()
  if "$dump" --help 2>/dev/null | grep -q -- '--set-gtid-purged'; then gtid=(--set-gtid-purged=OFF); fi

  echo "1/3 mysqldump ($(env_get "$env_file" DB_DATABASE))"
  # Kredensial lewat berkas sementara ber-izin 600, bukan argumen yang terlihat di daftar proses.
  cnf="$work.tmp/.my.cnf"
  ( umask 077; printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' \
      "$(env_get "$env_file" DB_HOST)" "$(env_get "$env_file" DB_PORT)" \
      "$(env_get "$env_file" DB_USERNAME)" "$(env_get "$env_file" DB_PASSWORD)" > "$cnf" )
  "$dump" --defaults-extra-file="$cnf" --single-transaction --quick --no-tablespaces "${gtid[@]}" \
    --default-character-set=utf8mb4 "$(env_get "$env_file" DB_DATABASE)" | gzip -9 > "$work.tmp/db.sql.gz"
  rm -f "$cnf"

  echo "2/3 arsip $storage_dir"
  [ -d "$storage_dir" ] || { echo "Folder storage tidak ditemukan: $storage_dir" >&2; exit 1; }
  # Arsip lewat stdout: tar membaca path "C:/..." sebagai host jarak jauh.
  tar czf - -C "$storage_dir" . > "$work.tmp/storage.tar.gz"
fi

# Dump tanpa tabel berarti mysqldump gagal (misalnya kata sandi salah). Substitusi proses, bukan
# pipa: grep -q berhenti lebih awal dan SIGPIPE ke gzip dianggap gagal oleh pipefail.
grep -q 'CREATE TABLE' < <(gzip -dc "$work.tmp/db.sql.gz") || { echo "Dump basis data kosong atau gagal." >&2; exit 1; }

if [ -n "$ai_data" ]; then
  echo "3/3 teks layanan AI dari $ai_data (tanpa audio)"
  [ -d "$ai_data" ] || { echo "Folder data AI tidak ditemukan: $ai_data" >&2; exit 1; }
  # Audio tidak dicadangkan (C5.5): unggahan, WAV ternormalisasi, dan MP3 pemutar dihapus retensi.
  tar czf - -C "$ai_data" --exclude=./uploads \
    --exclude='*.wav' --exclude='*.mp3' --exclude='*.m4a' --exclude='*.webm' \
    --exclude='*.ogg' --exclude='*.flac' --exclude='*.mp4' . > "$work.tmp/ai-data.tar.gz"
else
  echo "3/3 data AI dilewati (tanpa --ai-data)"
fi

( cd "$work.tmp" && sha256sum ./*.gz > SHA256SUMS )
mv "$work.tmp" "$work"
trap - EXIT
echo "Cadangan: $work"

if [ "$(date +%u)" = "$weekly_day" ]; then
  mkdir -p "$dest/weekly"
  cp -R "$work" "$dest/weekly/$name"
  echo "Salinan mingguan: $dest/weekly/$name"
fi

# Rotasi: simpan N cadangan terbaru per jenis (nama berawalan waktu, jadi urutan nama = urutan waktu).
rotate() {
  local dir="$1" keep="$2" old
  [ -d "$dir" ] || return 0
  find "$dir" -mindepth 1 -maxdepth 1 -type d -name 'sinora-*' ! -name '*.tmp' | sort -r | tail -n +"$((keep + 1))" |
    while IFS= read -r old; do rm -rf "$old"; echo "Menghapus cadangan lama: $old"; done
}
rotate "$dest/daily" "$keep_daily"
rotate "$dest/weekly" "$keep_weekly"
