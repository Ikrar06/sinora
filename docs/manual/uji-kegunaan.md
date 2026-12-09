# Protokol uji kegunaan

Uji kegunaan mengukur apakah notulis Brida dapat menyelesaikan tugas inti SINORA tanpa bantuan, dan seberapa mudah aplikasinya dirasakan. Uji ini sekaligus membuktikan KNF-24: paling sedikit 80% peserta menyelesaikan satu notula hingga terbit tanpa pendampingan setelah membaca panduan singkat. Uji ini terpisah dari UAT (`docs/manual/uat.md`): UAT memeriksa apakah fitur benar, sedangkan uji kegunaan memeriksa apakah fitur mudah dipakai.

## Peserta dan perlengkapan

- 5 peserta: notulis atau staf Brida yang biasa mengisi SIGAP, belum pernah memakai SINORA. Lima peserta cukup untuk menemukan sebagian besar masalah kegunaan utama.
- Satu fasilitator (membacakan tugas, tidak membantu) dan satu pencatat.
- Laptop dengan SINORA dan satu rapat yang sudah diproses AI (rekaman simulasi, bukan rapat Brida asli), ditambah satu rapat kosong untuk tugas unggah.
- Panduan pengguna (`docs/manual/panduan-pengguna.md`), dicetak atau dibuka di layar terpisah.
- Lembar persetujuan peserta. Layar boleh direkam hanya dengan izin; suara dan wajah peserta tidak direkam.

## Jalannya sesi (sekitar 40 menit per peserta)

1. **Pembuka (3 menit).** Jelaskan bahwa yang diuji aplikasinya, bukan pesertanya. Minta peserta berpikir sambil bersuara (*think aloud*).
2. **Membaca panduan (10 menit).** Peserta membaca panduan pengguna sendiri. Selama tugas, panduan boleh dibuka lagi; fasilitator tetap tidak membantu.
3. **Tugas (20 menit).** Bacakan satu per satu. Fasilitator tidak memberi petunjuk; bila peserta buntu lebih dari 3 menit, tugas dicatat gagal lalu lanjut.
4. **Kuesioner SUS (3 menit).**
5. **Wawancara singkat (4 menit):** bagian yang paling membingungkan, bagian yang paling membantu, dan apakah mau memakainya untuk rapat berikutnya.

## Tugas

| No | Tugas yang dibacakan | Selesai bila |
|---|---|---|
| T1 | "Buat catatan rapat baru untuk rapat koordinasi hari ini di Ruang Rapat Brida." | Rapat tersimpan |
| T2 | "Unggah rekaman rapat ini dan mulai pemrosesannya." | Pemrosesan berjalan |
| T3 | "Buka rapat yang sudah selesai diproses. Ganti label pembicara dengan nama orangnya." | Semua pembicara terpetakan |
| T4 | "Cari paragraf yang perlu diperiksa, lihat bagian rekaman yang menjadi dasarnya, lalu konfirmasi." | Tidak ada paragraf bertanda |
| T5 | "Perbaiki satu kalimat yang menurut Anda keliru, lalu simpan." | Versi baru tersimpan |
| T6 | "Salin jalannya rapat untuk ditempel ke SIGAP." | Teks tersalin |
| T7 | "Tanda tangani notula ini." | Tanda tangan tersimpan |
| T8 | "Pastikan notula ini terbit dan unduh PDF-nya." Fasilitator menandatangani sebagai pimpinan rapat setelah peserta mengirimnya. | Notula berstatus terbit dan PDF terunduh |

## Yang dicatat per tugas

| Ukuran | Cara |
|---|---|
| Keberhasilan | Selesai tanpa bantuan / selesai dengan kesulitan / gagal |
| Waktu | Dari tugas dibacakan sampai selesai |
| Kesalahan | Klik ke tempat yang salah, kembali, atau salah paham |
| Kutipan | Ucapan peserta yang menunjukkan kebingungan atau kepuasan |

## Kuesioner SUS (System Usability Scale)

Skala 1 (sangat tidak setuju) sampai 5 (sangat setuju).

1. Saya rasa saya akan sering memakai aplikasi ini.
2. Aplikasi ini terlalu rumit.
3. Aplikasi ini mudah dipakai.
4. Saya butuh bantuan orang teknis untuk memakai aplikasi ini.
5. Fitur-fitur aplikasi ini terpadu dengan baik.
6. Banyak hal yang tidak konsisten dalam aplikasi ini.
7. Kebanyakan orang akan cepat belajar memakai aplikasi ini.
8. Aplikasi ini sangat merepotkan untuk dipakai.
9. Saya merasa percaya diri memakai aplikasi ini.
10. Saya harus belajar banyak hal sebelum bisa memakai aplikasi ini.

**Skor:** untuk butir ganjil, nilai dikurangi 1; untuk butir genap, 5 dikurangi nilai. Jumlahkan, lalu kalikan 2,5 (rentang 0 sampai 100). Skor 68 dianggap rata-rata; target SINORA paling sedikit 70.

## Kriteria dan laporan

- Target KNF-24: paling sedikit 4 dari 5 peserta (80%) menyelesaikan T1 sampai T8, yaitu satu notula hingga terbit, tanpa bantuan.
- Target tambahan: setiap tugas diselesaikan paling sedikit 4 dari 5 peserta tanpa bantuan, dan rata-rata SUS paling sedikit 70.
- Laporan berisi tabel keberhasilan dan waktu per tugas, skor SUS per peserta dan rata-rata, serta daftar masalah berurut menurut tingkat keparahan (menghambat, mengganggu, kosmetik).
- Masalah yang menghambat dibuat issue untuk peran terkait sebelum UAT. Data peserta ditulis anonim (P1 sampai P5).
