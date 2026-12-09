#!/usr/bin/env bash
# Uji backup.sh dan restore.sh --compose memakai volume storage dari proyek compose yang sama
# dengan basis datanya, tanpa Docker: `docker` diganti stub yang mencatat panggilan. Proyek
# ditentukan seperti docker compose: COMPOSE_PROJECT_NAME di lingkungan, lalu infra/.env, lalu
# "sinora". Bila tidak, pemulihan ke proyek terpisah (mis. uji pemulihan) mengosongkan storage
# stack utama.
# Pemakaian: bash infra/tests/cadangan-proyek.sh
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

root="$tmp/repo"
stub="$tmp/bin"
log="$tmp/docker.log"
mkdir -p "$root/infra/scripts" "$stub"
cp "$repo/infra/scripts/backup.sh" "$repo/infra/scripts/restore.sh" "$root/infra/scripts/"

cat > "$stub/docker" <<EOF
#!/usr/bin/env bash
echo "\$*" >> "$log"
case " \$* " in
  *" exec -T mysql "*mysqldump*) echo "CREATE TABLE uji (id INT);" ;;
  *" exec -T mysql "*) cat > /dev/null ;;
  *" volume inspect "*) ;;
  *" run --rm -i "*) cat > /dev/null ;;
  *" run --rm "*) printf 'isi' | gzip ;;
esac
EOF
chmod +x "$stub/docker"
export PATH="$stub:$PATH"
unset COMPOSE_PROJECT_NAME

gagal=0
ok() { echo "ok   $1"; }
salah() { echo "GAGAL $1"; sed 's/^/      /' "$log"; gagal=1; }
pakai() { if grep -qF -- "$2" "$log"; then ok "$1"; else salah "$1: tidak ada [$2]"; fi; }
tanpa() { if grep -qF -- "$2" "$log"; then salah "$1: ada [$2]"; else ok "$1"; fi; }
cadangkan() { rm -f "$log"; "$@" bash "$root/infra/scripts/backup.sh" --compose --dest "$tmp/cadangan" >/dev/null; }
terakhir() { find "$tmp/cadangan/daily" -mindepth 1 -maxdepth 1 -type d -name 'sinora-*' | sort | tail -n 1; }
pulihkan() { local src; src="$(terakhir)"; rm -f "$log"; "$@" bash "$root/infra/scripts/restore.sh" "$src" --compose --yes >/dev/null; }

echo 'COMPOSE_PROJECT_NAME=sinora' > "$root/infra/.env"

echo "-- proyek dari infra/.env"
cadangkan env
pakai "cadangan memakai storage proyek infra/.env" "sinora_web_storage:/s:ro"
pulihkan env
pakai "pemulihan memakai storage proyek infra/.env" "sinora_web_storage:/s"

echo "-- COMPOSE_PROJECT_NAME di lingkungan mengalahkan infra/.env (seperti docker compose)"
sleep 1  # nama cadangan berdasarkan detik
cadangkan env COMPOSE_PROJECT_NAME=sinora-pulih
pakai "cadangan memakai storage proyek lingkungan" "volume inspect sinora-pulih_web_storage"
tanpa "cadangan tidak menyentuh storage stack utama" "sinora_web_storage"
pulihkan env COMPOSE_PROJECT_NAME=sinora-pulih
pakai "pemulihan memakai storage proyek lingkungan" "sinora-pulih_web_storage:/s"
tanpa "pemulihan tidak mengosongkan storage stack utama" "sinora_web_storage"

echo "-- infra/.env tanpa COMPOSE_PROJECT_NAME"
sleep 1
echo 'DB_PASSWORD=x' > "$root/infra/.env"
cadangkan env
pakai "bawaan sinora" "sinora_web_storage:/s:ro"

exit "$gagal"
