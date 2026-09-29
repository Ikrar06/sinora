# Demo

## Sebelum demo (checklist)

1. Layanan menyala: `systemctl --user status sinora-ai-redis sinora-ai-api sinora-ai-worker`.
2. `SINORA_AI_MODE=real SINORA_AI_REAL_ENGINES=all HF_HUB_OFFLINE=1 uv run sinora-ai doctor` harus "Siap.".
3. Model Ollama tidak tertinggal di VRAM: `curl localhost:11434/api/ps` kosong. Tidak ada aplikasi lain yang memakai GPU (`nvidia-smi`).
4. Bila web di internet: `deploy/funnel.sh on`, lalu `curl https://<alamat>:8443/v1/health` dari perangkat lain.
5. Uji cepat: unggah `contracts/fixtures/sample_meeting_30s.wav` dari web; hasil keluar sekitar 1 menit.
6. Cegah PC tidur: `powercfg /change standby-timeout-ac 0` (kembalikan setelahnya), atau PowerToys Awake.

## Alur demo

1. **Rapat pendek:** unggah atau rekam dari halaman rapat. Tahap tampil sesuai `stage` dari callback atau polling.
2. **Rapat panjang:** rekaman 60 menit butuh sekitar 19 menit (KNF-13 ≤ 20 menit). Bila waktu terbatas, pakai **hasil cadangan** yang sudah diproses sebelumnya dan disimpan lokal di PC GPU (tidak di-commit).
3. **Transkrip live:** buka halaman rekam. Selama sesi live aktif, worker menunda mulai job batch, jadi jangan memulai rapat panjang bersamaan.
4. **Editor:** tunjukkan paragraf atau butir bertanda (`flagged`) yang harus dikonfirmasi sebelum Salin Teks, tanda tangan, dan ekspor.

## Mode demo gabungan web + AI di PC GPU

AI berjalan sebagai service systemd. Web profil `shared-hosting-like` dinyalakan **tanpa** `ai-mock`, karena keduanya bentrok di port 8100.
- Server web memanggil AI lewat `http://host.docker.internal:8100`, dan callback AI → web lewat `http://127.0.0.1:8000`. Keduanya tidak lewat internet.
- Bila perlu diakses dari luar, Funnel web memakai port 443 dan Funnel AI port 8443.

Skrip gabungan (`demo.sh`) masih disimpan lokal di PC GPU dan diusulkan ke `infra/` milik C (issue #8). Temuan yang harus diatasi:
- izin `storage/` saat `apps/web` di-bind dari WSL;
- `vendor/` dan `public/build` harus dibangun lebih dulu.

## Demo tanpa internet (Expo)

Tujuan: semua berjalan di jaringan lokal tanpa panggilan keluar (KNF-01, R12).

1. Web dan AI di jaringan lokal yang sama (atau keduanya di PC GPU), **tanpa tunnel**. Isi `APP_URL`, `AI_PUBLIC_URL`, dan `AI_SERVICE_URL` dengan alamat IP lokal (misalnya `http://192.168.1.10:8000` dan `http://192.168.1.10:8100`). Origin harus sama persis dengan yang dibuka di peramban.
2. Semua model sudah di cache (`HF_HUB_OFFLINE=1`) dan Ollama lokal. `doctor` tidak butuh internet.
3. **Uji sebelum hari demo:** matikan Wi-Fi atau cabut internet, restart layanan, jalankan `doctor`, satu job sampel, dan satu sesi live. Periksa log worker; tidak boleh ada percobaan unduh (galat `LocalEntryNotFoundError` berarti cache belum lengkap).
4. Peramban di laptop lain butuh akses HTTP ke IP PC GPU. `getUserMedia` untuk rekam dan live hanya berjalan di origin aman (HTTPS atau `localhost`), jadi untuk rekam dari perangkat lain pakai peramban di PC GPU itu sendiri (`localhost`), atau siapkan HTTPS lokal bersama C.
5. Siapkan hasil cadangan rapat panjang, karena pemrosesan 60 menit memakan sekitar 19 menit.
