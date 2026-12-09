#!/usr/bin/env bash
# Uji start.sh tanpa Docker, systemd, atau Tailscale: skrip disalin ke root palsu dan perintah
# luar diganti stub yang mencatat panggilan. Memeriksa catatan deploy dari PC GPU (#96):
# vendor/aset dibangun ulang bila lock berubah, package:discover dijalankan, artisan tidak
# berjalan sebagai root, pemilik storage/ dipulihkan, dan pemulihan bind mount membuat ulang
# web dan cron, serta migrasi baru dijalankan.
# Pemakaian: bash infra/tests/start.sh
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

root="$tmp/repo"
web="$root/apps/web"
stub="$tmp/bin"
log="$tmp/panggilan.log"
tidak_tertulis="$tmp/tidak-tertulis"
mkdir -p "$root/infra/scripts" "$web/resources/views" "$stub"
cp "$repo/infra/scripts/start.sh" "$repo/infra/scripts/build-web.sh" "$root/infra/scripts/"
echo 'WEB_FORWARD_PORT=8000' > "$root/infra/.env"
echo '{"packages":[]}' > "$web/composer.lock"
echo '<div></div>' > "$web/resources/views/a.blade.php"

cat > "$stub/docker" <<EOF
#!/usr/bin/env bash
a=" \$* "
case "\$a" in
  *" composer:2 "*) echo "build composer" >> "$log"; mkdir -p "$web/vendor"; touch "$web/vendor/autoload.php"
                    [ -z "\${STUB_BUILD_GAGAL:-}" ] || exit 1 ;;
  *" node:22-slim "*) echo "build node" >> "$log"; mkdir -p "$web/public/build"; echo '{}' > "$web/public/build/manifest.json" ;;
  *" up -d "*) echo "up \${a#* up -d }" | sed 's/ *\$//' >> "$log" ;;
  # Path relatif: Git Bash mengubah argumen berawalan / menjadi path Windows sebelum sampai ke docker.
  *" exec -T web test -f public/index.php "*) [ -z "\${STUB_INDEX_HILANG:-}" ] ;;
  *" exec -T web test -f "*) echo "path absolut \$*" >> "$log"; exit 1 ;;
  *" exec -T -u www-data web find "*) cat "$tidak_tertulis" 2>/dev/null || true ;;
  *" exec -T web chown "*) echo "chown \${a#* chown }" | sed 's/ *\$//' >> "$log"; rm -f "$tidak_tertulis" ;;
  *" exec -T -u www-data web php artisan "*)
      perintah="\${a#* artisan }"; perintah="\${perintah%% *}"
      echo "artisan www-data \$perintah" >> "$log"
      [ "\$perintah" != package:discover ] || [ -z "\${STUB_DISCOVER_GAGAL:-}" ] || exit 1
      [ "\$perintah" != migrate ] || [ -z "\${STUB_MIGRATE_GAGAL:-}" ] ;;
  *" php artisan "*) echo "artisan ROOT \$*" >> "$log" ;;
  *) echo "docker lain \$*" >> "$log" ;;
