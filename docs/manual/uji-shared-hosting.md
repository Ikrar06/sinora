# Uji profil `shared-hosting-like`

Catatan uji C10 (ROLE_C): alur Wajib harus berjalan tanpa Redis, Node, Chromium, dan ffmpeg di server web, dengan antrean lewat cron (ADR-003). Tambahkan satu baris setiap Hari Integrasi dan sebelum rilis.

## Cara menguji

1. Jalankan `bash e2e/jalankan.sh`. Skrip menyalakan proyek compose terpisah (`sinora-e2e`, profil `shared-hosting-like`: web, cron, MySQL, AI mock), lalu menjalankan skenario `e2e/tests/alur-utama.spec.js`. Di WSL dengan Node hanya terpasang di Windows, skrip memakai image Docker Playwright.
2. Selagi stack hidup (`E2E_TETAP_HIDUP=1`), periksa kontainer web:

   ```bash
   docker exec sinora-e2e-web-1 sh -c 'for b in redis-server node chromium ffmpeg; do command -v $b || echo "tidak ada: $b"; done'
   docker exec sinora-e2e-web-1 php artisan tinker --execute='echo json_encode([config("queue.default"), config("cache.default"), config("session.driver")]);'
   ```

   Harapan: keempat program tidak ada dan ketiga driver bernilai `database`.

### Menjalankan di Windows (Docker Desktop)

- **Jangan jalankan `jalankan.sh` dari checkout kerja.** `build-web.sh --jika-berubah` menjalankan `npm ci` di kontainer Linux atas `apps/web` yang sama, sehingga `node_modules` Windows diganti modul native Linux dan `npm run build` di Windows rusak. Pakai `git worktree` terpisah, misalnya `git worktree add ../sinora-e2e main`, lalu jalankan skrip dari sana.
- **Bind mount dari folder Windows lambat** (sekitar 7 detik per halaman), dan dari folder `%TEMP%` sempat muncul "Input/output error" acak saat PHP membaca `vendor`. Dari drive `D:` stabil. Angka waktu dari uji di Windows tidak mewakili shared hosting; ukur kinerja di PC demo (WSL), yang tidak terdampak.

## Cakupan skenario otomatis

Masuk sebagai notulis, buat rapat, unggah rekaman langsung ke layanan AI, proses menjadi draf, buka editor (paragraf menunjuk segmen transkrip), Konfirmasi Semua, Salin Teks, ajukan, tanda tangan, PDF terbit lewat antrean cron, verifikasi `/v/{kode}`, dan unggah PDF untuk pemeriksaan keaslian.

Belum tercakup otomatis dan masih diuji manual: rekam langsung dari mikrofon dengan pratinjau transkrip, tanda tangan pimpinan (alur dua penanda tangan), revisi notula final menjadi versi baru, halaman admin (glosarium, pengaturan, pengguna), dan penghapusan rekaman.

## Hasil

| Tanggal | Commit `main` | Lingkungan | Redis/Node/Chromium/ffmpeg | Driver antrean, cache, sesi | Skenario otomatis | Uji manual | Penguji |
|---|---|---|---|---|---|---|---|
| 8 Des 2026 | `ae48368` | PC demo (WSL, Docker), PHP 8.3.37, AI mock | Tidak ada | `database` (ketiganya) | Lulus (1 skenario, 2,1 menit) | Belum dijalankan pada tanggal ini | Ikrar |
| 12 Des 2026 | `1052b54` | Laptop A (Windows 11, Docker Desktop, Git Bash), PHP 8.3.37, AI mock | Tidak ada | `database` (ketiganya) | Tidak dijalankan (menunggu #155) | Lulus 17/17: rekam langsung + transkrip live, dua penanda tangan (pimpinan di akun sendiri dan di perangkat notulis), PDF lewat cron + verifikasi QR, revisi final + penanda digantikan, hapus rekaman, admin (glosarium, pengaturan, pengguna) | Deryl |
