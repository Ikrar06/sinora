# Daftar cek demo Expo

Daftar cek untuk demo SINORA di Expo (M6). Langkah teknis sisi AI ada di `services/ai/docs/demo.md`; bagian ini merangkum yang harus siap dari semua peran. Prinsipnya: demo tetap berjalan bila internet mati, bila PC GPU bermasalah, atau bila pemrosesan langsung terlalu lama.

## Tiga lapis cadangan

| Lapis | Dipakai bila | Isi |
|---|---|---|
| 1. Langsung | Semua normal | Web dan AI di jaringan lokal, rekam atau unggah sampel pendek, proses langsung |
| 2. Hasil tersimpan | Pemrosesan lambat atau AI bermasalah | Rapat yang sudah diproses: satu final ber-QR, satu siap disunting |
| 3. Video | Laptop atau PC GPU tidak menyala | Video layar alur lengkap, disimpan di dua perangkat dan satu flashdisk |

## H-7

- [ ] Uji demo tanpa internet sesuai `services/ai/docs/demo.md` bagian "Demo tanpa internet": Wi-Fi dimatikan, layanan dinyalakan ulang, `doctor`, satu job sampel, satu sesi live. Log worker tidak boleh berisi percobaan unduh.
- [x] Rekam video cadangan alur lengkap (masuk, rekam, proses, editor, Salin Teks, tanda tangan, PDF, pindai QR), 3 sampai 5 menit, tanpa data rapat Brida asli. *(10 Des 2026: 2 menit 55 detik, rekaman contoh fixture kontrak, di PC GPU `~/sinora-lab/presentasi/video/`. Di sana ada juga skrip rekam ulang Playwright dan sunting ffmpeg untuk dipakai bila UI berubah. Video tidak masuk Git.)*
- [ ] Salin video cadangan ke dua perangkat dan satu flashdisk.
- [ ] Laptop cadangan: repo di versi yang sama, `vendor` dan `public/build` sudah dibangun, data demo sudah dimuat, dan dapat menjalankan web dengan AI dari PC GPU maupun dengan AI mock bila PC GPU tidak ada.
- [ ] Poster atau kartu QR menuju dokumentasi (`docs/`) dan halaman verifikasi contoh.

## H-1

- [ ] Perbarui kode: checkout utama di branch `main`, lalu `git pull` dan perbarui layanan AI. `start.sh` membangun ulang vendor/aset bila berubah dan menjalankan `package:discover` serta `migrate --force`.
- [ ] Checkout yang di-mount container web (mis. `~/sinora`) tetap di `main` sampai Expo selesai. Container menyajikan berkas checkout itu langsung, jadi pindah branch di sana mengubah aplikasi yang sedang didemokan. Kerja pengembangan dilakukan di worktree terpisah (`git worktree add`).
- [ ] `APP_URL` dan `AI_PUBLIC_URL` sesuai alamat yang dipakai di lokasi (IP lokal tanpa tunnel, atau alamat tunnel). Setelah mengubah `APP_URL`, buat ulang `web` **dan** `cron`.
- [ ] Di `infra/.env` (jalur compose, `start.sh`), `WEB_AI_SERVICE_URL` dan `WEB_AI_CALLBACK_URL` terisi alamat AI asli dan callback web. Container web membaca keduanya, bukan `AI_SERVICE_URL`; bila `WEB_AI_SERVICE_URL` kosong, web diam-diam memakai `ai-mock`. Cek dengan `docker compose exec web printenv AI_SERVICE_URL`.
- [ ] `APP_ENV=production` dan `APP_DEBUG=false`.
- [ ] Nyalakan dengan `bash infra/scripts/start.sh`; halaman masuk menjawab 200, `/v1/health` AI menjawab.
- [ ] Data demo: satu rapat 60 menit sudah diproses dan final (ber-QR), satu rapat siap disunting, dan sampel pendek (`contracts/fixtures/sample_meeting_30s.wav`, sekitar 30 detik) untuk proses langsung.
- [ ] Hapus rapat uji yang tidak dipakai agar dasbor rapi.
- [ ] Tidak ada job berat di antrean dan tidak ada benchmark terjadwal di PC GPU.
- [ ] Mode tidur PC GPU dimatikan (lihat `services/ai/docs/demo.md`).
- [ ] Ponsel untuk memindai QR dapat membuka alamat web.

## Hari H, sebelum pengunjung datang

- [ ] Jalankan ulang `bash infra/scripts/start.sh` walau stack sudah menyala sejak H-1, lalu pastikan halaman masuk menjawab 200. Di WSL, bind mount web bisa putus diam-diam (web menjawab 404 untuk semua halaman); `start.sh` mendeteksi dan membuat ulang `web` dan `cron`.
- [ ] `nvidia-smi` tidak menunjukkan aplikasi lain; `curl localhost:11434/api/ps` kosong.
- [ ] Satu kali proses sampel pendek berhasil (sekitar 1 menit).
- [ ] Mikrofon diuji di halaman rekam, dan **Salin Teks** diuji di editor. Keduanya dijalankan dari peramban di PC GPU sendiri (`localhost`), karena perekaman dan Clipboard API butuh HTTPS atau `localhost`. Lewat IP LAN dengan HTTP, mikrofon ditolak dan Salin Teks jatuh ke salin manual.
- [ ] Video cadangan terbuka di tab atau pemutar terpisah.
- [ ] Akun demo masuk di dua tab: notulis dan pimpinan (untuk tanda tangan).

## Alur demo singkat (5 menit)

1. Masalah: notula SIGAP diketik manual dari ingatan atau rekaman.
2. Rekam 30 detik percakapan pengunjung, tunjukkan transkrip live (pratinjau).
3. Sambil menunggu, buka rapat yang sudah diproses: editor dengan bukti per paragraf dan paragraf bertanda yang wajib dikonfirmasi.
4. **Salin Teks** dan tempel ke kolom contoh SIGAP.
5. Tanda tangan, PDF terbit, pindai QR dengan ponsel pengunjung.
6. Kembali ke rapat 30 detik yang tadi diproses.

## Bila terjadi masalah

| Gejala | Tindakan |
|---|---|
| Pemrosesan tidak bergerak | Lanjut ke lapis 2; periksa log worker setelah sesi |
| Halaman web galat 500 | `docker compose logs web`; periksa pemilik `storage/`, `package:discover`, dan migrasi (`start.sh` menjalankan ketiganya) |
| Semua halaman web 404 | Bind mount putus: jalankan ulang `bash infra/scripts/start.sh` (membuat ulang `web` dan `cron`) |
| Peramban menolak mikrofon | Pakai peramban di PC GPU (`localhost`) atau unggah sampel |
| QR tidak bisa dibuka ponsel | Ponsel belum di jaringan yang sama atau `APP_URL` salah; tunjukkan halaman verifikasi di laptop |
| PC GPU mati | Lapis 3 (video), atau laptop cadangan dengan AI mock untuk menunjukkan antarmuka |