esac
EOF
# Stub curl: STUB_HTTP tetap, atau STUB_HTTP_URUTAN berurutan per panggilan (nilai terakhir diulang).
cat > "$stub/curl" <<EOF
#!/usr/bin/env bash
if [ -n "\${STUB_HTTP_URUTAN:-}" ]; then
  n=\$(( \$(cat "$tmp/curl-n" 2>/dev/null || echo 0) + 1 )); echo "\$n" > "$tmp/curl-n"
  read -ra urutan <<< "\$STUB_HTTP_URUTAN"
  i=\$(( n <= \${#urutan[@]} ? n - 1 : \${#urutan[@]} - 1 ))
  echo "\${urutan[\$i]}"
else
  echo "\${STUB_HTTP:-200}"
fi
EOF
printf '#!/bin/sh\nexit 1\n' > "$stub/systemctl"
printf '#!/bin/sh\nexit 1\n' > "$stub/tailscale"
printf '#!/bin/sh\nexit 0\n' > "$stub/sleep"
chmod +x "$stub"/*
export PATH="$stub:$PATH"

gagal=0
keluaran="$tmp/keluaran.txt"
jalankan() { rm -f "$log" "$tmp/curl-n"; kode=0; bash "$root/infra/scripts/start.sh" > "$keluaran" 2>&1 || kode=$?; touch "$log"; }
ok() { echo "ok   $1"; }
salah() { echo "GAGAL $1"; gagal=1; }
ada() { if grep -qxF -- "$2" "$log"; then ok "$1"; else salah "$1: tidak ada [$2] di:"; sed 's/^/      /' "$log"; fi; }
tidak_ada() { if grep -qF -- "$2" "$log"; then salah "$1: ada [$2]"; else ok "$1"; fi; }
sebelum() { # sebelum <ket> <baris-a> <baris-b>: a tercatat sebelum b
  local na nb
  na="$(grep -nxF -- "$2" "$log" | head -n 1 | cut -d: -f1 || true)"
  nb="$(grep -nxF -- "$3" "$log" | head -n 1 | cut -d: -f1 || true)"
  if [ -n "$na" ] && [ -n "$nb" ] && [ "$na" -lt "$nb" ]; then ok "$1"; else salah "$1 (a=$na b=$nb)"; fi
}
keluar() { if [ "$kode" = "$2" ]; then ok "$1"; else salah "$1: keluar $kode"; sed 's/^/      /' "$keluaran"; fi; }
tertulis() { if grep -qF -- "$2" "$keluaran"; then ok "$1"; else salah "$1: tidak ada [$2] di keluaran"; fi; }

echo "-- clone baru: vendor dan aset belum ada"
jalankan
keluar "start berhasil" 0
ada "vendor dibangun" "build composer"
ada "aset dibangun" "build node"
sebelum "build sebelum container dinyalakan" "build composer" "up mysql web cron"
ada "package:discover sebagai www-data" "artisan www-data package:discover"
ada "migrate sebagai www-data" "artisan www-data migrate"
sebelum "migrate setelah package:discover" "artisan www-data package:discover" "artisan www-data migrate"
ada "view:clear sebagai www-data" "artisan www-data view:clear"
ada "config:clear sebagai www-data" "artisan www-data config:clear"
tidak_ada "tidak ada artisan sebagai root" "artisan ROOT"
tidak_ada "tidak ada chown bila semua dapat ditulis" "chown"
tidak_ada "exec tanpa path absolut (aman di Git Bash)" "path absolut"
tidak_ada "tidak dibuat ulang bila web sehat" "force-recreate"

echo "-- start ulang tanpa perubahan"
jalankan
keluar "start berhasil" 0
tidak_ada "tidak membangun ulang" "build "
ada "package:discover tetap dijalankan" "artisan www-data package:discover"
ada "migrate tetap dijalankan (migrasi baru dari git pull)" "artisan www-data migrate"

echo "-- composer.lock berubah setelah git pull (paket QR baru)"
echo '{"packages":["chillerlan/php-qrcode"]}' > "$web/composer.lock"
jalankan
ada "vendor dibangun ulang" "build composer"
sebelum "package:discover setelah vendor baru" "build composer" "artisan www-data package:discover"

echo "-- laravel.log milik root"
echo "storage/logs/laravel.log" > "$tidak_tertulis"
jalankan
keluar "start berhasil" 0
ada "pemilik storage dan bootstrap/cache dipulihkan" "chown -R www-data:www-data storage bootstrap/cache"
sebelum "pemilik dipulihkan sebelum artisan" "chown -R www-data:www-data storage bootstrap/cache" "artisan www-data package:discover"
tertulis "jumlah berkas dilaporkan" "1 berkas"

echo "-- bind mount belum tersambung (HTTP 404)"
STUB_HTTP=404 jalankan
ada "web dan cron dibuat ulang" "up --force-recreate web cron"

echo "-- Apache belum siap sesaat setelah start (HTTP 000, 000, lalu 200)"
STUB_HTTP_URUTAN="000 000 200" jalankan
keluar "start berhasil" 0
tidak_ada "tidak dibuat ulang tanpa perlu" "force-recreate"
tertulis "status akhir 200" "web HTTP 200"

echo "-- web tidak pernah menjawab (HTTP 000 terus)"
STUB_HTTP=000 jalankan
ada "web dan cron dibuat ulang" "up --force-recreate web cron"

echo "-- index.php tidak terlihat"
STUB_INDEX_HILANG=1 jalankan
ada "web dan cron dibuat ulang" "up --force-recreate web cron"

echo "-- build gagal (misalnya offline saat Expo)"
echo '{"packages":["lain"]}' > "$web/composer.lock"
STUB_BUILD_GAGAL=1 jalankan
keluar "start tetap berhasil" 0
ada "container tetap dinyalakan" "up mysql web cron"
tertulis "peringatan build" "Peringatan: vendor atau aset web gagal dibangun"

echo "-- package:discover gagal"
STUB_DISCOVER_GAGAL=1 jalankan
keluar "start tetap berhasil" 0
tertulis "peringatan package:discover" "Peringatan: php artisan package:discover gagal"

echo "-- migrate gagal"
STUB_MIGRATE_GAGAL=1 jalankan
keluar "start tetap berhasil" 0
tertulis "peringatan migrate" "Peringatan: php artisan migrate gagal"

echo "-- infra/.env belum ada"
rm "$root/infra/.env"
jalankan
keluar "berhenti dengan galat" 1
tidak_ada "tidak menyalakan apa pun" "up "

exit "$gagal"
