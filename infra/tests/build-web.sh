#!/usr/bin/env bash
# Uji build-web.sh --jika-berubah dan --cek tanpa Docker: skrip disalin ke root palsu dan
# `docker` diganti stub yang mencatat langkah (composer/node) lalu membuat berkas hasilnya.
# Pemakaian: bash infra/tests/build-web.sh
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

root="$tmp/repo"
web="$root/apps/web"
stub="$tmp/bin"
log="$tmp/docker.log"
mkdir -p "$root/infra/scripts" "$web/resources/views" "$web/resources/js" "$stub"
cp "$repo/infra/scripts/build-web.sh" "$root/infra/scripts/"
echo '{"packages":[]}' > "$web/composer.lock"
echo '{}' > "$web/composer.json"
echo '{}' > "$web/package.json"
echo '{"lockfileVersion":3}' > "$web/package-lock.json"
echo 'export default {}' > "$web/vite.config.js"
echo '<div class="p-4"></div>' > "$web/resources/views/contoh.blade.php"
echo 'console.log(1)' > "$web/resources/js/app.js"

# Stub docker: mengenali langkah dari image, membuat hasilnya di apps/web.
cat > "$stub/docker" <<EOF
#!/usr/bin/env bash
case " \$* " in
  *" composer:2 "*) echo composer >> "$log"; mkdir -p "$web/vendor"; touch "$web/vendor/autoload.php" ;;
  *" node:22-slim "*) echo node >> "$log"; mkdir -p "$web/public/build"; echo '{}' > "$web/public/build/manifest.json" ;;
  *) echo "docker tak terduga: \$*" >> "$log"; exit 1 ;;
esac
[ -z "\${DOCKER_GAGAL:-}" ] || exit 1
EOF
chmod +x "$stub/docker"
export PATH="$stub:$PATH"

gagal=0
langkah() { if [ -f "$log" ]; then tr '\n' ' ' < "$log" | sed 's/ $//'; fi; rm -f "$log"; }
harap() { # harap <keterangan> <langkah-yang-diharapkan> <perintah...>
  local ket="$1" mau="$2"; shift 2
  "$@" >/dev/null
  local dapat; dapat="$(langkah)"
  if [ "$dapat" = "$mau" ]; then echo "ok   $ket"; else echo "GAGAL $ket: harap [$mau], dapat [$dapat]"; gagal=1; fi
}
cek_status() { # cek_status <keterangan> <kode-keluar-yang-diharapkan>
  local kode=0
  bash "$root/infra/scripts/build-web.sh" --cek >/dev/null || kode=$?
  if [ "$kode" = "$2" ]; then echo "ok   $1"; else echo "GAGAL $1: harap keluar $2, dapat $kode"; gagal=1; fi
}
bw() { bash "$root/infra/scripts/build-web.sh" "$@"; }

cek_status "--cek: belum pernah dibangun" 1
harap "pertama kali: composer dan aset dibangun" "composer node" bw --jika-berubah
cek_status "--cek: terbaru setelah dibangun" 0
harap "tanpa perubahan: tidak ada yang dibangun" "" bw --jika-berubah

echo '<div class="p-8"></div>' > "$web/resources/views/contoh.blade.php"
harap "view berubah (kelas Tailwind): hanya aset" "node" bw --jika-berubah

echo '{"lockfileVersion":3,"x":1}' > "$web/package-lock.json"
harap "package-lock.json berubah: hanya aset" "node" bw --jika-berubah

echo '{"packages":["chillerlan/php-qrcode"]}' > "$web/composer.lock"
cek_status "--cek: composer.lock berubah" 1
harap "composer.lock berubah: composer lalu aset (CSS Flux dari vendor)" "composer node" bw --jika-berubah

rm "$web/public/build/manifest.json"
harap "manifest hilang: aset dibangun ulang" "node" bw --jika-berubah

rm "$web/vendor/autoload.php"
# Lock tidak berubah, jadi vendor yang dipasang ulang identik dan aset tidak perlu dibangun.
harap "vendor hilang: hanya composer" "composer" bw --jika-berubah

harap "tanpa opsi: selalu membangun keduanya" "composer node" bw

# Mesin pengembang: vendor berisi paket dev (Pest, Pint). --jika-berubah tidak boleh
# menggantinya dengan --no-dev, tetapi aset tetap dibangun ulang bila perlu.
mkdir -p "$web/vendor/composer"
printf '{\n    "packages": [],\n    "dev": true,\n    "dev-package-names": ["pestphp/pest"]\n}\n' > "$web/vendor/composer/installed.json"
echo '{"packages":["dev-mesin"]}' > "$web/composer.lock"
harap "vendor dev + lock berubah: composer dilewati, aset dibangun" "node" bw --jika-berubah
keluaran="$(bw --jika-berubah)"
if [[ "$keluaran" == *"paket dev"* ]]; then echo "ok   vendor dev dilaporkan"; else echo "GAGAL vendor dev tidak dilaporkan"; gagal=1; fi
langkah >/dev/null
harap "tanpa opsi: vendor dev tetap diganti (perintah eksplisit)" "composer node" bw
rm -rf "$web/vendor/composer"
bw >/dev/null; langkah >/dev/null

# Build gagal tidak boleh menandai terbaru, supaya dicoba lagi pada start berikutnya.
echo '{"packages":["lain"]}' > "$web/composer.lock"
if DOCKER_GAGAL=1 bw --jika-berubah >/dev/null 2>&1; then echo "GAGAL build gagal harus keluar non-nol"; gagal=1; else echo "ok   build gagal keluar non-nol"; fi
langkah >/dev/null
cek_status "--cek: tetap perlu dibangun setelah build gagal" 1

kode=0; bw --tak-dikenal >/dev/null 2>&1 || kode=$?
if [ "$kode" = 2 ]; then echo "ok   opsi tak dikenal ditolak"; else echo "GAGAL opsi tak dikenal: keluar $kode"; gagal=1; fi

exit "$gagal"
