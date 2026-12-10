# Daftar Pertanyaan untuk Brida Kota Makassar

**Proyek:** SINORA (Sistem Notulensi Rapat Otomatis)
**Dari:** Tim SINORA, Project 2 Rekayasa Perangkat Lunak, Universitas Hasanuddin
**Untuk:** Badan Riset dan Inovasi Daerah (Brida) Kota Makassar
**Tanggal kirim:** ____ · **Mohon jawaban paling lambat:** ____
**Rujukan:** rapat mitra 2 (25 September 2026), SRS revisi 0.4 (isu terbuka IS-01 s.d. IS-14)

Terima kasih atas demonstrasi SIGAP Notulensi pada 25 September 2026. Berdasarkan pertemuan itu, SINORA akan menyusun teks **Jalannya Rapat** yang dapat disalin ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP, serta PDF notula mandiri yang meniru halaman notula SIGAP. Untuk melengkapi rancangan, kami mohon jawaban atas pertanyaan berikut.

Setiap pertanyaan disertai **usulan tim** yang akan kami pakai bila belum ada jawaban hingga batas waktu. Bapak/Ibu cukup menjawab "setuju dengan usulan" bila usulan tersebut sudah sesuai. Tiga kelompok pertama paling mendesak.

---

## 1. Server hosting untuk aplikasi web (IS-09) · mendesak

Aplikasi web SINORA akan dibuat "full Laravel" agar bisa dipasang di shared hosting seperti SIGAP.

1. Versi **PHP** dan daftar **ekstensi PHP** yang tersedia di hosting tersebut.
2. **Batas unggah berkas** (upload_max_filesize) dan batas memori PHP.
3. Apakah tersedia **cron job** yang dapat menjalankan perintah setiap menit?
4. Apakah tersedia akses SSH atau hanya panel (cPanel atau sejenisnya)?

> **Usulan tim:** kami menguji dengan asumsi PHP 8.3, MySQL 8, cron tiap menit, dan batas unggah 8 MB. Rekaman audio tidak melewati hosting web, sehingga batas unggah yang kecil tidak menjadi masalah.

## 2. Rekaman contoh untuk pengujian (IS-12) · mendesak

5. Rekaman contoh yang akan dipakai untuk menguji SINORA: berapa **durasinya**, dalam **format** apa (MP3, M4A, WAV, dan lain-lain), dan direkam dengan perangkat apa?
6. Kapan rekaman tersebut dapat kami terima untuk uji mitra (target Pekan 13, 11 sampai 17 Desember 2026)?

> **Usulan tim:** SINORA menerima MP3, M4A, WAV, OGG, WEBM, dan MP4 hingga 4 jam. Rekaman hanya diproses di perangkat tim, tidak diunggah ke layanan cloud, dan dihapus setelah pengujian.

## 3. Uji tempel ke SIGAP (IS-14) · mendesak

7. Saat uji mitra (Pekan 13), bersediakah Bapak/Ibu menempelkan contoh teks hasil **Salin Teks** SINORA ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP, lalu mengirimkan kembali PDF ekspornya kepada kami?
8. Format mana yang paling pas untuk kolom tersebut: **bernomor** ("1.", "2.", ... dengan baris baru) atau **paragraf tanpa nomor**?

> **Usulan tim:** teks bernomor "1.", "2.", ... dengan satu baris baru antarbutir, sesuai contoh isian pada kolom SIGAP.

Contoh teks kedua format dan lembar hasil uji tempel: `docs/mitra/contoh-uji-tempel-is14.md`.

## 4. Judul bagian dan kop PDF (IS-11, IS-02)

9. Judul bagian kedua di PDF mandiri: **"B. PELAKSANA KEGIATAN"** (seperti PDF SIGAP) atau **"B. PELAKSANAAN KEGIATAN"**?
10. Mohon kiriman **berkas logo** Pemerintah Kota Makassar dan logo BRIDA (PNG, latar transparan bila ada), serta **alamat, surel, dan situs** untuk baris kop.

