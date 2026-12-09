# Skenario UAT (uji penerimaan pengguna)

UAT dijalankan oleh mitra (notulis, pimpinan rapat, dan administrator Brida) pada versi rilis kandidat, setelah gladi uji mitra (`docs/manual/uji-mitra.md`). Setiap skenario terkait satu kebutuhan di `docs/srs/kebutuhan.md`. Kebutuhan berprioritas Wajib harus lulus semua agar rilis diterima; kegagalan pada Tinggi atau Sedang dicatat sebagai temuan dengan tenggat perbaikan.

Data uji memakai rapat simulasi atau rekaman contoh mitra (IS-12). Rekaman rapat Brida yang asli hanya diproses di perangkat tim.

## Prasyarat

- Akun: satu Administrator, satu Notulis, satu Pimpinan Rapat, dan satu Notulis kedua (untuk uji batas akses).
- Rekaman uji: satu berkas pendek (sekitar 5 menit) dan satu berkas 60 menit; format MP3, M4A, WAV, OGG, WEBM, atau MP4.
- Akses ke formulir notulensi rapat uji di SIGAP.

## Skenario

| ID | Kebutuhan (prioritas) | Peran | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|---|
| UAT-01 | KF-01 (Wajib) | Semua | Masuk dengan email dan kata sandi yang benar, lalu dengan kata sandi salah | Benar: masuk ke dasbor. Salah: pesan galat berbahasa Indonesia, tetap di halaman masuk | |
| UAT-02 | KF-02 (Wajib) | Notulis kedua | Buka alamat rapat milik notulis lain dan alamat halaman admin | Akses ditolak | |
| UAT-03 | KF-03 (Wajib) | Notulis | Buat rapat dengan semua isian wajib, lalu ubah tempatnya | Rapat tersimpan; perubahan tampil di halaman rapat | |
| UAT-04 | KF-04 (Tinggi) | Notulis | Rekam 5 menit dari peramban, matikan jaringan 1 menit di tengah, nyalakan lagi, hentikan | Rekaman lengkap tanpa bagian hilang; durasi sama dengan penghitung | |
| UAT-05 | KF-05 (Sedang) | Notulis | Perhatikan transkrip sementara saat merekam | Teks muncul selama perekaman (pratinjau, bukan transkrip resmi) | |
| UAT-06 | KF-06 (Wajib) | Notulis | Unggah berkas rekaman dari tiap format yang tersedia | Semua format diterima; berkas bukan audio ditolak dengan pesan jelas | |
| UAT-07 | KF-07, KF-08 (Wajib, Tinggi) | Notulis | Proses rekaman 5 menit, buka transkrip di editor | Segmen bercap waktu dengan label pembicara | |
| UAT-08 | KF-09 (Tinggi) | Notulis | Petakan setiap pembicara ke nama dan jabatan | Narasi dan Salin Teks memakai nama atau jabatan | |
| UAT-09 | KF-10, KF-11 (Wajib, Tinggi) | Notulis | Periksa draf jalannya rapat dan buka bukti tiap paragraf | Paragraf bernomor dan kronologis; tiap paragraf menunjuk segmen transkrip atau bertanda | |
| UAT-10 | KF-12 (Wajib) | Notulis | Sunting paragraf, simpan versi, bandingkan, pulihkan versi lama | Setiap simpan membuat versi baru; pemulihan berhasil | |
| UAT-11 | KF-13 (Sedang) | Administrator, Notulis | Tambah istilah di glosarium, proses rekaman yang menyebut istilah itu | Penulisan istilah di transkrip mengikuti glosarium | |
| UAT-12 | KF-14 (Wajib) | Notulis, Pimpinan | Tanda tangani notula dari kanvas | Tanda tangan tersimpan dengan nama, jabatan, dan waktu | |
| UAT-13 | KF-15 (Wajib) | Notulis | Unduh PDF setelah semua menandatangani | PDF sesuai templat yang disetujui mitra | |
| UAT-14 | KF-16 (Sedang) | Siapa pun | Pindai QR di PDF | Halaman verifikasi menyatakan dokumen asli dan menampilkan data rapat | |
| UAT-15 | KF-17 (Sedang) | Administrator | Buat token API, panggil `GET /api/v1/meetings/{id}/minutes` (lihat `docs/api/`) | Respons berisi metadata rapat dan jalannya rapat; tanpa token ditolak | |
| UAT-16 | KF-19 (Wajib) | Administrator | Tambah pengguna, ubah perannya, nonaktifkan | Pengguna nonaktif tidak bisa masuk | |
| UAT-17 | KF-20 (Sedang) | Administrator | Ubah nama instansi, kop, logo, dan penanda tangan bawaan | PDF berikutnya memakai pengaturan baru | |
| UAT-18 | KF-21 (Tinggi) | Notulis | Pada rapat yang pemrosesannya gagal, tekan **Lanjutkan pemrosesan** | Pemrosesan berlanjut dari tahap terakhir yang berhasil | |
| UAT-19 | KF-22 (Tinggi) | Notulis | Proses rapat tanpa agenda | Topik rapat tersusun otomatis | |
| UAT-20 | KF-23 (Tinggi) | Notulis | Kelola topik: ubah nama, gabungkan dua topik, pisahkan lagi | Perubahan tampil di editor | |
| UAT-21 | KF-24 (Wajib) | Notulis | **Salin Teks**, tempel ke kolom Catatan Notulensi / Jalannya Rapat di SIGAP | Teks bernomor utuh tanpa perlu dirapikan | |
| UAT-22 | KNF-13 | Notulis | Proses rekaman 60 menit | Selesai paling lama 20 menit | |
| UAT-23 | KNF-06 | Notulis | Coba ubah notula final, lalu **Buat Versi Revisi** | Notula final tidak bisa diubah; revisi membuat versi baru | |

| UAT-24 | KNF-25 | Notulis | Dari dasbor, setelah data rapat dibuat, mulai perekaman dan hitung langkahnya | Perekaman dimulai dalam paling banyak 3 langkah | |
| UAT-25 | KNF-05 | Notulis | Biarkan aplikasi tidak disentuh selama 30 menit, lalu klik menu apa pun | Sesi berakhir; diarahkan ke halaman masuk | |
| UAT-26 | KNF-10 | Notulis | Buka halaman rekam dan tekan mulai rekam | Pemberitahuan perekaman tampil sebelum perekaman dimulai | |
| UAT-27 | KNF-17 | Notulis | Sunting paragraf tanpa menekan simpan, tunggu 60 detik, muat ulang halaman | Perubahan tetap ada; penanda simpan otomatis tampil | |

Kolom Hasil diisi "Lulus", "Gagal", atau "Lulus dengan catatan", disertai nomor temuan bila ada.

## Berita acara

| | |
|---|---|
| Tanggal | |
| Versi rilis | |
| Skenario lulus | ..... dari 27 |
| Temuan terbuka | |
| Keputusan | Diterima / Diterima dengan catatan / Ditolak |
| Wakil mitra | |
| Wakil tim | |
