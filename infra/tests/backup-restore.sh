#!/usr/bin/env bash
# Uji pulang-pergi backup.sh dan restore.sh (KNF-18) pada profil compose shared-hosting-like yang
# sudah berjalan dan termigrasi: data yang diubah setelah cadangan kembali seperti semula,
# cadangan rusak ditolak, dan rotasi menyimpan KEEP_DAILY cadangan terbaru.
# Pemakaian: bash infra/tests/backup-restore.sh
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
if [ -n "${MSYSTEM:-}" ]; then
  export MSYS_NO_PATHCONV=1
  root="$(cd "$root" && pwd -W)"
fi
dc=(docker compose -f "$root/infra/docker-compose.yml" --profile shared-hosting-like)
dest="$(mktemp -d)"
trap 'rm -rf "$dest"' EXIT

# Variabel diperluas di dalam container.
# shellcheck disable=SC2016
sql() { "${dc[@]}" exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -N "$MYSQL_DATABASE"' <<< "$1"; }
private() { "${dc[@]}" exec -T -u www-data web sh -c "cd storage/app/private && $1"; }
fail() { echo "GAGAL: $1" >&2; exit 1; }

echo "== keadaan awal"
sql "DELETE FROM glossary_terms WHERE term IN ('UJI-CADANGAN','UJI-SETELAH');
     INSERT INTO glossary_terms (term, created_at, updated_at) VALUES ('UJI-CADANGAN', NOW(), NOW());"
private 'rm -f uji-*.txt && echo isi-asli > uji-penanda.txt'

echo "== cadangan"
bash "$root/infra/scripts/backup.sh" --compose --dest "$dest"
backup="$(find "$dest/daily" -mindepth 1 -maxdepth 1 -type d -name 'sinora-*' | sort | tail -n 1)"
for f in db.sql.gz storage.tar.gz SHA256SUMS; do [ -f "$backup/$f" ] || fail "$f tidak ada di cadangan"; done

echo "== ubah data setelah cadangan"
sql "DELETE FROM glossary_terms WHERE term = 'UJI-CADANGAN';
     INSERT INTO glossary_terms (term, created_at, updated_at) VALUES ('UJI-SETELAH', NOW(), NOW());"
private 'rm uji-penanda.txt && echo baru > uji-setelah.txt'
sql "CREATE TABLE uji_tabel_baru (id INT);"

echo "== data AI diminta tetapi tidak ada di cadangan: ditolak sebelum menimpa"
if bash "$root/infra/scripts/restore.sh" "$backup" --compose --ai-data "$dest/ai" --yes 2>/dev/null; then fail "pemulihan --ai-data tanpa ai-data.tar.gz diterima"; fi
[ "$(sql "SELECT COUNT(*) FROM glossary_terms WHERE term = 'UJI-SETELAH'")" = 1 ] || fail "basis data ditimpa padahal pemulihan ditolak"

echo "== pulihkan"
bash "$root/infra/scripts/restore.sh" "$backup" --compose --yes
[ "$(sql "SELECT COUNT(*) FROM glossary_terms WHERE term = 'UJI-CADANGAN'")" = 1 ] || fail "baris dari cadangan tidak kembali"
[ "$(sql "SELECT COUNT(*) FROM glossary_terms WHERE term = 'UJI-SETELAH'")" = 0 ] || fail "baris setelah cadangan masih ada"
[ "$(sql "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'uji_tabel_baru'")" = 0 ] || fail "tabel yang dibuat setelah cadangan masih ada"
"${dc[@]}" exec -T web php artisan migrate --force >/dev/null || fail "migrate gagal setelah pemulihan"
[ "$(private 'cat uji-penanda.txt')" = isi-asli ] || fail "berkas dari cadangan tidak kembali"
private 'test ! -e uji-setelah.txt' || fail "berkas setelah cadangan masih ada"
private 'touch uji-tulis.txt' || fail "storage/app/private tidak dapat ditulis web setelah pemulihan"

echo "== cadangan rusak ditolak"
cp -R "$backup" "$dest/rusak"
printf 'x' >> "$dest/rusak/storage.tar.gz"
if bash "$root/infra/scripts/restore.sh" "$dest/rusak" --compose --yes; then fail "cadangan rusak diterima"; fi
rm -rf "$dest/rusak"

echo "== rotasi"
for i in 1 2 3 4 5; do mkdir -p "$dest/daily/sinora-20000101-00000$i"; done
# Dua cadangan nyata (tadi dan sekarang) lebih baru daripada lima folder tahun 2000.
KEEP_DAILY=2 bash "$root/infra/scripts/backup.sh" --compose --dest "$dest" >/dev/null
[ "$(find "$dest/daily" -mindepth 1 -maxdepth 1 -type d | wc -l)" -eq 2 ] || fail "rotasi tidak menyisakan 2 cadangan"
[ -d "$backup" ] || fail "rotasi menghapus cadangan terbaru"
[ -z "$(find "$dest/daily" -mindepth 1 -maxdepth 1 -name 'sinora-2000*')" ] || fail "rotasi menyimpan cadangan lama"
if KEEP_DAILY=0 bash "$root/infra/scripts/backup.sh" --compose --dest "$dest" >/dev/null 2>&1; then fail "KEEP_DAILY=0 diterima"; fi
[ -d "$backup" ] || fail "KEEP_DAILY=0 menghapus cadangan"

sql "DELETE FROM glossary_terms WHERE term IN ('UJI-CADANGAN','UJI-SETELAH');"
private 'rm -f uji-*.txt'

echo "== mode hosting (mysqldump native, .env Laravel) + data AI tanpa audio, di container Linux"
project="${COMPOSE_PROJECT_NAME:-$(grep -E '^COMPOSE_PROJECT_NAME=' "$root/infra/.env" | cut -d= -f2)}"
docker run --rm --network "${project:-sinora}_default" -v "$root/infra:/repo/infra:ro" \
  -e DB_PW="$(grep -E '^DB_PASSWORD=' "$root/infra/.env" | cut -d= -f2)" mysql:8.4 bash -euo pipefail -c '
fail() { echo "GAGAL: $1" >&2; exit 1; }
printf "DB_HOST=mysql\nDB_PORT=3306\nDB_DATABASE=sinora\nDB_USERNAME=sinora\nDB_PASSWORD=\"%s\"\n" "$DB_PW" > /tmp/.env
mkdir -p /s/signatures /ai/jobs/j1 /ai/uploads/u1 /ai/idempotency
echo ttd > /s/signatures/a.png
echo "{}" > /ai/jobs/j1/result.json; echo "{}" > /ai/jobs/j1/stage_asr.json; echo "{}" > /ai/idempotency/k.json
echo audio > /ai/jobs/j1/normalized.wav; echo audio > /ai/jobs/j1/playback.mp3; echo audio > /ai/uploads/u1/part-1
bash /repo/infra/scripts/backup.sh --env /tmp/.env --storage /s --ai-data /ai --dest /b >/dev/null
b="$(ls -d /b/daily/sinora-*)"
[ "$(stat -c %a /b)" = 700 ] || fail "folder cadangan tidak ber-izin 700"
tar tzf "$b/ai-data.tar.gz" | grep -q "jobs/j1/result.json" || fail "checkpoint AI tidak ikut"
tar tzf "$b/ai-data.tar.gz" | grep -qE "\.(wav|mp3)$|uploads" && fail "audio ikut dicadangkan"
rm -rf /s/* /ai/*
bash /repo/infra/scripts/restore.sh "$b" --env /tmp/.env --storage /s --ai-data /ai --yes >/dev/null
[ "$(cat /s/signatures/a.png)" = ttd ] || fail "tanda tangan tidak kembali"
[ -f /ai/jobs/j1/stage_asr.json ] && [ -f /ai/idempotency/k.json ] || fail "data AI tidak kembali"
sed -i "s/^DB_PASSWORD=.*/DB_PASSWORD=salah/" /tmp/.env
if bash /repo/infra/scripts/backup.sh --env /tmp/.env --storage /s --dest /b2 >/dev/null 2>&1; then fail "kata sandi salah diterima"; fi
[ -z "$(ls -A /b2/daily)" ] || fail "cadangan setengah jadi tertinggal"
'
echo "Uji cadangan dan pemulihan lulus."
