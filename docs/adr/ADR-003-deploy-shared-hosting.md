# ADR-003: Web di shared hosting, layanan AI di mesin GPU lewat HTTPS

- **Status:** Diusulkan (rapat mitra 2); disahkan di rapat mingguan
- **Tanggal:** 26 September 2026
- **Pengambil keputusan:** A, B, C
- **Kebutuhan terkait:** BT-01, KNF-01, KNF-04, KNF-07, KNF-26, KF-04, KF-06, KF-15; IS-09, IS-10
- **Mengganti sebagian:** ADR-001 (Redis di web, spatie/laravel-pdf + Browsershot, volume bersama `/data`, deploy satu Docker Compose)

## Konteks

Pada rapat mitra 2 (25 September 2026) mitra menyampaikan bahwa server pemerintah untuk aplikasi seperti SIGAP berupa **shared hosting**. Di sana tidak tersedia Node.js, Chromium, ffmpeg, Redis, Docker, atau GPU, dan infrastruktur tambahan tidak bisa dianggarkan. Mitra meminta web "full Laravel" agar mudah dipakai dan diintegrasikan sendiri ke SIGAP. Penilaian dilakukan dengan rekaman contoh dari mitra yang diuji langsung.

ADR-001 mengasumsikan satu mesin dengan Docker Compose, Redis bersama, PDF lewat Chromium, dan volume bersama `/data` antara web dan AI. Asumsi itu tidak bisa dipenuhi shared hosting.

## Pilihan yang dipertimbangkan

1. **Semua di satu server GPU** dengan Docker Compose (ADR-001). Tidak sesuai infrastruktur mitra.
2. **Web di shared hosting, AI di mesin GPU terpisah lewat HTTPS**, tanpa berbagi berkas.
3. **Web di shared hosting, AI lewat layanan cloud pihak ketiga.** Melanggar KNF-01 dan prinsip B1.

## Keputusan

Pilihan 2.

**Web (kompatibel shared hosting):**
- PHP 8.3+ dan MySQL saja. Versi PHP, ekstensi, batas unggah, dan cron shared hosting Brida dikonfirmasi di IS-09.
- PDF dengan `barryvdh/laravel-dompdf`: templat memakai tabel dan CSS sederhana (tanpa flex/grid), gambar sebagai data URI PNG, QR sebagai PNG.
- Antrean `QUEUE_CONNECTION=database`; cache dan sesi `database`. Cron shared hosting menjalankan `php artisan schedule:run` tiap menit, dan scheduler menjalankan `queue:work --stop-when-empty`.
- Aset Vite dibangun sebelum rilis (`npm run build` di CI atau mesin pengembang), lalu `public/build` ikut dikirim. Tidak ada Node di host web.
- Tidak ada ffmpeg di host web: audio tidak pernah melewati web. Browser mengunggah langsung ke layanan AI (kontrak 2.0, `/v1/uploads`), dan AI yang membuat MP3 pemutar.
- Tidak ada Redis di host web.

**Layanan AI:**
- Berjalan di mesin GPU dan diakses lewat HTTPS. CORS hanya `APP_URL`. Browser memakai JWT 15 menit dari web; web memakai `AI_SHARED_SECRET`. *(Diperbarui kontrak 2.1: rahasia dipisah menjadi `AI_API_KEY` untuk Bearer server, `AI_JWT_SECRET` untuk token browser, dan `AI_CALLBACK_SECRET` untuk HMAC callback.)*
- **Produksi:** server GPU milik mitra atau sewa dengan pusat data di Indonesia (IS-10).
- **Demo dan pengembangan:** PC RTX 3060 milik tim, diekspos lewat tunnel HTTPS.
- Audio, checkpoint, dan hasil antara hanya disimpan di sisi AI; retensi lewat `DELETE /v1/uploads/{id}` yang dipanggil web.

## Konsekuensi

**Positif**
- Web dapat dipasang di infrastruktur mitra tanpa anggaran tambahan, dan modulnya bisa dipindah ke SIGAP (Laravel).
- Beban berat (audio, GPU) terisolasi di layanan AI; web tetap ringan.
- Pengembangan web tidak butuh GPU (mode mock).

**Negatif dan risiko**
- Layanan AI harus dapat dijangkau browser pengguna lewat HTTPS; jaringan kantor Brida mungkin memblokir domain tunnel. Perlu diuji saat gladi.
- Audio rapat berada di mesin AI, bukan di server mitra. Pada tahap demo mesin itu milik tim, jadi perlu persetujuan mitra dan retensi yang jelas (KNF-07).
- Antrean berbasis database dan cron tiap menit menambah jeda sampai sekitar 1 menit untuk job web (callback, impor hasil). Masih dapat diterima.
- DomPDF membatasi CSS; templat harus dirancang untuk DomPDF sejak awal (C7).
- Callback AI ke web membutuhkan URL web yang dapat dijangkau dari mesin AI; jika tidak dapat, polling scheduler menjadi jalur utama.

**Dipantau**
- Waktu unggah rekaman 60 menit lewat jaringan kantor mitra.
- Stabilitas tunnel saat gladi uji mitra (M3).
- Lingkungan uji "mirip shared hosting" di compose (C5) harus lulus sebelum rilis.