> **Usulan tim:** "B. PELAKSANAAN KEGIATAN"; kop berisi logo Pemkot di kiri, "PEMERINTAH KOTA MAKASSAR / BADAN RISET DAN INOVASI DAERAH" beserta alamat, dan logo BRIDA di kanan. Mockup akan kami kirim untuk divalidasi.

## 5. Layanan AI di produksi (IS-10, IS-01)

Layanan AI SINORA membutuhkan komputer dengan kartu grafis NVIDIA (minimal 12 GB) dan berjalan terpisah dari hosting web.

11. Setelah proyek selesai, di mana layanan AI sebaiknya berjalan: server GPU milik Brida, server sewaan dengan pusat data di Indonesia, atau belum ditentukan?

> **Usulan tim:** selama pengembangan, uji mitra, dan Expo, layanan AI berjalan di PC tim (RTX 3060 12 GB) yang dapat diakses lewat HTTPS. Panduan pemasangan di server lain kami sertakan dalam paket serah terima.

## 6. Teknologi SIGAP (IS-13, IS-03)

12. Versi **Laravel** dan **PHP** SIGAP, stack antarmukanya (Blade, Livewire, Vue, atau lainnya), dan jenis basis datanya (MySQL, MariaDB, atau PostgreSQL).

> **Usulan tim:** Laravel versi stabil terbaru, Livewire, dan MySQL 8, agar mudah diintegrasikan sendiri oleh tim Brida kemudian.

## 7. Masa simpan rekaman dan rapat rahasia (IS-05, IS-08)

13. Berapa lama rekaman audio perlu disimpan setelah notula final?
14. Apakah ada rapat tertutup atau rahasia yang akan dicatat dengan SINORA, dan perlakuan apa yang diharapkan?

> **Usulan tim:** masa simpan diatur Administrator, dengan nilai awal tidak dihapus otomatis sampai Brida menetapkan kebijakan. Akses setiap rapat dibatasi pada notulis, pimpinan rapat, dan Administrator.

## 8. Izin perekaman rapat Brida (IS-06)

15. Selain rekaman contoh, apakah tim diizinkan merekam 2 sampai 3 rapat terbuka Brida (Pekan 13, sebelum 17 Desember 2026) untuk mengukur ketepatan sistem? Bila ya, siapa yang perlu dimintai persetujuan?

> **Komitmen tim:** rekaman hanya diproses di komputer lokal tim, tidak diunggah ke cloud atau repositori, peserta diberi tahu sebelum perekaman, dan rekaman dihapus setelah evaluasi. Bila izin tidak dapat diberikan, kami memakai rekaman simulasi dan rapat terbuka DPR RI.

---

## Sudah terjawab pada rapat mitra 2

| Isu | Jawaban | Rujukan |
|---|---|---|
| IS-04 Penanda tangan | Default notulis; pimpinan opsional | Keputusan f |
| IS-07 Integrasi SIGAP | Tidak ada integrasi langsung sekarang; keluaran berupa Salin Teks dan PDF. Mitra akan mengintegrasikan sendiri kemudian. Untuk itu SINORA sudah menyediakan API bertoken (buat, ubah, hapus rapat terjadwal; baca narasi dan PDF), lihat `docs/integrasi-sigap.md` | Keputusan c, g; KF-17, ADR-005 |
| IS-02 (sebagian) | Tata letak mengikuti halaman notula SIGAP | Bagian 5 catatan rapat |

## Catatan jawaban (diisi tim)

| Isu | Dijawab oleh | Tanggal | Ringkasan jawaban | Tindak lanjut |
|---|---|---|---|---|
| IS-09 | | | | |
| IS-12 | | | | |
| IS-14 | | | | |
| IS-11, IS-02 | | | | |
| IS-10, IS-01 | | | | |
| IS-13, IS-03 | | | | |
| IS-05, IS-08 | | | | |
| IS-06 | | | | |

Keputusan yang mengubah kebutuhan dicatat di SRS dan, bila menyangkut arsitektur, di `docs/adr/`. Usulan yang dipakai karena belum ada jawaban ditandai "asumsi" dan dikonfirmasi ulang saat uji mitra (Pekan 13).
