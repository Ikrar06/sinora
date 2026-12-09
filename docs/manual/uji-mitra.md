# Gladi dan uji mitra

Panduan untuk gladi uji mitra (C10) dan uji mitra dengan rekaman contoh. Tujuannya membuktikan alur lengkap pada kondisi setara kantor Brida: rekaman 60 menit selesai diproses paling lama 20 menit (KNF-13), notulis menyunting dan menyalin teks ke SIGAP, lalu PDF terbit dengan tanda tangan dan QR yang dapat diverifikasi.

Rujukan: `docs/integrasi-sigap.md`, `docs/mitra/pertanyaan-isu-terbuka.md` (IS-12, IS-14), `docs/mitra/contoh-uji-tempel-is14.md`, `services/ai/docs/demo.md`, `docs/manual/uji-shared-hosting.md`.

## Peran saat gladi

| Peran | Tugas |
|---|---|
| Pemandu (C) | Membacakan skenario, mencatat waktu dan temuan di lembar hasil |
| Operator AI (B) | Menjaga PC GPU, tunnel, dan log worker; tidak ikut mengoperasikan web |
| Operator web (A) | Siaga bila ada galat web; tidak mengambil alih perangkat mitra |
| Notulis mitra | Mengoperasikan SINORA sendiri dari perangkatnya |
| Pimpinan rapat mitra | Menandatangani notula |

## Persiapan (H-3 sampai H-1)

- [ ] Rekaman contoh dari mitra sudah diterima dan formatnya dicatat (IS-12). Bila mitra tidak punya, pakai rekaman simulasi tim; rekaman rapat Brida hanya diproses di PC tim.
- [ ] Persetujuan perekaman (`eval/consent/`) ditandatangani bila gladi merekam peserta.
- [ ] Web terpasang di lingkungan setara shared hosting dan lolos `docs/manual/uji-shared-hosting.md`.
- [ ] Layanan AI di PC GPU: `sinora-ai doctor` menjawab "Siap.", tunnel HTTPS menyala, `/v1/health` dapat dibuka dari jaringan kantor mitra.
- [ ] `APP_URL` sama persis dengan alamat yang dibuka peramban mitra; `AI_PUBLIC_URL` dapat dijangkau dari peramban yang sama.
- [ ] Akun dibuat lewat halaman admin: satu notulis dan satu pimpinan rapat dari mitra (tautan aktivasi terkirim), satu admin tim.
- [ ] Pengaturan instansi, kop, dan logo terisi; penanda tangan bawaan benar.
- [ ] Glosarium berisi istilah Brida yang terbaru.
- [ ] Rapat uji di SIGAP disiapkan mitra untuk uji tempel (bukan rapat sebenarnya).
- [ ] Hasil cadangan rapat 60 menit sudah diproses sebelumnya, untuk berjaga bila pemrosesan langsung terlambat.

## Skenario

Catat waktu mulai dan selesai setiap langkah di lembar hasil.

| No | Langkah | Hasil yang diharapkan | Kebutuhan |
|---|---|---|---|
| 1 | Notulis masuk dengan akunnya | Dasbor tampil; menu sesuai peran | KF-01, KF-02 |
| 2 | **Buat Notula Baru**: isi acara, tanggal, waktu, tempat, pimpinan, peserta; agenda dibiarkan kosong | Rapat tersimpan dan muncul di dasbor | KF-03 |
| 3 | **Unggah rekaman** 60 menit lewat jaringan kantor | Unggahan berjalan bertahap dan selesai tanpa galat | KF-06 |
| 4 | **Proses menjadi draf notula** dan tunggu | Tahap tampil berurutan; selesai paling lama 20 menit sejak unggahan selesai | KF-07, KF-08, KF-22, KNF-13 |
| 5 | Petakan pembicara ke nama dan jabatan | Narasi memakai nama atau jabatan, tidak ada label SPK | KF-09 |
| 6 | Buka editor: periksa paragraf, buka bukti transkrip, konfirmasi paragraf bertanda | Setiap paragraf punya bukti atau bertanda; Salin Teks terkunci sampai semua bertanda dikonfirmasi | KF-10, KF-11 |
| 7 | Sunting satu paragraf, **Simpan versi**, lalu bandingkan versi | Versi baru tercatat; perbedaan tampil | KF-12 |
| 8 | Kelola topik: ubah nama satu topik | Nama topik berubah | KF-23 |
| 9 | **Salin Teks**, tempel ke kolom Catatan Notulensi / Jalannya Rapat di SIGAP | Nomor dan baris baru utuh di SIGAP dan di PDF ekspor SIGAP | KF-24, IS-14 |
| 10 | Ajukan tanda tangan; notulis dan pimpinan menandatangani | Tanda tangan tersimpan dengan nama dan waktu | KF-14 |
| 11 | Tunggu PDF terbit, lalu **Unduh PDF** | PDF sesuai templat, terbit biasanya kurang dari 1 menit, halaman diperbarui sendiri | KF-15 |
| 12 | Pindai QR di PDF dengan ponsel | Halaman verifikasi menyatakan dokumen asli | KF-16 |
| 13 | **Buat Versi Revisi**, ubah satu paragraf, tandatangani ulang | Versi final lama tetap; PDF baru terbit dengan nomor versi baru | KF-12 |
| 14 | Mitra menempelkan contoh teks IS-14 (Format A dan B) | Dua PDF ekspor SIGAP dikirim balik ke tim | IS-14 |

## Kriteria lulus

- Langkah 1 sampai 13 berhasil tanpa campur tangan tim di perangkat mitra.
- Langkah 4 selesai paling lama 20 menit untuk rekaman 60 menit (KNF-13).
- Tidak ada paragraf yang tampil di Salin Teks atau PDF tanpa dikonfirmasi bila bertanda.
- Teks yang ditempel ke SIGAP tidak perlu dirapikan ulang secara manual.

## Lembar hasil

| No | Mulai | Selesai | Lulus/Gagal | Catatan |
|---|---|---|---|---|
| 1 | | | | |
| 2 | | | | |
| 3 | | | | |
| 4 | | | | |
| 5 | | | | |
| 6 | | | | |
| 7 | | | | |
| 8 | | | | |
| 9 | | | | |
| 10 | | | | |
| 11 | | | | |
| 12 | | | | |
| 13 | | | | |
| 14 | | | | |

Tanggal: ........ Lokasi dan jaringan: ........ Versi (`git rev-parse --short HEAD`): ........ Pemandu: ........

## Setelah gladi

- Temuan dibuat issue dengan label peran (A, B, atau C) dan ID kebutuhan.
- Jawaban IS-12 dan IS-14 dicatat di `docs/mitra/pertanyaan-isu-terbuka.md`.
- Rekaman mitra dihapus dari PC tim setelah pengujian, sesuai janji di daftar pertanyaan.
