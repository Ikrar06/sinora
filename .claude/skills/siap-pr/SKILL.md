---
name: siap-pr
description: Menyiapkan dan membuka pull request SINORA setelah tugas selesai. Gunakan saat pengguna mengetik /siap-pr atau meminta membuat PR.
---

# Siap PR

1. Tampilkan `git status` dan `git diff --stat`. Pastikan tidak ada file di luar path milik peran, dan tidak ada `.env`, audio, model, atau data rapat.
2. Jalankan linter dan tes untuk bagian yang diubah (perintah ada di `CLAUDE.md`). Jika ada yang gagal, perbaiki dulu atau laporkan ke pengguna.
3. Jika ada perubahan di `contracts/`, jalankan semua validasi di `contracts/README.md`.
4. Commit dengan Conventional Commits dan ID kebutuhan.
5. Push branch, lalu `gh pr create` dengan isi mengikuti `.github/pull_request_template.md`: ringkasan, KF/KNF/UC, cara menguji, dampak kontrak.
6. Tampilkan tautan PR dan sebutkan reviewer yang perlu diminta berdasarkan `.github/CODEOWNERS`.
