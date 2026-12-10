# Panduan pengguna SINORA

SINORA (Sistem Notulensi Rapat Otomatis) mengubah rekaman rapat luring menjadi notula dinas. Hasilnya dua: teks **Jalannya Rapat** bernomor yang disalin ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP, dan **PDF notula** bertanda tangan dengan kode QR verifikasi. Undangan, daftar hadir, dan dokumentasi foto tetap diisi di SIGAP.

Panduan ini disusun per peran. Nama tombol dan menu ditulis persis seperti di layar, dengan huruf tebal.

## Daftar isi

1. [Peran dan hak akses](#1-peran-dan-hak-akses)
2. [Masuk, keluar, dan pengaturan akun](#2-masuk-keluar-dan-pengaturan-akun)
3. [Dasbor dan pemberitahuan](#3-dasbor-dan-pemberitahuan)
4. [Notulis: membuat rapat](#4-notulis-membuat-rapat)
5. [Notulis: merekam atau mengunggah rekaman](#5-notulis-merekam-atau-mengunggah-rekaman)
6. [Notulis: meninjau draf di editor](#6-notulis-meninjau-draf-di-editor)
7. [Tanda tangan, PDF, dan verifikasi](#7-tanda-tangan-pdf-dan-verifikasi)
8. [Pimpinan rapat](#8-pimpinan-rapat)
9. [Administrator](#9-administrator)
10. [Pertanyaan umum](#10-pertanyaan-umum)

## 1. Peran dan hak akses

| Peran | Yang dapat dilakukan |
|---|---|
| **Notulis** | Membuat rapat, merekam atau mengunggah rekaman, menyunting draf, dan menandatangani sebagai notulis. Hanya melihat rapat yang ia catat atau buat |
| **Pimpinan Rapat** | Melihat rapat yang dipimpinnya (bila akunnya dipilih sebagai pimpinan rapat) dan menandatangani notula bila diminta. Tidak dapat menyunting |
| **Administrator** | Mengelola pengguna, pengaturan instansi, glosarium, dan token API, serta melihat semua rapat. Administrator juga dapat membuat dan mengelola rapat seperti notulis |

Akun dibuat oleh administrator; tidak ada pendaftaran mandiri.

## 2. Masuk, keluar, dan pengaturan akun

### Aktivasi akun baru

Setelah administrator menambahkan akun Anda, Anda menerima email berisi **tautan aktivasi**. Buka tautan itu untuk mengatur kata sandi sendiri. Bila tautan kedaluwarsa, minta administrator menekan **Kirim ulang tautan aktivasi**.

### Masuk

1. Buka alamat SINORA. Halaman **Masuk** tampil.
2. Isi **Alamat email** dan **Kata sandi**, centang **Ingat saya** bila perangkat milik pribadi, lalu klik **Masuk**.
3. Bila autentikasi dua faktor aktif, isi **Kode autentikasi** dari aplikasi autentikator, lalu **Lanjutkan**. Bila ponsel tidak tersedia, pilih **masuk memakai kode pemulihan**.

Lupa kata sandi? Klik **Lupa kata sandi?** di halaman Masuk dan ikuti tautan di email.

Sesi berakhir otomatis setelah **30 menit** tanpa aktivitas. Akun yang dinonaktifkan administrator tidak dapat masuk.

![Halaman Masuk](gambar/masuk.webp)

### Pengaturan akun

Buka menu nama Anda di bagian bawah menu samping, lalu **Pengaturan**:

- **Profil**: ubah **Nama** dan **Email**.
- **Keamanan**: ubah kata sandi (**Kata sandi saat ini**, **Kata sandi baru**, **Konfirmasi kata sandi**) dan atur **Autentikasi dua faktor**. Klik **Aktifkan 2FA**, pindai kode QR dengan aplikasi autentikator (TOTP), lalu konfirmasi dengan kode dari aplikasi. Simpan kode pemulihan di tempat aman. Halaman ini meminta kata sandi lagi sebelum terbuka.
- **Tampilan**: **Terang**, **Gelap**, atau **Sistem**.

Keluar lewat menu nama Anda, **Keluar**.

## 3. Dasbor dan pemberitahuan

### Dasbor

**Dasbor** menampilkan **Daftar Rapat** yang dapat Anda lihat sesuai peran.

- Tab di atas tabel menyaring menurut status. **Semua** menampilkan seluruh rapat, dan setiap tab memuat jumlahnya.
- Kotak **Cari rapat** mencari nama acara, tempat, atau pimpinan.
- Kolom tabel: **Nama Acara**, **Waktu & Tempat**, **Pimpinan & Notulis**, **Status**, dan **Aksi** (**Lihat**, **Ubah**).
- Notulis dan administrator juga melihat tombol **Rekam Sekarang** dan **Buat Notula Baru** (di layar lebar keduanya ada di menu samping).

Status rapat:

| Status | Arti |
|---|---|
| **Dijadwalkan** | Rapat sudah dibuat, belum ada rekaman yang diproses |
| **Merekam** | Perekaman sedang berlangsung |
| **Diproses** | Rekaman sedang diproses layanan AI |
| **Gagal** | Pemrosesan AI gagal; lihat keterangan di halaman rapat |
| **Draf siap** | Draf notula siap ditinjau di editor |
| **Menunggu tanda tangan** | Notula sudah diajukan untuk ditandatangani |
| **Final** | Semua penanda tangan selesai dan PDF sudah terbit |

Lencana **Revisi** di samping status berarti rapat itu sedang dibuat versi revisinya dari notula yang sudah terbit.

![Dasbor notulis dengan kartu ringkasan dan daftar rapat](gambar/dasbor.webp)

### Pemberitahuan

Menu **Pemberitahuan** berisi hasil pemrosesan AI (berhasil atau gagal) untuk rapat yang Anda catat atau buat. Angka di menu menunjukkan pemberitahuan yang belum dibaca. Klik satu pemberitahuan untuk membuka rapatnya, atau **Tandai semua dibaca**.

## 4. Notulis: membuat rapat

Ada dua cara.

### Buat Notula Baru (rapat terjadwal)

Klik **Buat Notula Baru**, lalu isi formulir. Isian bertanda **Wajib** mengikuti formulir SIGAP Notulensi.

| Isian | Keterangan |
|---|---|
| **Nama Acara / Pembahasan Rapat** | Wajib |
| **Hari & Tanggal**, **Waktu mulai** | Wajib |
| **Tempat / Ruangan** | Wajib |
| **Keterangan waktu** | Opsional; bila kosong memakai teks bawaan yang tampil di isian |
| **Akun pimpinan di SINORA** | Pilih akun pimpinan agar ia dapat melihat rapat dan menandatangani. Pilih **Tanpa akun SINORA** bila pimpinan tidak memakai SINORA |
| **Pimpinan Rapat** | Wajib. Nama yang tertulis di notula; terisi otomatis dari akun yang dipilih dan dapat diubah |
| **Pimpinan ikut menandatangani notula** | Centang bila pimpinan ikut menandatangani. Notulis selalu menandatangani |
| **Nama Notulis** | Dipilih oleh administrator; untuk notulis terisi dari akunnya sendiri |
| **Keterangan Ringkas Peserta** | Opsional, misalnya "Seluruh Pejabat Struktural dan Tim Fungsional" |
| **Daftar peserta** | Opsional, satu nama per baris. Membantu AI menyarankan nama pembicara |
| **Agenda** | Opsional, satu butir per baris. Bila diisi, AI memakainya sebagai acuan pembagian topik |

Klik **Simpan**. Data rapat dapat diubah lewat **Ubah Data Rapat** selama notula belum final.

![Formulir Buat Notula Baru](gambar/buat-rapat.webp)

### Rekam Sekarang (rapat mendadak)

Klik **Rekam Sekarang** di menu samping atau dasbor. SINORA langsung membuat rapat berjudul sementara sesuai waktu mulai (misalnya "Rapat Senin, 21 September 2026, 09.00 WITA") dan membuka halaman rapat, jadi Anda bisa segera merekam.

Halaman rapat lalu menampilkan **Data rapat belum lengkap**. Klik **Lengkapi data rapat** untuk mengisi **Tempat / Ruangan**, **Akun pimpinan di SINORA**, dan **Pimpinan Rapat**. Perekaman tetap berjalan selama formulir ini diisi. Notula tidak dapat diajukan untuk tanda tangan sebelum tempat dan pimpinan rapat terisi.

## 5. Notulis: merekam atau mengunggah rekaman

Bagian **Rekaman** di halaman rapat menyediakan dua cara. Rekaman dikirim langsung ke layanan AI milik instansi, tidak melewati server web dan tidak ke layanan pihak ketiga.

### Rekam langsung dari peramban

1. Klik **Mulai merekam**.
2. Muncul **Pemberitahuan perekaman**. Beri tahu seluruh peserta bahwa rapat direkam, lalu klik **Peserta sudah diberi tahu, mulai merekam**. Izinkan akses mikrofon bila peramban memintanya.
3. Selama merekam tampil durasi, level suara, dan jumlah potongan yang terkirim. Gunakan **Jeda**, **Lanjutkan**, dan **Hentikan**.
4. Setelah **Hentikan**, tunggu pesan "Rekaman tersimpan dan siap diproses."

Hal yang perlu diketahui:

- Audio disimpan di perangkat lebih dulu lalu dikirim per potongan, jadi tidak hilang bila koneksi terputus. Lencana **Offline** tampil saat koneksi putus. Bila rekaman belum selesai terkirim, halaman rapat menampilkan tombol **Kirim dan selesaikan** saat dibuka lagi di peramban yang sama.
- **Transkrip live** di bawah tombol rekam hanya **pratinjau dan tidak disimpan**. Transkrip resmi dibuat ulang dari seluruh rekaman saat diproses. Bila transkrip live tidak tersedia, perekaman tetap berjalan.
- Jangan pindah halaman selama merekam. SINORA meminta konfirmasi bila Anda mencoba keluar dari halaman.
- Rekam langsung hanya berjalan bila SINORA dibuka lewat HTTPS.

### Unggah berkas rekaman

1. Klik **Pilih berkas**, pilih berkas audio. Format MP3, M4A, WAV, OGG, WEBM, atau MP4, paling lama 4 jam.
2. Klik **Unggah rekaman** dan tunggu bilah kemajuan sampai "Rekaman siap diproses."

### Memproses menjadi draf

Klik **Proses menjadi draf notula**. Kotak status menampilkan langkah pemrosesan:

| Langkah | Tahap di layar |
|---|---|
| **Audio** | Menormalkan audio |
| **Pembicara** | Mengenali pembicara |
| **Transkripsi** | Mentranskripsi, Membersihkan transkrip |
| **Topik** | Membagi topik |
| **Notula** | Mengekstrak pokok bahasan, Menyusun jalannya rapat |
| **Validasi** | Memvalidasi sumber |

Kotak status juga menampilkan persentase dan perkiraan sisa waktu. Rapat 60 menit biasanya selesai sekitar 20 menit. Halaman diperbarui sendiri, jadi Anda boleh meninggalkannya; hasilnya juga dikirim ke **Pemberitahuan**. Setelah selesai tampil "Draf notula siap." dengan tombol **Buka Editor Notula**.

Bila pemrosesan gagal, kotak status menyebut tahap dan kode galat. Pilih **Lanjutkan pemrosesan** untuk mengulang mulai dari tahap yang gagal, atau **Proses dari awal** untuk mengulang semua tahap. Bila galat berasal dari berkas audio, unggah rekaman lain lalu proses dari awal.

![Kotak status pemrosesan AI dengan tahap, progres, dan perkiraan sisa waktu](gambar/status-proses.webp)

### Menghapus rekaman

Tombol **Hapus** di samping rekaman menghapus audionya dari layanan AI. Transkrip dan notula tetap tersimpan, tetapi audio tidak dapat diputar lagi untuk memeriksa transkrip. Tindakan ini tidak dapat dibatalkan. Rekaman tidak dapat dihapus selama pemrosesan AI berjalan, dan setelah notula final hanya administrator yang dapat menghapusnya. Audio juga dihapus otomatis setelah masa simpan yang diatur administrator.

## 6. Notulis: meninjau draf di editor

Buka **Buka Editor Notula** dari halaman rapat.

![Editor notula: paragraf bernomor di kiri, pemutar audio dan transkrip di kanan](gambar/editor.webp)

### Tata letak

- **Kolom kiri**, dua tab:
  - **Jalannya Rapat**: paragraf bernomor yang nantinya disalin ke SIGAP.
  - **Rincian**: butir **Pembukaan**, **Pokok Pembahasan**, **Keputusan**, **Tindak Lanjut**, **Usulan**, dan **Penutup**. Butir Tindak Lanjut menampilkan **Penanggung jawab** dan **Tenggat**; keduanya hanya terisi bila diucapkan di rapat.
- **Kolom kanan**: **Rekaman Audio Rapat** (dengan pilihan kecepatan 1×, 1,25×, 1,5×) dan **Transkrip** lengkap per segmen.

### Bukti setiap paragraf

Setiap paragraf dan butir menunjuk bagian transkrip yang menjadi sumbernya. Klik sebuah paragraf untuk menyorot segmen sumbernya di transkrip dan memutar audio dari detik itu. Klik segmen transkrip untuk memutar audio dari segmen tersebut. Tekan Esc untuk melepas sorotan. Paragraf yang Anda tulis sendiri ditandai "Ditulis notulis, tanpa sumber transkrip".

### Bagian bertanda wajib dikonfirmasi

Paragraf atau butir yang sumbernya tidak dapat dipastikan AI diberi tanda **Perlu ditinjau** beserta alasannya:

- Kutipan sumber tidak ditemukan di transkrip
- Tidak ada rujukan sumber
- Isi tidak didukung transkrip

Periksa isinya terhadap rekaman, perbaiki bila perlu, lalu klik **Konfirmasi**, atau hapus bagian itu. Selama masih ada bagian bertanda, **Salin Teks**, **Ajukan Tanda Tangan**, dan ekspor PDF dikunci; editor menampilkan jumlah bagian yang belum dikonfirmasi. **Konfirmasi Semua** mengonfirmasi semuanya sekaligus, jadi pakai hanya setelah semua bagian benar-benar diperiksa. Konfirmasi dapat dibatalkan dengan **Batalkan konfirmasi**.

### Menyunting

Arahkan ke paragraf atau butir untuk menampilkan aksinya: **Sunting**, **Tambah paragraf di bawah** (atau **Tambah di bawah**), **Naik**, **Turun**, **Hapus**, dan pegangan seret untuk mengubah urutan. **Tambah paragraf** dan **Tambah butir ...** ada di akhir setiap daftar. Perubahan tersimpan otomatis; keterangan "Tersimpan otomatis" beserta jamnya tampil di bawah judul. Bagian yang dihapus tetap ada di riwayat versi.

### Pembicara

Tombol **Pembicara** membuka **Pemetaan Pembicara**. Dengarkan cuplikan setiap label pembicara, lalu klik **Petakan** untuk mengisi **Nama** dan **Jabatan**, atau pilih **Pengguna terdaftar**. Bila AI menyarankan nama, klik **Pakai saran**. Label yang sebenarnya orang yang sama dapat digabung (**Gabungkan ke…**), dan segmen yang salah label dapat dipindah (**Pindahkan ke…**). Nama yang dipetakan menggantikan label di transkrip, narasi, dan teks salinan.

### Topik

Di tab **Rincian**, klik **Kelola topik** untuk **Ubah nama**, **Gabungkan**, atau **Pisahkan** topik hasil deteksi AI. Perubahan berlaku di versi kerja; versi yang sudah disimpan tidak berubah.

![Tab Rincian: topik, pokok pembahasan, keputusan, dan tindak lanjut](gambar/editor-rincian.webp)

### Versi, bandingkan, dan pulihkan

- **Simpan versi** membekukan versi kerja saat ini, dengan **Catatan versi** opsional. Versi 1 adalah draf asli dari AI.
- **Riwayat versi** mendaftar semua versi tersimpan. Klik **Bandingkan atau pulihkan** pada salah satu versi.
- Di halaman **Bandingkan versi notula**, pilih **Versi lama** dan **Versi baru**. Perbedaan ditandai **Diubah**, **Ditambah**, dan **Dihapus**, dengan teks yang dihapus dicoret dan teks yang ditambah disorot. Aktifkan **Tampilkan yang tidak berubah** untuk melihat seluruh isi.
- **Pulihkan versi N** menyalin isi versi itu ke versi kerja. Bila versi kerja sudah disunting, suntingannya disimpan dulu sebagai versi tersendiri sehingga tidak hilang.

### Salin Teks ke SIGAP

Setelah semua bagian bertanda dikonfirmasi, tombol **Salin Teks** tersedia.

1. Klik **Salin Teks**. Muncul "Teks disalin".
2. Buka formulir notulensi di SIGAP dan tempel ke kolom **Catatan Notulensi / Jalannya Rapat**.

Teks yang disalin adalah teks polos tanpa format: satu paragraf per baris dengan nomor "1. ", "2. ", dan seterusnya, label pembicara sudah diganti nama, dan spasi dirapikan. Bila penyalinan otomatis gagal (misalnya peramban tidak mengizinkan), buka **Pratinjau teks** lalu salin manual.

Editor hanya menyediakan bentuk bernomor. Sistem lain yang mengambil notula lewat API (lihat [Token API](#token-api)) menerima bentuk bernomor yang sama di `jalannya_rapat.teks` dan daftar paragraf tanpa nomor di `jalannya_rapat.paragraf`.

## 7. Tanda tangan, PDF, dan verifikasi

### Mengajukan tanda tangan

Di editor, klik **Ajukan Tanda Tangan**. Penanda tangan tertulis di bawah tombol (notulis, dan pimpinan rapat bila diwajibkan). Setelah diajukan, notula tidak dapat disunting kecuali pengajuan ditarik atau revisi diminta.

### Menandatangani

Buka **Tanda Tangan** dari halaman rapat. Halaman **Tanda Tangan Notula** menampilkan kotak setiap penanda tangan dan pratinjau isi notula yang diajukan.

1. Klik **Tanda tangani** pada kotak Anda.
2. Bubuhkan tanda tangan di kanvas, lalu **Simpan tanda tangan**. **Hapus coretan** mengulang dari kanvas kosong.
3. Centang **Simpan juga sebagai tanda tangan tersimpan di profil ...** agar lain kali cukup klik **Pakai tanda tangan tersimpan**.

**Pimpinan menandatangani di perangkat notulis.** Bila pimpinan tidak membuka SINORA sendiri, notulis klik **Pimpinan menandatangani di perangkat ini**, lalu serahkan perangkat kepada pimpinan untuk mengisi **Kata sandi pimpinan** sebelum kanvas aktif.

**Tarik pengajuan** (notulis) mengembalikan notula ke penyuntingan; tanda tangan yang sudah dibubuhkan pada versi itu dibatalkan.

![Halaman Tanda Tangan Notula dengan kanvas tanda tangan](gambar/tanda-tangan.webp)

### PDF terbit

Setelah semua penanda tangan selesai, tampil **Tanda tangan lengkap** dan PDF diterbitkan otomatis, biasanya kurang dari 1 menit. Halaman diperbarui sendiri. Setelah terbit, status rapat menjadi **Final** dan tombol **Unduh PDF** tersedia di halaman rapat dan halaman tanda tangan. Tautan unduhan berlaku 15 menit; bila kedaluwarsa, muat ulang halaman rapat.

PDF memuat kop instansi, isi notula, tanda tangan, nomor dokumen, dan kode QR verifikasi.

Bila penerbitan gagal, tampil **Penerbitan PDF gagal** beserta alasannya, dan notulis atau administrator dapat klik **Terbitkan ulang**.

![Halaman rapat berstatus Final dengan tombol Unduh PDF](gambar/rapat-final.webp)

![Contoh PDF notula: kop instansi, kegiatan rapat, dan jalannya rapat bernomor](gambar/pdf.webp)

### Verifikasi keaslian

Siapa pun yang memindai QR pada PDF membuka halaman verifikasi `/v/{kode}` tanpa perlu masuk. Halaman ini menampilkan **Dokumen terdaftar** beserta acara, tanggal rapat, nomor dokumen, waktu terbit, dan penanda tangan. Bila dokumen sudah digantikan revisi, halaman menyebut nomor dokumen penggantinya.

Untuk memeriksa apakah sebuah berkas PDF asli, unggah berkas itu di bagian **Periksa keaslian PDF** (maksimal 8 MB), lalu **Periksa**. Hasilnya **Asli dan belum diubah** atau **Tidak cocok dengan dokumen terdaftar**. Berkas yang diunggah tidak disimpan. Kode yang tidak dikenal menampilkan **Dokumen tidak terdaftar**.

![Halaman verifikasi publik setelah PDF diperiksa: Asli dan belum diubah](gambar/verifikasi.webp)

### Revisi notula final

Notula final tidak dapat diubah. Untuk memperbaikinya:

1. Di halaman rapat, klik **Buat Versi Revisi** (notulis pemilik rapat atau administrator).
2. Isi **Alasan revisi**, lalu **Buat versi revisi**.
3. Isi notula disalin ke versi baru untuk disunting di editor, lalu diajukan dan ditandatangani ulang oleh semua penanda tangan.
4. Versi revisi terbit dengan nomor dokumen baru. Dokumen lama tetap tersimpan di **Dokumen terbit** dengan lencana "Digantikan ...", dan tetap berlaku sampai revisi terbit.

## 8. Pimpinan rapat

Pimpinan hanya melihat rapat yang akun pimpinannya dipilih oleh notulis.

- **Dasbor** menampilkan rapat yang Anda pimpin.
- **Buka Editor Notula** menampilkan draf dalam mode baca saja, termasuk transkrip dan audio.
- Saat notula menunggu tanda tangan Anda, buka **Tanda Tangan**, periksa pratinjau, lalu **Tanda tangani** (lihat [bagian 7](#menandatangani)).
- Bila ada yang perlu diperbaiki, isi **Minta revisi** dengan bagian yang perlu diperbaiki, lalu **Kirim permintaan revisi**. Tanda tangan versi itu dibatalkan, dan notula kembali ke notulis dengan catatan Anda tampil di editor.
- Setelah final, unduh PDF dengan **Unduh PDF**.

## 9. Administrator

Menu **Administrasi** di menu samping berisi empat halaman.

### Pengguna

**Kelola Pengguna** mendaftar semua akun dengan pencarian (nama, email, atau NIP) dan saringan **Peran** serta **Status**.

- **Tambah Pengguna**: isi **Nama lengkap**, **Email**, **NIP** (opsional), **Jabatan** (opsional), dan **Peran**, lalu **Simpan**. Akun baru menerima tautan aktivasi lewat email.
- **Ubah**: perbarui data akun. Peran akun sendiri tidak dapat diubah.
- **Nonaktifkan** / **Aktifkan**: akun tidak dihapus agar riwayat notula tetap utuh. Akun nonaktif tidak dapat masuk.

### Pengaturan Aplikasi

- **Identitas instansi**: **Nama instansi**, **Alamat, email, dan situs**, **Baris kop** (satu baris per baris kop), serta **Logo kiri (pemerintah kota)** dan **Logo kanan (instansi)** (PNG atau JPEG, paling besar 1 MB). Semua tercetak di kepala PDF notula.
- **Penanda tangan bawaan**: **Sertakan pimpinan rapat sebagai penanda tangan bawaan** untuk rapat baru.
- **Masa simpan rekaman audio**: **Hapus audio setelah (hari)**, dihitung sejak notula final. Kosongkan agar audio tidak dihapus otomatis. Transkrip dan PDF tetap disimpan.

Klik **Simpan pengaturan**. Penanda tangan bawaan dan masa simpan berlaku untuk rapat baru.

![Pengaturan Aplikasi: identitas instansi dan kop PDF](gambar/admin-pengaturan.webp)

### Glosarium

**Glosarium Istilah** berisi istilah, singkatan, dan nama yang dipakai layanan AI untuk mengoreksi penulisan transkrip, tanpa menambah informasi baru.

- Tambah atau ubah istilah dengan **Istilah** dan **Keterangan**.
- **Impor CSV** dengan kolom `istilah,keterangan` (koma atau titik koma). Istilah yang sudah ada diperbarui keterangannya.
- **Ekspor CSV** mengunduh seluruh glosarium.

### Token API

**Token API** membuat token untuk sistem lain, misalnya SIGAP, yang mengambil rapat, notula, dan PDF bertanda tangan lewat API.

1. Isi **Nama token** (misalnya "SIGAP Brida") dan **Masa berlaku** (30 hari, 90 hari, 365 hari, atau **Tanpa batas**). Centang **Boleh membuat dan mengubah rapat** hanya bila sistem itu juga mengirim undangan rapat ke SINORA (membuat, menjadwal ulang, atau membatalkan rapat yang belum direkam). Lalu klik **Buat token**.
2. Salin token yang tampil. Token **hanya ditampilkan sekali**. Klik **Sudah saya salin** setelah disimpan di tempat aman.
3. **Cabut** menghentikan akses sistem yang memakai token itu. Kolom **Kemampuan** menunjukkan apakah token hanya membaca atau juga boleh membuat rapat.

Rapat yang dibuat lewat API berstatus **Dijadwalkan** dan muncul di dasbor notulis yang ditunjuk. Perekaman, tinjauan, dan tanda tangan tetap dilakukan di SINORA.

Tombol **Dokumentasi API** di halaman itu membuka panduan pemakaian API dengan alamat SINORA yang sedang dipakai: daftar endpoint (cek token, daftar rapat, detail rapat, notula, unduh PDF, serta buat, ubah, dan hapus rapat terjadwal), parameter, contoh perintah `curl` dan PHP yang bisa disalin, kolom respons, contoh respons, dan kode status. Dari halaman itu juga tersedia unduhan spesifikasi **OpenAPI** dan **Koleksi Postman** yang sudah berisi alamat SINORA tersebut. Versi lengkap untuk pengembang ada di [`docs/api/`](../api/).

![Halaman Dokumentasi API untuk administrator](gambar/api.webp)

## 10. Pertanyaan umum

**Apakah transkrip live sama dengan transkrip di editor?**
Tidak. Transkrip live hanya pratinjau selama rapat dan tidak disimpan. Transkrip di editor dibuat dari seluruh rekaman saat diproses.

**Mengapa Salin Teks tidak muncul?**
Masih ada bagian bertanda yang belum dikonfirmasi atau dihapus. Jumlahnya tampil di editor.

**Mengapa notula tidak dapat diajukan?**
Selain bagian bertanda, periksa apakah tempat dan pimpinan rapat sudah diisi (rapat dari Rekam Sekarang).

**Bisakah notula final diubah?**
Tidak. Buat versi revisi dari halaman rapat; revisi terbit dengan nomor dokumen baru.

**Apakah rekaman dikirim ke layanan AI pihak ketiga?**
Tidak. Rekaman diproses di layanan AI milik instansi yang berjalan di mesin sendiri.
