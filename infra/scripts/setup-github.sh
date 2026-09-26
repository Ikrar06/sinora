#!/usr/bin/env bash
# Membuat label dan milestone SINORA di repo GitHub. Jalankan sekali oleh Orang C.
# Pemakaian: REPO=org/sinora ./infra/scripts/setup-github.sh
set -euo pipefail
REPO="${REPO:?Set REPO=owner/nama-repo}"

label() { gh label create "$1" --repo "$REPO" --color "$2" --description "$3" --force; }

label "peran:A" "4F46E5" "Web (Laravel)"
label "peran:B" "0EA5E9" "AI (Python)"
label "peran:C" "10B981" "Platform, data, QA"
label "tugas" "CBD5E1" "Tugas dari checklist panduan"
label "bug" "DC2626" "Kesalahan"
label "contract-change" "F59E0B" "Perubahan contracts/ (wajib disetujui A dan B)"
label "mitra" "8B5CF6" "Terkait masukan atau kebutuhan mitra"
label "gpu-schedule" "64748B" "Jadwal pemakaian PC RTX 3060"
label "blocked" "000000" "Menunggu pekerjaan peran lain"
for i in $(seq -w 1 24); do label "kf:KF-$i" "E2E8F0" "Kebutuhan fungsional KF-$i"; done

milestone() {
  gh api "repos/$REPO/milestones" -f title="$1" -f due_on="$2T23:59:59Z" -f description="$3" >/dev/null \
    || echo "Milestone '$1' mungkin sudah ada"
}
milestone "M0 Fondasi"            "2026-10-01" "Repo, kontrak v1.0, skeleton, mock AI, CI"
milestone "M1 Jalur masing-masing" "2026-10-22" "Web dengan mock, AI CLI, dataset dan benchmark"
milestone "M2 Integrasi"          "2026-11-05" "Rekaman nyata sampai PDF bertanda tangan"
milestone "M3 MVP"                "2026-11-12" "Demo MVP ke mitra"
milestone "M4 Fitur lengkap"      "2026-12-03" "Semua KF Tinggi"
milestone "M5 Evaluasi dan UAT"   "2026-12-17" "API publik, evaluasi, UAT"
milestone "M6 Serah terima"       "2026-12-24" "Dokumentasi, video, Expo"
echo "Selesai. Atur proteksi branch main dan GitHub Projects secara manual (lihat ROLE_C_PLATFORM.md C3)."
