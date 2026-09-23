---
name: mulai-tugas
description: Memulai satu tugas SINORA dari issue atau checklist panduan peran. Gunakan saat pengguna mengetik /mulai-tugas atau meminta mulai mengerjakan tugas baru.
---

# Mulai tugas

1. Baca `CLAUDE.local.md` untuk mengetahui peran pengguna. Jika tidak ada, tanyakan perannya.
2. Ambil deskripsi tugas dari argumen pengguna. Jika berupa nomor issue, jalankan `gh issue view <nomor>`.
3. Baca hanya bagian panduan peran (`docs/roles/ROLE_*.md`) yang relevan dengan tugas, serta kebutuhan terkait di `docs/srs/kebutuhan.md` dan skema terkait di `contracts/`.
4. Pastikan semua file yang akan diubah berada di path milik peran. Jika tidak, hentikan dan jelaskan kepada pengguna siapa pemiliknya.
5. Periksa titik tunggu (tabel T1 sampai T12 di panduan). Jika tugas bergantung pada pekerjaan peran lain yang belum ada, usulkan cara kerja dengan fixture atau mock.
6. Buat branch dari `main` terbaru dengan awalan peran (`web/`, `ai/`, `plat/`, `eval/`).
7. Tulis rencana singkat: file yang diubah, tes yang ditulis, kriteria selesai, ID kebutuhan. Tunggu persetujuan pengguna sebelum menulis kode.
