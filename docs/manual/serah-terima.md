# Paket serah terima SINORA

Dokumen ini merangkum apa saja yang diserahkan tim SINORA kepada Badan Riset dan Inovasi Daerah (Brida) Kota Makassar pada akhir proyek (M6), serta langkah agar Brida dapat memasang, menjalankan, dan merawat SINORA sendiri. Daftar cek di bagian akhir diisi saat serah terima.

## 1. Isi paket

| Bagian | Bentuk | Lokasi |
|---|---|---|
| Kode sumber lengkap | Repositori Git (web, layanan AI, kontrak, infrastruktur, evaluasi, dokumen), lisensi MIT | Repositori SINORA. Bila Brida memakai server Git sendiri, repositori disalin bersama riwayatnya |
| Paket rilis web | Arsip `apps/web` beserta `vendor/` dan `public/build`, siap diunggah ke shared hosting | Dibangun dari commit rilis dengan langkah di [instalasi bagian 4](instalasi.md#4-membangun-paket-rilis-web) |
| Panduan pengguna | Per peran: notulis, pimpinan, administrator, bergambar | [`panduan-pengguna.md`](panduan-pengguna.md) |
| Panduan instalasi | Shared hosting dan mesin GPU, HTTPS, uji setelah instalasi | [`instalasi.md`](instalasi.md) |
| Cadangan dan pemulihan | Cadangan otomatis dan langkah pemulihan | [`pemulihan.md`](pemulihan.md) |
| Runbook layanan AI | Menyalakan, memantau, memperbarui, mengganti model | [`services/ai/README.md`](../../services/ai/README.md#runbook-operasional-pc-gpu-demo-dan-gladi) |
| Dokumentasi API | Halaman HTML, OpenAPI, dan koleksi Postman | [`docs/api/`](../api/). Di aplikasi: Administrasi, Token API, Dokumentasi API |
| Panduan integrasi SIGAP | Opsi integrasi dan contoh alur | [`integrasi-sigap.md`](../integrasi-sigap.md) |
| Kebutuhan dan rancangan | SRS v0.4, kebutuhan ringkas, ADR-001 sampai ADR-005, kontrak 2.0 | [`docs/srs/`](../srs/), [`docs/adr/`](../adr/), [`contracts/`](../../contracts/) |
| Hasil pengujian | Uji kinerja, UAT, uji kegunaan, uji mitra | [`eval/results/`](../../eval/results/), [`uat.md`](uat.md), [`uji-kegunaan.md`](uji-kegunaan.md), [`uji-mitra.md`](uji-mitra.md) |
| Video alur lengkap | MP4 sekitar 3 menit, memakai rekaman contoh | Diserahkan sebagai berkas, tidak disimpan di Git |

Yang **tidak** termasuk paket: model AI (diunduh saat instalasi dari sumber resminya), rekaman dan data rapat, serta rahasia produksi tim. Rahasia produksi dibuat baru oleh Brida (bagian 3).

## 2. Kebutuhan perangkat

| Bagian | Kebutuhan |
|---|---|
| Web | Shared hosting dengan PHP 8.3, MySQL 8, cron tiap menit, HTTPS. Tanpa Node, Redis, Chromium, atau ffmpeg |
| Layanan AI | Komputer Linux (atau Windows dengan WSL2) dengan GPU NVIDIA minimal 12 GB VRAM (acuan tim: RTX 3060 12 GB, RAM 19 GB), ruang disk untuk model dan rekaman, dan alamat HTTPS yang dapat dijangkau peramban pengguna |

Rincian versi ada di [instalasi bagian 2](instalasi.md#2-prasyarat). Acuan kinerja: rekaman 60 menit selesai sekitar 19 menit di RTX 3060 12 GB ([`eval/results/20261208_kinerja.md`](../../eval/results/20261208_kinerja.md)).

GPU layanan AI sebaiknya tidak dipakai aplikasi berat lain saat pemrosesan berjalan, misalnya gim atau perekam layar. Kalau GPU dipakai bersama, pembuatan teks oleh LLM bisa melambat ratusan kali dan pemrosesan tertahan di tahap Notula.

## 3. Kredensial awal

Tim tidak menyerahkan kata sandi atau rahasia produksi. Brida membuatnya sendiri saat instalasi:

1. **Rahasia bersama web dan AI** (`AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET`) dan `APP_KEY`: buat dengan `bash infra/scripts/gen-secrets.sh`. Cara mengisinya ke kedua sisi ada di [instalasi bagian 3](instalasi.md#3-menyiapkan-rahasia-bersama).
2. **Akun administrator pertama**: jalankan `php artisan sinora:buat-admin <email> --nama="<nama>"` di server web. Administrator lalu membuat akun notulis dan pimpinan dari menu **Pengguna**.
3. **Token API** untuk SIGAP atau sistem lain: dibuat administrator dari menu **Token API**. Token hanya tampil sekali.
4. **Token Hugging Face** (hanya saat mengunduh model diarisasi pertama kali): akun Hugging Face Brida yang sudah menyetujui syarat model pyannote. Setelah model tersimpan, layanan AI berjalan tanpa internet.

Akun contoh dari seeder (`*@sinora.test`, kata sandi `password`) hanya untuk pengembangan. **Jangan jalankan seeder di server produksi.**

Simpan semua rahasia di pengelola kata sandi instansi, bukan di dokumen, grup obrolan, atau repositori.

## 4. Model AI dan lisensi

Semua model berjalan lokal di mesin GPU. Pilihan model dan alasannya ada di [ADR-002](../adr/ADR-002-pemilihan-model.md).

| Fungsi | Model | Sumber |
|---|---|---|
| Deteksi suara | Silero VAD | Paket Python |
| Pengenalan pembicara | pyannote `speaker-diarization-community-1` | Hugging Face (perlu menyetujui syarat model) |
| Transkripsi | Whisper large-v3-turbo lewat faster-whisper | Hugging Face |
| Transkrip live (pratinjau) | Whisper small lewat faster-whisper | Hugging Face |
| Segmentasi topik | BAAI BGE-M3 | Hugging Face |
| Penyusun notula | Qwen3.5 9B (Q4) | Ollama |
| Pemeriksa konsistensi | Gemma 4 12B | Ollama |

Lisensi tiap model dan pustaka, beserta atribusi yang wajib dicantumkan, ada di [`THIRD_PARTY_NOTICES.md`](../../THIRD_PARTY_NOTICES.md). Kode SINORA sendiri berlisensi MIT ([`LICENSE`](../../LICENSE)), jadi Brida bebas memakai, mengubah, dan memasangnya. Periksa ulang lisensi model setiap kali mengganti atau memperbarui model, karena syaratnya dapat berubah. Model diganti lewat berkas konfigurasi tanpa mengubah kode ([runbook bagian 4](../../services/ai/README.md#4-mengganti-model-atau-konfigurasi-knf-27)).

## 5. Langkah pemasangan ringkas

1. Siapkan rahasia bersama (bagian 3).
2. Bangun paket rilis web dan unggah ke shared hosting; isi `.env`, jalankan migrasi, pasang cron ([instalasi bagian 4 dan 5](instalasi.md#4-membangun-paket-rilis-web)).
3. Pasang layanan AI di mesin GPU dan buka akses HTTPS ([instalasi bagian 6 dan 7](instalasi.md#6-memasang-layanan-ai-di-mesin-gpu)).
4. Buat administrator pertama, isi **Pengaturan Aplikasi** (nama instansi, kop, logo), dan **Glosarium** istilah Brida.
5. Jalankan uji setelah instalasi ([instalasi bagian 8](instalasi.md#8-uji-setelah-instalasi)): buat rapat, unggah rekaman pendek, proses, tanda tangani, dan periksa PDF di halaman verifikasi.

## 6. Perawatan

| Kegiatan | Cara | Kapan |
|---|---|---|
| Memperbarui layanan AI | `bash services/ai/deploy/update.sh` (tarik kode, sinkronkan, cek, restart, cek kesehatan) | Saat ada rilis baru |
| Memperbarui web | Bangun ulang paket rilis, unggah, jalankan `php artisan migrate --force` dan `php artisan optimize:clear` | Saat ada rilis baru |
| Cadangan | Otomatis sesuai [`pemulihan.md`](pemulihan.md); salin hasil cadangan ke penyimpanan terpisah | Harian (otomatis), uji pemulihan tiap semester |
| Masa simpan audio | **Pengaturan Aplikasi**, **Hapus audio setelah (hari)** | Sesuai kebijakan Brida |
| Token API | Cabut token yang tidak dipakai; buat token baru bila bocor | Bila ada perubahan sistem yang terhubung |
| Glosarium | Tambah nama orang, unit, dan istilah baru | Bila transkrip sering salah menulis istilah |

## 7. Batasan yang diketahui

- Transkrip live hanya pratinjau; transkrip resmi berasal dari pemrosesan seluruh rekaman.
- Mutu transkrip turun pada rekaman dengan derau tinggi, suara jauh dari mikrofon, atau banyak orang berbicara bersamaan. Satu mikrofon di tengah meja memberi hasil terbaik.
- Draf notula tetap harus ditinjau notulis. Bagian bertanda adalah bagian yang buktinya lemah, dan tidak boleh diajukan sebelum dikonfirmasi.
- Integrasi langsung dengan SIGAP belum dipasang. API sudah tersedia agar Brida dapat menghubungkannya sendiri ([`integrasi-sigap.md`](../integrasi-sigap.md)).
- Isu terbuka yang belum dijawab mitra memakai usulan tim sebagai asumsi ([`docs/mitra/pertanyaan-isu-terbuka.md`](../mitra/pertanyaan-isu-terbuka.md)).

## 8. Daftar cek serah terima

Diisi bersama oleh tim dan perwakilan Brida.

- [ ] Repositori diserahkan atau disalin ke server Git Brida, termasuk riwayat.
- [ ] Paket rilis web dibangun dari commit rilis bertag dan diserahkan.
- [ ] Panduan pengguna, panduan instalasi, dan dokumentasi API diserahkan (berkas atau cetak).
- [ ] Video alur lengkap diserahkan.
- [ ] Instalasi di perangkat Brida dilakukan bersama, atau langkahnya diperagakan.
- [ ] Administrator Brida membuat akun pertamanya sendiri dan mengganti rahasia bawaan.
- [ ] Uji setelah instalasi lulus di perangkat Brida.
- [ ] Data uji dan akun contoh dihapus dari server Brida.
- [ ] Rekaman uji milik Brida yang dipegang tim dihapus dari perangkat tim, dan penghapusannya dikonfirmasi.
- [ ] Berita acara serah terima ditandatangani.

| Pihak | Nama | Jabatan | Tanggal | Tanda tangan |
|---|---|---|---|---|
| Tim SINORA | | | | |
| Brida Kota Makassar | | | | |
