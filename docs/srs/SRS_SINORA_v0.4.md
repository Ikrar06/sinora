**SPESIFIKASI KEBUTUHAN PERANGKAT LUNAK**

*(Software Requirements Specification)*

**SINORA**

**Sistem Notulensi Rapat Otomatis Berbasis Kecerdasan Buatan**

Mitra: Badan Riset dan Inovasi Daerah (Brida) Kota Makassar

Versi 0.4 (Draf)

26 September 2026

**Disusun oleh:**

Ikrar Gempur Tirani (D121231015)

Christianto Trisatria Lapu' (D121231078)

Deryl Dionedith Tammu (D121231048)

Diajukan untuk memenuhi sebagian persyaratan mata kuliah

**Proyek Rekayasa Perangkat Lunak**

Departemen Teknik Informatika, Fakultas Teknik

Universitas Hasanuddin

**RIWAYAT REVISI**

| **Versi** | **Tanggal**       | **Uraian Perubahan**                                                                                                                                                                        | **Penyusun** |
|-----------|-------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|--------------|
| 0.1       | 17 September 2026 | Draf awal berdasarkan hasil pertemuan dengan mitra.                                                                                                                                         | Tim          |
| 0.2       | 18 September 2026 | Penyesuaian format pernyataan kebutuhan dengan ISO/IEC/IEEE 29148:2018, penambahan konvensi dokumen, batasan desain, diagram UML per use case, metode verifikasi, dan matriks keterlacakan. | Tim          |
| 0.3       | 18 September 2026 | Agenda rapat menjadi isian opsional; penambahan KF-22 dan KF-23 tentang penyusunan dan penyuntingan kerangka topik otomatis; pembaruan seluruh diagram UML.                                 | Tim          |
| 0.4       | 26 September 2026 | Revisi berdasarkan rapat mitra 2 (25 September 2026): narasi jalannya rapat bernomor sebagai keluaran utama (KF-10), KF-24 salin teks untuk SIGAP, penanda tangan bawaan notulis (KF-14), keterangan ringkas peserta (KF-03), pengiriman bertahap ke Layanan AI (KF-04), glosarium untuk koreksi istilah (KF-13), KF-17 menjadi satu endpoint baca-saja, KF-18 ditunda, prioritas disusun ulang, IS-09 s.d. IS-14. | Tim          |

**PERSETUJUAN DOKUMEN**

Dokumen ini telah ditinjau dan disetujui sebagai acuan pengembangan oleh pihak-pihak berikut.

| **Peran**                              | **Nama** | **Tanda Tangan** | **Tanggal** |
|----------------------------------------|----------|------------------|-------------|
| Perwakilan Mitra (Brida Kota Makassar) |          |                  |             |
| Dosen Pengampu                         |          |                  |             |
| Ketua Tim Pengembang                   |          |                  |             |

> Versi Markdown dari `SRS_SINORA_v0.4_draf.docx` untuk dibaca Claude Code. Sumber resmi tetap berkas .docx; isi keduanya sama. Daftar isi dihapus; gunakan heading.
>
> **Revisi 0.4 berdasarkan rapat mitra 2 (25 September 2026)** sudah diterapkan pada berkas ini dan pada `SRS_SINORA_v0.4_draf.docx` (lihat Riwayat Revisi, `docs/mitra/2026-09-25_rapat-mitra-2.md`, ADR-002, dan ADR-003).
>
> Penafsiran revisi 0.4 untuk kebutuhan yang teksnya tidak diubah: KNF-04 untuk audio dipenuhi dengan token pemutar Layanan AI yang berlaku paling lama 15 menit; KNF-26 berlaku untuk Layanan AI, sedangkan Aplikasi Web dipasang pada shared hosting mengikuti panduan instalasi (ADR-003); KA-06 dipenuhi dengan antrean berbasis basis data di Aplikasi Web.

# 1. Pendahuluan

## 1.1 Tujuan

Dokumen ini menyajikan spesifikasi kebutuhan perangkat lunak untuk SINORA (Sistem Notulensi Rapat Otomatis) versi 1.0, yaitu sistem berbasis web yang membantu penyusunan notula rapat secara otomatis dengan memanfaatkan kecerdasan buatan. Dokumen ini menjelaskan tujuan dan fitur sistem, lingkungan operasional, antarmuka, kebutuhan fungsional dan non-fungsional, serta batasan yang berlaku dalam pengembangannya.

Dokumen ini ditujukan bagi pemangku kepentingan, yaitu Brida Kota Makassar sebagai mitra dan dosen pengampu mata kuliah, serta bagi tim pengembang sebagai acuan perancangan, implementasi, dan pengujian. Setelah disetujui, dokumen ini menjadi dasar kesepakatan lingkup sistem antara tim dan mitra.

## 1.2 Lingkup Proyek

Penyusunan notula rapat di lingkungan Brida Kota Makassar saat ini dilakukan secara manual. Notulis mencatat pokok pembicaraan selama rapat, lalu merangkum dan mengetik ulang hasilnya menjadi dokumen notula. Proses ini memakan waktu, bergantung pada ketelitian notulis, dan rawan kehilangan informasi penting karena pembahasan rapat sering berkembang ke berbagai arah. Rapat di lingkungan mitra umumnya dilaksanakan secara luring di ruang rapat.

SINORA merekam audio rapat melalui peramban, mengubah ucapan menjadi teks, mengenali pembicara, dan menyusun draf notula terstruktur yang memuat pokok pembahasan, kesimpulan atau keputusan, serta tindak lanjut. Notulis meninjau dan menyunting draf sebelum notula ditandatangani secara digital dan diterbitkan sebagai dokumen PDF. Setiap butir notula ditautkan ke transkrip dan audio sumbernya sehingga isinya dapat diverifikasi. Seluruh pemrosesan kecerdasan buatan dijalankan pada server yang dikendalikan mitra atau tim, tanpa layanan kecerdasan buatan pihak ketiga.

Manfaat yang diharapkan adalah berkurangnya waktu penyusunan notula, meningkatnya kelengkapan pencatatan keputusan dan tindak lanjut, serta tersedianya notula digital yang dapat diverifikasi dan diintegrasikan dengan sistem milik mitra.

**Termasuk dalam lingkup:**

- Pengelolaan data rapat, perekaman audio melalui peramban, dan pengunggahan berkas rekaman.

<!-- -->

- Transkripsi otomatis berbahasa Indonesia, diarisasi, dan pemetaan pembicara.

- Penyusunan draf notula terstruktur beserta penautan ke sumber transkrip.

- Penyuntingan draf, tanda tangan digital, penerbitan PDF, dan verifikasi keaslian dokumen.

- Antarmuka pemrograman aplikasi (API) untuk integrasi dengan sistem milik mitra.

**Di luar lingkup:**

- Pembuatan undangan rapat, daftar hadir, dan dokumentasi foto kegiatan, karena ketiganya telah tersedia pada sistem milik mitra.

- Perekaman rapat daring secara langsung melalui bot atau ekstensi Zoom maupun Google Meet. Rekaman rapat daring tetap dapat diproses melalui fitur unggah rekaman.

- Tanda tangan elektronik tersertifikasi yang diterbitkan Penyelenggara Sertifikasi Elektronik.

## 1.3 Definisi, Akronim, dan Singkatan

**Tabel 1. Definisi, Akronim, dan Singkatan**

| **Istilah**      | **Definisi**                                                                                                 |
|------------------|--------------------------------------------------------------------------------------------------------------|
| API              | Application Programming Interface, antarmuka yang memungkinkan sistem lain berkomunikasi dengan SINORA.      |
| Brida            | Badan Riset dan Inovasi Daerah Kota Makassar.                                                                |
| Butir Notula     | Satu unit isi notula, misalnya satu pokok pembahasan, satu keputusan, atau satu tindak lanjut.               |
| Diarisasi        | Proses menentukan bagian rekaman yang diucapkan oleh masing-masing pembicara.                                |
| Draf Notula      | Notula hasil penyusunan otomatis yang belum ditinjau dan belum ditandatangani.                               |
| Glosarium Sistem | Daftar istilah, singkatan, dan nama yang digunakan sebagai konteks untuk meningkatkan ketepatan transkripsi. |
| Grounding        | Penautan setiap butir notula ke segmen transkrip dan posisi audio yang menjadi sumbernya.                    |
| LLM              | Large Language Model, model bahasa berukuran besar yang digunakan untuk menyusun draf notula.                |
| MVP              | Minimum Viable Product, cakupan produk minimum yang dapat digunakan.                                         |
| Notula           | Dokumen resmi yang memuat catatan jalannya rapat, pokok pembahasan, keputusan, dan tindak lanjut.            |
| Notulis          | Pegawai yang bertugas mencatat rapat dan bertanggung jawab atas isi notula.                                  |
| Pimpinan Rapat   | Pejabat yang memimpin rapat dan mengesahkan notula melalui tanda tangan.                                     |
| SDD              | Software Design Description, dokumen perancangan perangkat lunak.                                            |
| Segmen Transkrip | Potongan transkrip dengan waktu mulai, waktu selesai, dan label pembicara.                                   |
| SIGAP            | Sistem informasi milik Brida Kota Makassar yang akan diintegrasikan dengan SINORA.                           |
| SRS              | Software Requirements Specification, dokumen ini.                                                            |
| STT              | Speech-to-Text, proses pengubahan ucapan menjadi teks.                                                       |
| UML              | Unified Modeling Language, notasi standar pemodelan perangkat lunak.                                         |
| VRAM             | Memori kartu grafis (GPU) yang digunakan untuk menjalankan model kecerdasan buatan.                          |
| WER              | Word Error Rate, persentase kesalahan kata pada hasil transkripsi terhadap transkrip acuan.                  |

## 1.4 Konvensi Dokumen

Pernyataan kebutuhan dalam dokumen ini mengikuti ketentuan berikut.

- Kata **harus** menyatakan kebutuhan yang wajib dipenuhi sistem. Kata **sebaiknya** menyatakan hal yang diinginkan tetapi tidak wajib.

- Setiap kebutuhan dinyatakan sebagai satu kemampuan atau karakteristik tunggal yang dapat diverifikasi, serta tidak menggunakan istilah yang tidak terukur seperti cepat, mudah, atau ramah pengguna tanpa ukuran.

- Kebutuhan disusun dari sudut pandang apa yang harus dilakukan sistem. Pilihan teknologi hanya dicantumkan sebagai kebutuhan apabila merupakan batasan dari mitra.

**Tabel 2. Format Identifikasi**

| **Awalan** | **Arti**                               | **Contoh** |
|------------|----------------------------------------|------------|
| UC         | Use case                               | UC-03      |
| KF         | Kebutuhan fungsional                   | KF-07      |
| KNF        | Kebutuhan non-fungsional               | KNF-13     |
| KA         | Kebutuhan antarmuka eksternal          | KA-02      |
| BT         | Batasan desain dan implementasi        | BT-01      |
| AS         | Asumsi dan ketergantungan              | AS-02      |
| KM         | Kebutuhan mitra (pemangku kepentingan) | KM-04      |
| IS         | Isu terbuka                            | IS-01      |

**Tabel 3. Tingkat Prioritas**

| **Prioritas** | **Arti**                                                                       |
|---------------|--------------------------------------------------------------------------------|
| Wajib         | Termasuk cakupan MVP dan harus tersedia pada demonstrasi pertama kepada mitra. |
| Tinggi        | Harus tersedia pada rilis akhir (Expo) dan menjadi pembeda utama sistem.       |
| Sedang        | Diimplementasikan setelah seluruh kebutuhan Wajib dan Tinggi terpenuhi.        |

**Tabel 4. Metode Verifikasi dan Sumber Kebutuhan**

| **Kode** | **Arti**                                                              |
|----------|-----------------------------------------------------------------------|
| I        | Inspeksi: pemeriksaan dokumen, kode, atau konfigurasi.                |
| A        | Analisis: pengukuran dan perhitungan terhadap data uji.               |
| D        | Demonstrasi: fungsi diperlihatkan berjalan sesuai skenario.           |
| U        | Uji: pengujian terukur dengan data masukan dan hasil yang diharapkan. |
| M        | Sumber kebutuhan: pernyataan mitra pada pertemuan September 2026.     |
| T        | Sumber kebutuhan: analisis tim pengembang.                            |
| R        | Sumber kebutuhan: regulasi atau standar.                              |

## 1.5 Referensi

- ISO/IEC/IEEE. *ISO/IEC/IEEE 29148:2018 Systems and Software Engineering, Life Cycle Processes, Requirements Engineering.* 2018.

- IEEE. *IEEE Std 830-1998, IEEE Recommended Practice for Software Requirements Specifications.* IEEE Computer Society, 1998.

- Object Management Group. *Unified Modeling Language (UML) Specification, Version 2.5.1.* 2017.

- Peraturan Menteri Dalam Negeri Nomor 1 Tahun 2023 tentang Pedoman Tata Naskah Dinas di Lingkungan Pemerintah Daerah.

- Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.

- Peraturan Pemerintah Nomor 71 Tahun 2019 tentang Penyelenggaraan Sistem dan Transaksi Elektronik.

- Catatan pertemuan tim dengan mitra (Brida Kota Makassar) mengenai kebutuhan proyek, September 2026.

## 1.6 Gambaran Umum Dokumen

Bab 2 memberikan gambaran umum sistem untuk seluruh pemangku kepentingan, meliputi perspektif produk, use case setiap aktor, karakteristik pengguna, batasan, serta asumsi. Bab 3 ditulis terutama untuk tim pengembang dan memuat pernyataan kebutuhan yang terukur beserta metode verifikasinya. Bab 4 memuat jadwal pelaksanaan. Lampiran A memuat matriks keterlacakan dari kebutuhan mitra ke kebutuhan sistem, dan Lampiran B memuat isu yang masih perlu dikonfirmasi.

# 2. Deskripsi Umum

## 2.1 Perspektif Produk dan Lingkungan Sistem

SINORA merupakan produk baru yang berdiri sendiri dan melengkapi SIGAP, sistem informasi milik Brida. SIGAP telah menangani undangan, daftar hadir, dan dokumentasi kegiatan, sedangkan SINORA menangani penyusunan notula. Keduanya terhubung melalui API sehingga mitra dapat menggabungkan notula dengan dokumen kegiatan lainnya.

<img src="gambar/image1.png" style="width:6.25in;height:2.97917in" alt="uml2/gambar1_deployment.png uml2/gambar1_deployment.png" />

**Gambar 1. Diagram Deployment SINORA**

Pengguna internal (Notulis, Pimpinan Rapat, dan Administrator) mengakses Aplikasi Web melalui peramban. Aplikasi Web menangani antarmuka, pengelolaan data, penyuntingan, tanda tangan, penerbitan PDF, dan API. Layanan AI menjalankan transkripsi, diarisasi, dan penyusunan notula secara lokal pada server dengan GPU. Kedua komponen berkomunikasi melalui antrean pekerjaan sehingga pemrosesan rekaman yang panjang tidak menghambat penggunaan aplikasi. Pemeriksa Dokumen memindai kode QR pada notula untuk membuka halaman verifikasi keaslian.

## 2.2 Spesifikasi Kebutuhan Fungsional

Bagian ini menguraikan use case setiap aktor. Notulis merupakan aktor utama. Pimpinan Rapat berperan dalam pengesahan notula, Administrator mengelola pengguna dan pengaturan, sedangkan Sistem Eksternal dan Pemeriksa Dokumen masing-masing memiliki satu use case. Rincian teknis setiap use case terdapat pada Bagian 3.2.

<img src="gambar/image2.png" style="width:6.04167in;height:4.26042in" alt="uml2/gambar2_use_case.png uml2/gambar2_use_case.png" />

**Gambar 2. Diagram Use Case SINORA**

Siklus hidup notula ditunjukkan pada Gambar 3. Rapat yang dibuat berstatus Dijadwalkan. Setelah perekaman dihentikan atau rekaman diunggah, sistem memproses audio hingga draf tersedia. Notulis meninjau dan menyunting draf, lalu mengajukannya untuk ditandatangani. Pimpinan Rapat dapat menandatangani atau meminta revisi. Setelah seluruh penanda tangan menandatangani, notula berstatus Final dan tidak dapat diubah; perubahan berikutnya dilakukan melalui versi baru.

<img src="gambar/image3.png" style="width:3.38542in;height:6.66667in" alt="uml2/gambar3_state_machine_notula.png uml2/gambar3_state_machine_notula.png" />

**Gambar 3. Diagram State Machine Notula**

### 2.2.1 Use Case Pengguna Internal

#### UC-01 Masuk Sistem

**Diagram:**

<img src="gambar/image4.png" style="width:3.4375in;height:3.125in" alt="uml2/uc01_masuk_sistem.png uml2/uc01_masuk_sistem.png" />

**Deskripsi Singkat**

Pengguna internal masuk ke sistem untuk mengakses fitur sesuai perannya.

**Langkah Awal**

Sebelum use case ini dimulai, pengguna telah memiliki akun aktif.

1.  Pengguna membuka alamat aplikasi.

<!-- -->

1.  Sistem menampilkan halaman masuk.

2.  Pengguna memasukkan email dan kata sandi.

3.  Sistem menampilkan dasbor sesuai peran pengguna.

**Rujukan:** Bagian 3.2.1, Masuk Sistem

### 2.2.2 Use Case Notulis

#### UC-02 Buat Rapat

**Diagram:**

<img src="gambar/image5.png" style="width:3.70833in;height:1.35417in" alt="uml2/uc02_buat_rapat.png uml2/uc02_buat_rapat.png" />

**Deskripsi Singkat**

Notulis membuat entri rapat baru beserta informasi dasar rapat.

**Langkah Awal**

Sebelum use case ini dimulai, Notulis telah masuk ke sistem.

1.  Notulis memilih menu Buat Notula Baru.

<!-- -->

1.  Sistem menampilkan formulir data rapat.

<!-- -->

1.  Notulis mengisi acara, tanggal, waktu, tempat, dan pimpinan rapat, serta agenda apabila tersedia.

<!-- -->

1.  Sistem menyimpan data rapat dengan status Dijadwalkan.

**Rujukan:** Bagian 3.2.2, Buat Rapat

#### UC-03 Rekam Rapat

**Diagram:**

<img src="gambar/image6.png" style="width:4.79167in;height:1.11458in" alt="uml2/uc03_rekam_rapat.png uml2/uc03_rekam_rapat.png" />

**Deskripsi Singkat**

Notulis merekam jalannya rapat secara langsung melalui peramban.

**Langkah Awal**

Sebelum use case ini dimulai, Notulis telah membuka halaman rapat berstatus Dijadwalkan.

1.  Notulis memilih tombol Mulai Rekam.

<!-- -->

1.  Sistem menampilkan pemberitahuan perekaman dan meminta izin akses mikrofon.

<!-- -->

1.  Sistem merekam audio dan menampilkan durasi, indikator level suara, serta transkrip sementara.

<!-- -->

1.  Notulis memilih tombol Hentikan setelah rapat selesai.

<!-- -->

1.  Sistem menjalankan UC-05 Proses Rekaman.

**Rujukan:** Bagian 3.2.3, Rekam Rapat

#### UC-04 Unggah Rekaman

**Diagram:**

<img src="gambar/image7.png" style="width:4.79167in;height:1.11458in" alt="uml2/uc04_unggah_rekaman.png uml2/uc04_unggah_rekaman.png" />

**Deskripsi Singkat**

Notulis mengunggah berkas rekaman rapat yang direkam menggunakan perangkat lain.

**Langkah Awal**

Sebelum use case ini dimulai, Notulis telah membuka halaman rapat berstatus Dijadwalkan.

1.  Notulis memilih tombol Unggah Rekaman.

<!-- -->

1.  Notulis memilih berkas audio atau video dari perangkatnya.

<!-- -->

1.  Sistem memvalidasi dan mengunggah berkas.

<!-- -->

1.  Sistem menjalankan UC-05 Proses Rekaman.

**Rujukan:** Bagian 3.2.4, Unggah Rekaman

#### UC-05 Proses Rekaman

**Diagram:**

<img src="gambar/image8.png" style="width:4.36458in;height:1.4375in" alt="uml2/uc05_proses_rekaman.png uml2/uc05_proses_rekaman.png" />

**Deskripsi Singkat**

Sistem mengolah rekaman menjadi transkrip berlabel pembicara dan draf notula. Use case ini tidak dijalankan langsung oleh aktor, tetapi disertakan (include) oleh UC-03 dan UC-04. Alur aktivitasnya ditunjukkan pada Gambar 4.

<img src="gambar/image9.png" style="width:3.9375in;height:8.54167in" alt="uml2/gambar4_aktivitas_proses_rekaman_final.png uml2/gambar4_aktivitas_proses_rekaman_final.png" />

**Gambar 4. Diagram Aktivitas Proses Rekaman**

**Rujukan:** Bagian 3.2.5, Proses Rekaman

#### UC-06 Petakan Pembicara

**Diagram:**

<img src="gambar/image10.png" style="width:3.70833in;height:1.35417in" alt="uml2/uc06_petakan_pembicara.png uml2/uc06_petakan_pembicara.png" />

**Deskripsi Singkat**

Notulis menetapkan nama dan jabatan untuk setiap pembicara yang dikenali sistem.

**Langkah Awal**

Sebelum use case ini dimulai, draf notula telah tersedia.

1.  Sistem menampilkan daftar label pembicara beserta cuplikan audio masing-masing.

<!-- -->

1.  Notulis memutar cuplikan dan memilih atau mengetik nama serta jabatan pembicara.

<!-- -->

1.  Sistem memperbarui label pembicara pada transkrip dan draf.

**Rujukan:** Bagian 3.2.6, Petakan Pembicara

#### UC-07 Tinjau dan Sunting Draf Notula

**Diagram:**

<img src="gambar/image11.png" style="width:4.23958in;height:1.35417in" alt="uml2/uc07_tinjau_sunting_draf.png uml2/uc07_tinjau_sunting_draf.png" />

**Deskripsi Singkat**

Notulis memeriksa kesesuaian draf dengan jalannya rapat dan memperbaiki isinya.

**Langkah Awal**

Sebelum use case ini dimulai, draf notula telah tersedia.

1.  Sistem menampilkan draf per bagian berdampingan dengan transkrip.

<!-- -->

1.  Notulis memilih sebuah butir; sistem menyorot segmen sumber dan memutar audio pada posisi tersebut.

<!-- -->

1.  Notulis menyunting, menambah, menghapus, atau mengurutkan ulang butir.

<!-- -->

1.  Notulis menyimpan perubahan dan memilih Ajukan Tanda Tangan.

**Rujukan:** Bagian 3.2.7, Tinjau dan Sunting Draf Notula

#### UC-09 Terbitkan dan Unduh PDF

**Diagram:**

<img src="gambar/image12.png" style="width:4.79167in;height:1.28125in" alt="uml2/uc09_terbitkan_unduh_pdf.png uml2/uc09_terbitkan_unduh_pdf.png" />

**Deskripsi Singkat**

Sistem menerbitkan notula final dan Notulis mengunduh berkas PDF. Sistem Eksternal menerima pemberitahuan penerbitan.

**Langkah Awal**

Sebelum use case ini dimulai, seluruh penanda tangan telah menandatangani notula.

1.  Sistem membentuk PDF sesuai templat dan menyematkan kode QR verifikasi.

<!-- -->

1.  Sistem mengirim pemberitahuan ke Sistem Eksternal.

<!-- -->

1.  Notulis memilih Unduh PDF dan sistem menyediakan berkas.

**Rujukan:** Bagian 3.2.9, Terbitkan dan Unduh PDF

### 2.2.3 Use Case Notulis dan Pimpinan Rapat

#### UC-08 Tanda Tangani Notula

**Diagram:**

<img src="gambar/image13.png" style="width:3.79167in;height:2.36458in" alt="uml2/uc08_tanda_tangani_notula.png uml2/uc08_tanda_tangani_notula.png" />

**Deskripsi Singkat**

Penanda tangan mengesahkan notula dengan tanda tangan digital.

**Langkah Awal**

Sebelum use case ini dimulai, notula telah diajukan untuk ditandatangani.

1.  Penanda tangan membuka pratinjau notula.

<!-- -->

1.  Penanda tangan membubuhkan tanda tangan pada kanvas.

<!-- -->

1.  Penanda tangan mengonfirmasi penandatanganan.

<!-- -->

1.  Sistem mencatat tanda tangan, identitas, dan waktu penandatanganan.

**Rujukan:** Bagian 3.2.8, Tanda Tangani Notula

### 2.2.4 Use Case Pemeriksa Dokumen

#### UC-10 Verifikasi Dokumen

**Diagram:**

<img src="gambar/image14.png" style="width:3.70833in;height:1.35417in" alt="uml2/uc10_verifikasi_dokumen.png uml2/uc10_verifikasi_dokumen.png" />

**Deskripsi Singkat**

Pihak yang menerima salinan notula memeriksa keaslian dokumen.

**Langkah Awal**

Sebelum use case ini dimulai, Pemeriksa Dokumen memegang salinan cetak atau berkas PDF notula.

1.  Pemeriksa Dokumen memindai kode QR pada notula.

<!-- -->

1.  Sistem menampilkan identitas rapat, penanda tangan, dan waktu penerbitan.

<!-- -->

1.  Pemeriksa Dokumen dapat mengunggah berkas PDF untuk dicocokkan dengan dokumen asli.

**Rujukan:** Bagian 3.2.10, Verifikasi Dokumen

### 2.2.5 Use Case Sistem Eksternal

#### UC-11 Ambil Notula via API

**Diagram:**

<img src="gambar/image15.png" style="width:3.75in;height:1.35417in" alt="uml2/uc11_ambil_notula_api.png uml2/uc11_ambil_notula_api.png" />

**Deskripsi Singkat**

Sistem milik mitra mengambil data dan dokumen notula untuk digabungkan dengan undangan, daftar hadir, dan dokumentasi.

**Langkah Awal**

Sebelum use case ini dimulai, Sistem Eksternal telah memiliki token API yang valid.

1.  Sistem Eksternal mengirim permintaan data notula.

<!-- -->

1.  SINORA memvalidasi token.

<!-- -->

1.  SINORA mengirimkan data notula dalam format JSON dan berkas PDF.

**Rujukan:** Bagian 3.2.11, Ambil Notula via API

### 2.2.6 Use Case Administrator

#### UC-12 Kelola Pengguna

**Diagram:**

<img src="gambar/image16.png" style="width:3.70833in;height:1.35417in" alt="uml2/uc12_kelola_pengguna.png uml2/uc12_kelola_pengguna.png" />

**Deskripsi Singkat**

Administrator menambah, mengubah, atau menonaktifkan akun pengguna.

**Langkah Awal**

Sebelum use case ini dimulai, Administrator telah masuk ke sistem.

1.  Administrator membuka menu Pengguna.

<!-- -->

1.  Sistem menampilkan daftar pengguna.

<!-- -->

1.  Administrator menambah, mengubah, atau menonaktifkan akun.

<!-- -->

1.  Sistem menyimpan perubahan dan mencatatnya pada log audit.

**Rujukan:** Bagian 3.2.12, Kelola Pengguna

#### UC-13 Kelola Pengaturan dan Glosarium

**Diagram:**

<img src="gambar/image17.png" style="width:4.35417in;height:1.35417in" alt="uml2/uc13_kelola_pengaturan.png uml2/uc13_kelola_pengaturan.png" />

**Deskripsi Singkat**

Administrator mengatur identitas instansi pada templat notula dan memelihara glosarium istilah.

**Langkah Awal**

Sebelum use case ini dimulai, Administrator telah masuk ke sistem.

1.  Administrator membuka menu Pengaturan.

<!-- -->

1.  Administrator mengubah kop, logo, nama instansi, atau penanda tangan bawaan.

<!-- -->

1.  Administrator mengelola daftar glosarium.

<!-- -->

1.  Sistem menyimpan perubahan.

**Rujukan:** Bagian 3.2.13, Kelola Pengaturan dan Glosarium

## 2.3 Pemangku Kepentingan dan Karakteristik Pengguna

**Tabel 5. Pemangku Kepentingan dan Kelas Pengguna**

| **Pihak**           | **Kepentingan**                                                 | **Karakteristik**                                                                                                                                          |
|---------------------|-----------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Notulis             | Menyusun notula dengan lebih cepat dan lengkap.                 | Terbiasa menggunakan komputer, peramban, dan penyunting teks; tidak memerlukan pengetahuan teknis kecerdasan buatan. Menggunakan sistem pada setiap rapat. |
| Pimpinan Rapat      | Mengesahkan notula yang akurat.                                 | Mampu membuka aplikasi pada komputer, tablet, atau ponsel dan membubuhkan tanda tangan pada layar. Menggunakan sistem sesekali.                            |
| Administrator       | Mengelola akun, pengaturan, dan glosarium.                      | Memahami pengelolaan akun dan pengaturan aplikasi.                                                                                                         |
| Tenaga Teknis Mitra | Memasang, memelihara, dan mengintegrasikan sistem dengan SIGAP. | Memahami Laravel, Linux, dan Docker; berpedoman pada dokumentasi teknis.                                                                                   |
| Pemeriksa Dokumen   | Memastikan keaslian notula yang diterima.                       | Mampu memindai kode QR menggunakan ponsel.                                                                                                                 |
| Dosen Pengampu      | Menilai kualitas proses dan hasil rekayasa perangkat lunak.     | Tidak menggunakan sistem secara operasional.                                                                                                               |

## 2.4 Kebutuhan Non-Fungsional

Kerahasiaan data rapat merupakan kebutuhan non-fungsional utama: audio, transkrip, dan notula tidak dikirim ke layanan kecerdasan buatan pihak ketiga. Kebutuhan lain meliputi keamanan akses, kinerja pemrosesan pada perangkat acuan, keandalan perekaman, kualitas keluaran kecerdasan buatan, kegunaan, serta kemudahan pemeliharaan. Seluruhnya dinyatakan secara terukur pada Bagian 3.3.

## 2.5 Batasan Desain dan Implementasi

**Tabel 6. Batasan Desain dan Implementasi**

| **ID** | **Batasan**                                                                                                                                                    | **Sumber** |
|--------|----------------------------------------------------------------------------------------------------------------------------------------------------------------|------------|
| BT-01  | Aplikasi web harus dibangun menggunakan kerangka kerja Laravel agar selaras dengan SIGAP.                                                                      | M          |
| BT-02  | Pemrosesan transkripsi, diarisasi, dan penyusunan notula harus menggunakan model yang dijalankan secara mandiri, bukan layanan kecerdasan buatan pihak ketiga. | M          |
| BT-03  | Sistem harus dapat dijalankan pada perangkat acuan dengan GPU NVIDIA RTX 3060 12 GB yang digunakan selama pengembangan dan Expo.                               | T          |
| BT-04  | Apabila server mitra tidak tersedia dan digunakan server sewaan, pusat data harus berada di Indonesia.                                                         | R          |
| BT-05  | Format notula harus mengacu pada pedoman tata naskah dinas pemerintah daerah.                                                                                  | R          |
| BT-06  | Pengelolaan data pribadi harus memenuhi Undang-Undang Nomor 27 Tahun 2022.                                                                                     | R          |
| BT-07  | Pengembangan harus diselesaikan dalam satu semester sesuai jadwal mata kuliah.                                                                                 | T          |

## 2.6 Asumsi dan Ketergantungan

**Tabel 7. Asumsi dan Ketergantungan**

| **ID** | **Asumsi atau Ketergantungan**                                                                                                  |
|--------|---------------------------------------------------------------------------------------------------------------------------------|
| AS-01  | Rapat didominasi bahasa Indonesia ragam formal dengan sisipan dialek atau bahasa daerah dalam jumlah terbatas.                  |
| AS-02  | Tersedia perangkat perekam yang memadai di ruang rapat, disarankan mikrofon konferensi atau mikrofon eksternal omnidirectional. |
| AS-03  | Mitra bersedia memvalidasi rancangan templat notula karena belum tersedia templat baku.                                         |
| AS-04  | Rincian teknis SIGAP belum diketahui; integrasi bergantung pada kesediaan mitra menggunakan API SINORA.                         |
| AS-05  | Rekaman rapat asli mitra belum tersedia; evaluasi awal menggunakan data pengganti sebagaimana Bagian 3.3.5.                     |

#  3. Spesifikasi Kebutuhan

## 3.1 Kebutuhan Antarmuka Eksternal

### 3.1.1 Antarmuka Pengguna

**Tabel 8. Kebutuhan Antarmuka Pengguna**

| **ID** | **Kebutuhan**                                                                                                        | **Verifikasi** |
|--------|----------------------------------------------------------------------------------------------------------------------|----------------|
| KA-01  | Antarmuka pengguna harus dapat diakses melalui dua versi terbaru Google Chrome, Microsoft Edge, dan Mozilla Firefox. | U              |
| KA-02  | Antarmuka pengguna harus dapat digunakan tanpa pengguliran horizontal pada lebar layar paling kecil 768 piksel.      | U              |
| KA-03  | Editor notula harus menampilkan draf notula dan transkrip secara berdampingan beserta pemutar audio.                 | D              |

### 3.1.2 Antarmuka Perangkat Keras

**Tabel 9. Kebutuhan Antarmuka Perangkat Keras**

| **ID** | **Kebutuhan**                                                                                   | **Verifikasi** |
|--------|-------------------------------------------------------------------------------------------------|----------------|
| KA-04  | Layanan AI harus berjalan pada server dengan GPU NVIDIA berkapasitas VRAM paling sedikit 12 GB. | D              |
| KA-05  | Fitur perekaman harus menggunakan mikrofon yang terdeteksi oleh peramban pada perangkat klien.  | D              |

### 3.1.3 Antarmuka Perangkat Lunak

**Tabel 10. Kebutuhan Antarmuka Perangkat Lunak**

| **ID** | **Kebutuhan**                                                                                                                               | **Verifikasi** |
|--------|---------------------------------------------------------------------------------------------------------------------------------------------|----------------|
| KA-06  | Aplikasi Web harus berkomunikasi dengan Layanan AI melalui antrean pekerjaan sehingga kegagalan Layanan AI tidak menghentikan Aplikasi Web. | U              |
| KA-07  | Sistem harus menyimpan data pada basis data relasional yang didukung Laravel.                                                               | I              |
| KA-08  | Dokumen PDF yang diterbitkan harus memuat teks yang dapat dicari dan disalin, bukan hanya gambar.                                           | I              |

Rencana teknologi berikut bersifat informatif dan akan ditetapkan pada dokumen perancangan (SDD) berdasarkan hasil uji kelayakan: PHP dengan Laravel, MySQL/MariaDB atau PostgreSQL, antrean berbasis basis data di Aplikasi Web (kompatibel shared hosting), Python dengan FastAPI untuk Layanan AI, keluarga model Whisper untuk transkripsi, pyannote untuk diarisasi, LLM open-weight yang dijalankan melalui Ollama atau vLLM, DomPDF untuk pembentukan PDF, serta Docker Compose untuk penerapan Layanan AI (revisi 0.4, ADR-003).

### 3.1.4 Antarmuka Komunikasi

**Tabel 11. Kebutuhan Antarmuka Komunikasi**

| **ID** | **Kebutuhan**                                                                                            | **Verifikasi** |
|--------|----------------------------------------------------------------------------------------------------------|----------------|
| KA-09  | Seluruh komunikasi antara klien dan server harus menggunakan HTTPS dengan TLS versi 1.2 atau lebih baru. | I              |
| KA-10  | API harus menggunakan format JSON dan autentikasi token.                                                 | U              |
| KA-11  | Dokumentasi API harus disediakan dalam format OpenAPI 3.                                                 | I              |

## 3.2 Kebutuhan Fungsional

Tabel 12 memuat seluruh kebutuhan fungsional. Setiap kebutuhan dirinci melalui use case pada Bagian 3.2.1 sampai 3.2.13.

**Tabel 12. Daftar Kebutuhan Fungsional**

| **ID** | **Pernyataan Kebutuhan**                                                                                                                                               | **Prioritas** | **Verif.** | **Sumber** | **Use Case** |
|--------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------|---------------|------------|------------|--------------|
| KF-01  | Sistem harus mengautentikasi pengguna menggunakan email dan kata sandi sebelum memberikan akses ke fitur internal. | Wajib | U          | T          | UC-01        |
| KF-02  | Sistem harus membatasi akses fitur berdasarkan peran pengguna (Notulis, Pimpinan Rapat, Administrator). | Wajib | U          | T          | UC-01        |
| KF-03  | Sistem harus memungkinkan Notulis membuat dan mengubah data rapat yang memuat acara, tanggal, waktu, tempat, pimpinan rapat, dan keterangan ringkas peserta, dengan agenda sebagai isian opsional. | Wajib | D          | M          | UC-02        |
| KF-04  | Sistem harus merekam audio rapat melalui peramban dan mengirimkannya ke Layanan AI secara bertahap selama perekaman berlangsung, dalam bagian berukuran paling besar 8 MiB yang dapat dikirim ulang setelah gangguan koneksi. | Tinggi | U          | M          | UC-03        |
| KF-05  | Sistem harus menampilkan transkrip sementara selama perekaman berlangsung. | Sedang | D          | M          | UC-03        |
| KF-06  | Sistem harus menerima unggahan berkas rekaman berformat MP3, M4A, WAV, OGG, WEBM, dan MP4. | Wajib | U          | T          | UC-04        |
| KF-07  | Sistem harus mentranskripsi audio berbahasa Indonesia menjadi segmen teks bercap waktu. | Wajib | U          | M          | UC-05        |
| KF-08  | Sistem harus memberi label pembicara pada setiap segmen transkrip melalui diarisasi. | Tinggi | U          | M          | UC-05        |
| KF-09  | Sistem harus memungkinkan Notulis memetakan setiap label pembicara ke nama dan jabatan. | Tinggi | D          | T          | UC-06        |
| KF-10  | Sistem harus menyusun draf jalannya rapat berupa paragraf bernomor yang kronologis (pembukaan oleh pimpinan, pemaparan dan pembahasan, tanya jawab, kesepakatan tindak lanjut, penutupan) beserta rincian terstruktur berupa pokok pembahasan, keputusan, dan tindak lanjut. | Wajib | A          | M          | UC-05        |
| KF-11  | Sistem harus menautkan setiap butir draf notula ke paling sedikit satu segmen transkrip sumber, atau menandai butir tersebut apabila sumber tidak ditemukan. | Tinggi | U          | T          | UC-05, UC-07 |
| KF-12  | Sistem harus memungkinkan Notulis menyunting draf notula dan menyimpan setiap perubahan sebagai versi baru. | Wajib | D          | T          | UC-07        |
| KF-13  | Sistem harus menggunakan glosarium istilah untuk mengoreksi penulisan istilah pada transkrip hasil transkripsi, tanpa menambah informasi baru. | Sedang | A          | T          | UC-05, UC-13 |
| KF-14  | Sistem harus merekam tanda tangan digital melalui kanvas beserta identitas penanda tangan dan waktu penandatanganan, dengan Notulis sebagai penanda tangan bawaan dan Pimpinan Rapat sebagai penanda tangan opsional. | Wajib | D          | M          | UC-08        |
| KF-15  | Sistem harus menerbitkan notula final dalam format PDF sesuai templat notula yang disetujui mitra. | Wajib | I          | M          | UC-09        |
| KF-16  | Sistem harus menyematkan kode QR pada PDF yang mengarah ke halaman verifikasi keaslian dokumen. | Sedang | D          | T          | UC-09, UC-10 |
| KF-17  | Sistem harus menyediakan API untuk sistem eksternal: daftar rapat (dengan saringan dan sinkronisasi berkala `diperbarui_sejak`), detail rapat, notula (metadata, jalannya rapat sebagai teks bernomor dan larik, rincian, versi terbit), unduh PDF bertanda tangan, pembuatan rapat berstatus Dijadwalkan, serta pengubahan dan penghapusan rapat yang masih Dijadwalkan dan belum direkam, dengan kemampuan token terpisah, dan cek token. *(Revisi 0.5, ADR-005.)* | Sedang | U          | M          | UC-11        |
| KF-18  | *(Dihapus dari rencana pada revisi 0.4; dicatat sebagai pengembangan lanjutan.)* Sistem mengirim webhook ke Sistem Eksternal ketika notula berstatus Final. | - | U          | M          | UC-09, UC-11 |
| KF-19  | Sistem harus memungkinkan Administrator menambah, mengubah, dan menonaktifkan akun pengguna. | Wajib | D          | T          | UC-12        |
| KF-20  | Sistem harus memungkinkan Administrator mengatur kop, logo, nama instansi, dan penanda tangan bawaan. | Sedang | D          | T          | UC-13        |
| KF-21  | Sistem harus memungkinkan pemrosesan ulang rekaman yang gagal diproses mulai dari tahap terakhir yang berhasil. | Tinggi | U          | T          | UC-05        |
| KF-22  | Sistem harus menyusun kerangka topik rapat secara otomatis dari isi transkrip apabila agenda tidak diisi. | Tinggi | A          | T          | UC-05        |
| KF-23  | Sistem harus memungkinkan Notulis mengubah nama, menggabungkan, dan memisahkan topik hasil deteksi. | Tinggi | D          | T          | UC-07        |
| KF-24  | Sistem harus menyediakan tombol untuk menyalin teks jalannya rapat sebagai daftar bernomor polos yang siap ditempel ke kolom Catatan Notulensi / Jalannya Rapat di SIGAP. | Wajib | D | M | UC-07 |

### 3.2.1 Masuk Sistem

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-01</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis, Pimpinan Rapat, Administrator</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-01, KF-02</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Pengguna membuka alamat aplikasi.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Pengguna memiliki akun aktif.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan halaman masuk.</p></li>
</ol>
<ol type="1">
<li><p>Pengguna memasukkan email dan kata sandi.</p></li>
</ol>
<ol type="1">
<li><p>Sistem memvalidasi kredensial.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menampilkan dasbor sesuai peran pengguna.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Pada langkah 3, apabila kredensial tidak valid, sistem menampilkan pesan galat dan kembali ke langkah 2.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Pengguna berada dalam sesi yang terautentikasi.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Setelah lima kali percobaan gagal berturut-turut, sistem menangguhkan percobaan masuk selama 15 menit.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Pengguna dapat mengatur ulang kata sandi melalui email.</td>
</tr>
</tbody>
</table>

### 3.2.2 Buat Rapat

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-02</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-03</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Notulis memilih Buat Notula Baru.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Notulis telah masuk ke sistem.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan formulir data rapat.</p></li>
</ol>
<ol type="1">
<li><p>Notulis mengisi acara, tanggal, waktu mulai, tempat, dan pimpinan rapat, serta agenda apabila tersedia.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memilih Simpan.</p></li>
</ol>
<ol type="1">
<li><p>Sistem memvalidasi isian wajib.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menyimpan rapat dengan status Dijadwalkan dan menampilkan halaman rapat.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Pada langkah 4, apabila isian wajib belum lengkap, sistem menandai isian tersebut dan kembali ke langkah 2.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Data rapat tersimpan dengan status Dijadwalkan.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Notulis dapat membatalkan pengisian kapan saja.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Agenda bersifat opsional. Apabila diisi, agenda digunakan sebagai jangkar segmentasi topik; apabila tidak, sistem menyusun kerangka topik sendiri (KF-22). Data rapat dapat diubah selama notula belum berstatus Final.</td>
</tr>
</tbody>
</table>

### 3.2.3 Rekam Rapat

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-03</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-04, KF-05, KNF-10, KNF-16</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Notulis memilih Mulai Rekam.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Rapat berstatus Dijadwalkan dan perangkat memiliki mikrofon.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan pemberitahuan agar peserta diberi tahu bahwa rapat direkam.</p></li>
</ol>
<ol type="1">
<li><p>Sistem meminta izin akses mikrofon.</p></li>
</ol>
<ol type="1">
<li><p>Sistem mengubah status rapat menjadi Merekam dan mulai merekam.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menyimpan audio sementara di peramban dan mengirimkannya secara bertahap ke Layanan AI selama perekaman berlangsung (revisi 0.4).</p></li>
</ol>
<ol type="1">
<li><p>Sistem menampilkan durasi, indikator level suara, dan transkrip sementara.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memilih Hentikan.</p></li>
</ol>
<ol type="1">
<li><p>Sistem meminta konfirmasi, menunggu seluruh bagian audio terkirim, meminta Layanan AI menyelesaikan unggahan, dan menjalankan UC-05.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Notulis dapat menjeda dan melanjutkan perekaman. Apabila koneksi terputus, sistem tetap merekam, menyimpan potongan di peramban, dan mengirim ulang setelah koneksi pulih.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Rekaman lengkap tersimpan di server dan rapat berstatus Diproses.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Apabila izin mikrofon ditolak, sistem menampilkan panduan pemberian izin dan tidak memulai perekaman.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Transkrip sementara hanya bersifat pratinjau; transkrip akhir dihasilkan ulang setelah rekaman selesai. Perekaman tidak menggunakan layanan pengenalan suara bawaan peramban karena layanan tersebut dapat mengirimkan audio ke server pihak ketiga (BT-02).</td>
</tr>
</tbody>
</table>

### 3.2.4 Unggah Rekaman

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-04</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-06</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Notulis memilih Unggah Rekaman.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Rapat berstatus Dijadwalkan.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Notulis memilih berkas dari perangkat.</p></li>
</ol>
<ol type="1">
<li><p>Sistem memvalidasi format dan ukuran berkas.</p></li>
</ol>
<ol type="1">
<li><p>Sistem mengunggah berkas secara bertahap dan menampilkan progres.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menjalankan UC-05.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Pada langkah 2, apabila format atau ukuran tidak sesuai, sistem menampilkan pesan galat.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Berkas rekaman tersimpan dan rapat berstatus Diproses.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Unggahan yang terputus dapat dilanjutkan tanpa mengulang dari awal.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Batas ukuran berkas ditetapkan pada SDD.</td>
</tr>
</tbody>
</table>

### 3.2.5 Proses Rekaman

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-05</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Sistem (disertakan oleh UC-03 dan UC-04)</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-07, KF-08, KF-10, KF-11, KF-13, KF-21, KF-22, KNF-01, KNF-13</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Perekaman dihentikan atau unggahan rekaman selesai.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Berkas audio lengkap tersimpan di server.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem memasukkan pekerjaan ke antrean.</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI menormalkan audio ke format mono 16 kHz.</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI melakukan diarisasi untuk menentukan giliran bicara dan label pembicara.</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI mentranskripsi setiap giliran bicara dan menghasilkan segmen transkrip bercap waktu berlabel pembicara (revisi 0.4: diarisasi sebelum transkripsi, ADR-002).</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI membersihkan transkrip dari kata pengisi dan pengulangan serta mengoreksi penulisan istilah berdasarkan glosarium, dengan tetap menyimpan transkrip asli.</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI membagi transkrip menjadi bagian berdasarkan topik pembahasan. Apabila agenda tersedia, agenda digunakan sebagai jangkar; apabila tidak, sistem mengidentifikasi topik dari pembukaan rapat dan perubahan makna antarkalimat, lalu memberi judul setiap topik.</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI mengekstraksi pokok pembahasan, keputusan, dan tindak lanjut per jendela waktu yang saling tumpang tindih dalam format terstruktur beserta rujukan segmen sumber, lalu mengelompokkannya ke dalam topik.</p></li>
</ol>
<ol type="1">
<li><p>Layanan AI menyusun jalannya rapat berupa paragraf bernomor yang kronologis dalam bahasa Indonesia baku, setiap paragraf dengan rujukan segmen sumber, serta menggabungkan hasil ekstraksi menjadi rincian terstruktur.</p></li>
</ol>
<ol type="1">
<li><p>Sistem memvalidasi rujukan setiap paragraf dan butir, serta menandai yang tidak memiliki sumber valid atau memuat fakta di luar sumber.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menyimpan draf sebagai versi 1, mengubah status menjadi Draf Tersedia, dan mengirim notifikasi kepada Notulis.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Selama pemrosesan, sistem menampilkan tahap yang sedang berjalan.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Transkrip, label pembicara, dan draf notula tersimpan.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Apabila terjadi galat, sistem mengubah status menjadi Gagal Diproses, mencatat log galat, dan menyediakan tombol Proses Ulang.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Model dimuat secara bergantian sesuai tahap untuk menyesuaikan kapasitas VRAM. Draf tidak pernah diterbitkan tanpa tinjauan Notulis.</td>
</tr>
</tbody>
</table>

### 3.2.6 Petakan Pembicara

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-06</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-09</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Notulis membuka tab Pembicara pada halaman notula.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Rapat berstatus Draf Tersedia.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan label pembicara, total waktu bicara, dan cuplikan audio.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memutar cuplikan.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memilih pengguna terdaftar atau mengetik nama dan jabatan pembicara.</p></li>
</ol>
<ol type="1">
<li><p>Sistem memperbarui label pada transkrip dan draf.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Notulis dapat menggabungkan dua label yang merupakan orang yang sama, atau memindahkan segmen ke pembicara lain.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Transkrip dan draf menampilkan nama pembicara.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Notulis dapat membiarkan label tanpa nama.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Pemetaan tidak mengubah isi transkrip.</td>
</tr>
</tbody>
</table>

### 3.2.7 Tinjau dan Sunting Draf Notula

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-07</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-10, KF-11, KF-12, KF-23, KF-24, KNF-17</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Notulis membuka editor notula.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Rapat berstatus Draf Tersedia.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan draf per bagian (pembukaan, pokok pembahasan, kesimpulan atau keputusan, tindak lanjut, penutup) berdampingan dengan transkrip.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memilih sebuah butir; sistem menyorot segmen sumber dan memutar audio pada posisi tersebut.</p></li>
</ol>
<ol type="1">
<li><p>Notulis menyunting, menambah, menghapus, atau mengurutkan butir.</p></li>
</ol>
<ol type="1">
<li><p>Notulis melengkapi penanggung jawab dan tenggat tindak lanjut.</p></li>
</ol>
<ol type="1">
<li><p>Notulis menyimpan; sistem menyimpan versi baru.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memilih Ajukan Tanda Tangan.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Notulis dapat membandingkan versi dan memulihkan versi sebelumnya. Notulis juga dapat mengubah nama, menggabungkan, atau memisahkan topik hasil deteksi; sistem menyesuaikan pengelompokan butir tanpa mengubah isinya.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Notula berstatus Menunggu Tanda Tangan.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Sistem menolak pengajuan apabila masih terdapat butir bertanda yang belum dikonfirmasi atau dihapus.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Draf disimpan otomatis secara berkala (KNF-17).</td>
</tr>
</tbody>
</table>

### 3.2.8 Tanda Tangani Notula

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-08</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis, Pimpinan Rapat</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-14</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Penanda tangan membuka notula yang menunggu tanda tangan.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Notula berstatus Menunggu Tanda Tangan dan penanda tangan telah masuk ke sistem.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan pratinjau notula.</p></li>
</ol>
<ol type="1">
<li><p>Penanda tangan membubuhkan tanda tangan pada kanvas atau memilih tanda tangan tersimpan.</p></li>
</ol>
<ol type="1">
<li><p>Penanda tangan mengonfirmasi.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menyimpan gambar tanda tangan, identitas penanda tangan, dan waktu.</p></li>
</ol>
<ol type="1">
<li><p>Apabila seluruh penanda tangan telah menandatangani, sistem menjalankan UC-09.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Pimpinan Rapat dapat memilih Minta Revisi dengan catatan; sistem mengembalikan status ke Draf Tersedia. Penanda tangan yang hadir langsung dapat menandatangani pada perangkat Notulis setelah verifikasi kata sandi.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Tanda tangan tercatat pada versi notula yang ditandatangani.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Penanda tangan dapat membatalkan sebelum konfirmasi.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Susunan penanda tangan standar adalah Notulis dan Pimpinan Rapat, dan dapat diatur per rapat.</td>
</tr>
</tbody>
</table>

### 3.2.9 Terbitkan dan Unduh PDF

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-09</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Notulis; Sistem Eksternal (penerima pemberitahuan)</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-15, KF-16, KNF-06</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Seluruh penanda tangan telah menandatangani.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Notula memiliki tanda tangan lengkap.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem membentuk PDF berdasarkan templat notula.</p></li>
</ol>
<ol type="1">
<li><p>Sistem membuat kode verifikasi dan menyematkan kode QR.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menghitung dan menyimpan nilai hash SHA-256 dokumen.</p></li>
</ol>
<ol type="1">
<li><p>Sistem mengubah status menjadi Final.</p></li>
</ol>
<ol type="1">
<li><p>Notulis memilih Unduh PDF dan sistem menyediakan berkas.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Tidak ada.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Dokumen PDF final tersimpan dan tidak dapat diubah.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Apabila pembentukan PDF gagal, sistem mencatat galat dan mencoba ulang paling banyak tiga kali.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td><p>Struktur dokumen notula (divalidasi dengan mitra, IS-02):</p>
<ul>
<li><p>Kop instansi (logo pemerintah kota dan logo instansi) dan judul NOTULA RAPAT beserta nama acara</p></li>
<li><p>A. Kegiatan Rapat: hari/tanggal, waktu, tempat, acara/pembahasan, pimpinan rapat, peserta rapat (keterangan ringkas), dan notulis</p></li>
<li><p>B. Pelaksanaan Kegiatan: jalannya rapat berupa paragraf bernomor yang kronologis, diikuti tindak lanjut bila ada</p></li>
<li><p>Tanda tangan notulis (wajib) dan pimpinan rapat (opsional)</p></li>
<li><p>Kode QR dan ID dokumen di footer (revisi 0.4, mengikuti halaman notula SIGAP; lihat docs/mitra/2026-09-25_rapat-mitra-2.md)</p></li>
</ul></td>
</tr>
</tbody>
</table>

### 3.2.10 Verifikasi Dokumen

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-10</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Pemeriksa Dokumen</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-16, KNF-06</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Pemeriksa Dokumen memindai kode QR atau membuka alamat verifikasi.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Dokumen memiliki kode verifikasi.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem mencari dokumen berdasarkan kode verifikasi.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menampilkan acara, tanggal rapat, nama penanda tangan, dan waktu penerbitan.</p></li>
</ol>
<ol type="1">
<li><p>Pemeriksa Dokumen dapat mengunggah berkas PDF.</p></li>
</ol>
<ol type="1">
<li><p>Sistem membandingkan nilai hash berkas dengan nilai hash tersimpan dan menampilkan hasilnya.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Apabila kode tidak ditemukan, sistem menampilkan keterangan bahwa dokumen tidak terdaftar.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Pemeriksa Dokumen mengetahui status keaslian dokumen.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Tidak ada.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Halaman verifikasi tidak menampilkan isi notula maupun transkrip.</td>
</tr>
</tbody>
</table>

### 3.2.11 Ambil Notula via API

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-11</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Sistem Eksternal (SIGAP)</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-17, KA-10, KNF-09</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Sistem Eksternal mengirim permintaan API baca-saja (webhook ditunda sebagai pengembangan lanjutan, revisi 0.4).</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Sistem Eksternal memiliki token API aktif yang diterbitkan Administrator.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem Eksternal mengirim permintaan dengan token.</p></li>
</ol>
<ol type="1">
<li><p>SINORA memvalidasi token dan cakupan akses.</p></li>
</ol>
<ol type="1">
<li><p>SINORA mengirim data notula (JSON) atau berkas PDF.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Sistem Eksternal dapat membuat rapat baru melalui API sehingga data rapat tidak perlu diisi ulang.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Sistem Eksternal memperoleh data yang diminta.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Token tidak valid atau permintaan melebihi batas laju menghasilkan respons galat HTTP yang sesuai.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Titik akhir minimal: daftar rapat, detail notula, unduh PDF, status pemrosesan, dan pembuatan rapat.</td>
</tr>
</tbody>
</table>

### 3.2.12 Kelola Pengguna

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-12</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Administrator</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-19, KNF-08</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Administrator membuka menu Pengguna.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Administrator telah masuk ke sistem.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Sistem menampilkan daftar pengguna.</p></li>
</ol>
<ol type="1">
<li><p>Administrator menambah pengguna dengan nama, NIP, jabatan, email, dan peran.</p></li>
</ol>
<ol type="1">
<li><p>Sistem mengirim tautan aktivasi ke email pengguna.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Administrator mengubah data atau peran pengguna, atau menonaktifkan akun.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Data pengguna tersimpan dan tercatat pada log audit.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Sistem menolak email yang telah terdaftar.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Akun dinonaktifkan, bukan dihapus, agar riwayat tanda tangan tetap utuh.</td>
</tr>
</tbody>
</table>

### 3.2.13 Kelola Pengaturan dan Glosarium

<table>
<colgroup>
<col style="width: 24%" />
<col style="width: 75%" />
</colgroup>
<tbody>
<tr class="odd">
<td><strong>ID Use Case</strong></td>
<td>UC-13</td>
</tr>
<tr class="even">
<td><strong>Aktor</strong></td>
<td>Administrator</td>
</tr>
<tr class="odd">
<td><strong>Kebutuhan Terkait</strong></td>
<td>KF-13, KF-20</td>
</tr>
<tr class="even">
<td><strong>Pemicu</strong></td>
<td>Administrator membuka menu Pengaturan.</td>
</tr>
<tr class="odd">
<td><strong>Prasyarat</strong></td>
<td>Administrator telah masuk ke sistem.</td>
</tr>
<tr class="even">
<td><strong>Alur Utama</strong></td>
<td><ol type="1">
<li><p>Administrator mengubah nama instansi, alamat, logo, dan kop.</p></li>
</ol>
<ol type="1">
<li><p>Administrator mengatur penanda tangan bawaan.</p></li>
</ol>
<ol type="1">
<li><p>Administrator mengelola daftar glosarium.</p></li>
</ol>
<ol type="1">
<li><p>Sistem menyimpan dan menampilkan pratinjau templat.</p></li>
</ol></td>
</tr>
<tr class="odd">
<td><strong>Alur Alternatif</strong></td>
<td>Administrator dapat mengimpor glosarium dari berkas CSV.</td>
</tr>
<tr class="even">
<td><strong>Pascakondisi</strong></td>
<td>Pengaturan berlaku untuk notula yang diterbitkan berikutnya.</td>
</tr>
<tr class="odd">
<td><strong>Alur Pengecualian</strong></td>
<td>Sistem menolak logo dengan format atau ukuran yang tidak didukung.</td>
</tr>
<tr class="even">
<td><strong>Keterangan</strong></td>
<td>Perubahan pengaturan tidak memengaruhi dokumen berstatus Final.</td>
</tr>
</tbody>
</table>

## 3.3 Kebutuhan Non-Fungsional Rinci

### 3.3.1 Struktur Logis Data

Struktur logis data ditunjukkan pada Gambar 5 menggunakan notasi crow's foot. Uraian setiap entitas disajikan setelahnya.

<img src="gambar/image18.png" style="width:6.25in;height:6.98958in" alt="uml2/gambar5_struktur_logis_data.png uml2/gambar5_struktur_logis_data.png" />

**Gambar 5. Struktur Logis Data SINORA**

**Entitas pengguna**

| **Item Data** | **Tipe**       | **Deskripsi**                               | **Keterangan**                |
|---------------|----------------|---------------------------------------------|-------------------------------|
| id            | Bilangan bulat | Identitas unik pengguna                     | Kunci utama                   |
| nama          | Teks           | Nama lengkap                                |                               |
| nip           | Teks           | Nomor induk pegawai                         | Opsional                      |
| jabatan       | Teks           | Jabatan pengguna                            | Ditampilkan pada tanda tangan |
| email         | Teks           | Alamat email                                | Unik                          |
| peran         | Enumerasi      | Notulis, Pimpinan Rapat, atau Administrator |                               |
| status_aktif  | Boolean        | Status akun                                 |                               |

**Entitas rapat**

| **Item Data**                 | **Tipe**       | **Deskripsi**        | **Keterangan**                     |
|-------------------------------|----------------|----------------------|------------------------------------|
| id                            | Bilangan bulat | Identitas unik rapat | Kunci utama                        |
| judul_acara                   | Teks           | Nama acara rapat     |                                    |
| tanggal                       | Tanggal        | Tanggal pelaksanaan  |                                    |
| waktu*mulai, waktu*selesai    | Waktu          | Waktu pelaksanaan    | Waktu selesai opsional             |
| tempat                        | Teks           | Lokasi rapat         |                                    |
| agenda                        | Teks           | Agenda rapat         | Opsional; jangkar segmentasi topik |
| pimpinan*rapat*id, notulis_id | Kunci asing    | Entitas pengguna     |                                    |
| status                        | Enumerasi      | Status siklus hidup  | Sesuai Gambar 3                    |

**Entitas rekaman**

| **Item Data** | **Tipe**       | **Deskripsi**                    | **Keterangan**             |
|---------------|----------------|----------------------------------|----------------------------|
| id            | Bilangan bulat | Identitas unik rekaman           | Kunci utama                |
| rapat_id      | Kunci asing    | Entitas rapat                    |                            |
| id_unggahan_ai | Teks          | Identitas unggahan di Layanan AI | Berkas audio disimpan di Layanan AI (revisi 0.4) |
| durasi_detik  | Bilangan bulat | Durasi rekaman                   |                            |
| sumber        | Enumerasi      | Perekaman langsung atau unggahan |                            |
| status_unggah | Enumerasi      | Status penerimaan bagian audio   |                            |

**Entitas pembicara**

| **Item Data**   | **Tipe**       | **Deskripsi**            | **Keterangan**                 |
|-----------------|----------------|--------------------------|--------------------------------|
| id              | Bilangan bulat | Identitas unik pembicara | Kunci utama                    |
| rapat_id        | Kunci asing    | Entitas rapat            |                                |
| label_diarisasi | Teks           | Label hasil diarisasi    | Contoh: Pembicara 1            |
| nama, jabatan   | Teks           | Identitas hasil pemetaan | Kosong apabila belum dipetakan |

**Entitas segmen_transkrip**

| **Item Data**        | **Tipe**       | **Deskripsi**            | **Keterangan** |
|----------------------|----------------|--------------------------|----------------|
| id                   | Bilangan bulat | Identitas unik segmen    | Kunci utama    |
| rekaman_id           | Kunci asing    | Entitas rekaman          |                |
| pembicara_id         | Kunci asing    | Entitas pembicara        | Dapat kosong   |
| mulai*ms, selesai*ms | Bilangan bulat | Posisi waktu dalam audio | Milidetik      |
| teks_asli            | Teks           | Hasil transkripsi asli   |                |
| teks_bersih          | Teks           | Hasil pembersihan        |                |

**Entitas notula**

| **Item Data**   | **Tipe**       | **Deskripsi**                           | **Keterangan**               |
|-----------------|----------------|-----------------------------------------|------------------------------|
| id              | Bilangan bulat | Identitas unik versi notula             | Kunci utama                  |
| rapat_id        | Kunci asing    | Entitas rapat                           |                              |
| versi           | Bilangan bulat | Nomor versi                             | Bertambah setiap penyimpanan |
| status          | Enumerasi      | Draf, Menunggu Tanda Tangan, atau Final |                              |
| dibuat_oleh     | Kunci asing    | Entitas pengguna                        | Kosong apabila dibuat sistem |
| diperbarui_pada | Stempel waktu  | Waktu perubahan terakhir                |                              |

**Entitas butir_notula**

| **Item Data**     | **Tipe**       | **Deskripsi**                                         | **Keterangan**                      |
|-------------------|----------------|-------------------------------------------------------|-------------------------------------|
| id                | Bilangan bulat | Identitas unik butir                                  | Kunci utama                         |
| notula_id         | Kunci asing    | Entitas notula                                        |                                     |
| bagian            | Enumerasi      | Pembukaan, pokok pembahasan, kesimpulan, atau penutup |                                     |
| topik             | Teks           | Judul topik tempat butir dikelompokkan                | Dari agenda atau hasil deteksi      |
| urutan            | Bilangan bulat | Urutan tampil                                         |                                     |
| isi               | Teks           | Isi butir                                             |                                     |
| sumber*segmen*ids | JSON           | Daftar segmen transkrip sumber                        | Dasar grounding                     |
| ditandai          | Boolean        | Butir tanpa sumber valid                              | Harus dikonfirmasi sebelum diajukan |

**Entitas tindak_lanjut**

| **Item Data**    | **Tipe**       | **Deskripsi**                | **Keterangan** |
|------------------|----------------|------------------------------|----------------|
| id               | Bilangan bulat | Identitas unik               | Kunci utama    |
| notula_id        | Kunci asing    | Entitas notula               |                |
| uraian           | Teks           | Uraian tindak lanjut         |                |
| penanggung_jawab | Teks           | Pihak yang bertanggung jawab | Opsional       |
| tenggat          | Tanggal        | Batas waktu                  | Opsional       |

**Entitas tanda_tangan**

| **Item Data**     | **Tipe**       | **Deskripsi**                     | **Keterangan** |
|-------------------|----------------|-----------------------------------|----------------|
| id                | Bilangan bulat | Identitas unik                    | Kunci utama    |
| notula_id         | Kunci asing    | Versi notula yang ditandatangani  |                |
| penanda*tangan*id | Kunci asing    | Entitas pengguna                  |                |
| peran             | Enumerasi      | Notulis atau Pimpinan Rapat       |                |
| gambar_ttd        | Teks           | Lokasi berkas gambar tanda tangan |                |
| waktu             | Stempel waktu  | Waktu penandatanganan             |                |

**Entitas dokumen_final**

| **Item Data**    | **Tipe**       | **Deskripsi**      | **Keterangan**               |
|------------------|----------------|--------------------|------------------------------|
| id               | Bilangan bulat | Identitas unik     | Kunci utama                  |
| notula_id        | Kunci asing    | Entitas notula     | Satu dokumen per versi final |
| path_pdf         | Teks           | Lokasi berkas PDF  |                              |
| hash_sha256      | Teks (64)      | Nilai hash dokumen | Dasar verifikasi keaslian    |
| kode_verifikasi  | Teks           | Kode acak pada QR  | Unik                         |
| diterbitkan_pada | Stempel waktu  | Waktu penerbitan   |                              |

**Entitas glosarium dan log_audit**

| **Item Data**         | **Tipe**      | **Deskripsi**                 | **Keterangan**            |
|-----------------------|---------------|-------------------------------|---------------------------|
| glosarium.istilah     | Teks          | Istilah, singkatan, atau nama | Contoh: Brida, SIGAP, OPD |
| glosarium.keterangan  | Teks          | Penjelasan istilah            |                           |
| log*audit.pengguna*id | Kunci asing   | Entitas pengguna              |                           |
| log_audit.aksi, objek | Teks          | Aktivitas dan objek terdampak |                           |
| log_audit.waktu       | Stempel waktu | Waktu aktivitas               | Tidak dapat diubah        |

### 3.3.2 Keamanan dan Privasi Data

**Tabel 13. Kebutuhan Keamanan dan Privasi Data**

| **ID** | **Kebutuhan**                                                                                                                             | **Verifikasi** |
|--------|-------------------------------------------------------------------------------------------------------------------------------------------|----------------|
| KNF-01 | Sistem harus memproses audio, transkrip, dan notula hanya pada server yang dikendalikan mitra atau tim.                                   | I              |
| KNF-02 | Sistem harus menyimpan kata sandi dalam bentuk hash menggunakan algoritma bcrypt atau Argon2.                                             | I              |
| KNF-03 | Sistem harus membatasi akses Notulis hanya pada rapat yang menjadi tanggung jawabnya, kecuali diberi akses oleh Administrator.            | U              |
| KNF-04 | Sistem harus menyediakan berkas audio dan PDF hanya melalui URL bertanda tangan dengan masa berlaku paling lama 15 menit.                 | U              |
| KNF-05 | Sistem harus mengakhiri sesi pengguna yang tidak aktif selama 30 menit.                                                                   | U              |
| KNF-06 | Sistem harus menolak setiap perubahan pada notula berstatus Final.                                                                        | U              |
| KNF-07 | Sistem harus memungkinkan Administrator mengatur masa simpan berkas audio, termasuk penghapusan otomatis setelah notula berstatus Final.  | D              |
| KNF-08 | Sistem harus mencatat aktivitas masuk, perubahan notula, penandatanganan, penerbitan, pengelolaan pengguna, dan akses API pada log audit. | U              |
| KNF-09 | Sistem harus memungkinkan pencabutan token API dan membatasi laju permintaan paling banyak 60 permintaan per menit per token.             | U              |
| KNF-10 | Sistem harus menampilkan pemberitahuan perekaman sebelum perekaman dimulai.                                                               | D              |

### 3.3.3 Kinerja

**Tabel 14. Kebutuhan Kinerja**

| **ID** | **Kebutuhan**                                                                                                                       | **Verifikasi** |
|--------|-------------------------------------------------------------------------------------------------------------------------------------|----------------|
| KNF-11 | Sistem harus memuat 95% halaman aplikasi dalam waktu paling lama 2 detik pada jaringan lokal.                                       | U              |
| KNF-12 | Sistem harus menampilkan transkrip sementara dengan jeda paling lama 10 detik dari ucapan.                                          | U              |
| KNF-13 | Sistem harus menyelesaikan pemrosesan rekaman berdurasi 60 menit dalam waktu paling lama 20 menit pada perangkat acuan (BT-03).     | U              |
| KNF-14 | Sistem harus mampu memproses rekaman berdurasi hingga 4 jam.                                                                        | U              |
| KNF-15 | Sistem harus melayani paling sedikit 10 pengguna aktif bersamaan tanpa melanggar KNF-11 saat pemrosesan berjalan di latar belakang. | U              |

### 3.3.4 Keandalan

**Tabel 15. Kebutuhan Keandalan**

| **ID** | **Kebutuhan**                                                                                                                            | **Verifikasi** |
|--------|------------------------------------------------------------------------------------------------------------------------------------------|----------------|
| KNF-16 | Sistem harus mempertahankan seluruh audio yang direkam selama gangguan koneksi hingga 10 menit dan mengirimkannya setelah koneksi pulih. | U              |
| KNF-17 | Sistem harus menyimpan draf notula secara otomatis paling lama setiap 60 detik selama penyuntingan.                                      | U              |
| KNF-18 | Sistem harus dicadangkan setiap hari dengan prosedur pemulihan yang terdokumentasi.                                                      | I              |

### 3.3.5 Kualitas Keluaran Kecerdasan Buatan

Kualitas keluaran diukur pada data uji yang dilengkapi acuan. Selama rekaman rapat mitra belum tersedia, data uji terdiri atas rekaman pertemuan tim dengan mitra, rekaman rapat terbuka DPR RI yang dipasangkan dengan laporan singkat resmi sebagai acuan kesimpulan, simulasi rapat luring oleh tim dengan skenario dan notula acuan yang disusun terlebih dahulu, serta rapat di lingkungan kampus dengan izin peserta. Beberapa model kandidat dibandingkan dengan metrik berikut sebelum model akhir ditetapkan. Evaluasi dilakukan dalam dua kondisi, yaitu dengan dan tanpa agenda, untuk memastikan kualitas notula tidak bergantung pada ketersediaan agenda. Angka target merupakan target awal dan dapat disesuaikan setelah uji kelayakan dengan persetujuan mitra.

**Tabel 16. Kebutuhan Kualitas Keluaran Kecerdasan Buatan**

| **ID** | **Kebutuhan**                                                                                                                                                       | **Verifikasi** |
|--------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------|----------------|
| KNF-19 | Transkripsi harus mencapai WER paling tinggi 20% pada data uji rapat luring.                                                                                        | A              |
| KNF-20 | Draf notula harus mencakup paling sedikit 80% keputusan dan tindak lanjut yang terdapat pada notula acuan, baik pada rapat dengan agenda maupun tanpa agenda.       | A              |
| KNF-21 | Seluruh butir pada dokumen Final harus memiliki rujukan sumber yang valid atau telah dikonfirmasi Notulis.                                                          | U              |
| KNF-22 | Draf notula harus memperoleh skor rata-rata paling rendah 4 dari 5 pada penilaian ketepatan isi, kelengkapan, dan kebakuan bahasa oleh paling sedikit tiga penilai. | A              |

### 3.3.6 Kegunaan

**Tabel 17. Kebutuhan Kegunaan**

| **ID** | **Kebutuhan**                                                                                                                                   | **Verifikasi** |
|--------|-------------------------------------------------------------------------------------------------------------------------------------------------|----------------|
| KNF-23 | Seluruh antarmuka dan pesan sistem harus menggunakan bahasa Indonesia.                                                                          | I              |
| KNF-24 | Paling sedikit 80% peserta uji kegunaan harus mampu menyelesaikan satu notula hingga terbit tanpa pendampingan setelah membaca panduan singkat. | U              |
| KNF-25 | Notulis harus dapat memulai perekaman dari dasbor dalam paling banyak tiga langkah setelah data rapat dibuat.                                   | D              |

### 3.3.7 Pemeliharaan dan Portabilitas

**Tabel 18. Kebutuhan Pemeliharaan dan Portabilitas**

| **ID** | **Kebutuhan**                                                                                               | **Verifikasi** |
|--------|-------------------------------------------------------------------------------------------------------------|----------------|
| KNF-26 | Sistem harus dapat dipasang pada server baru menggunakan Docker Compose dengan mengikuti panduan instalasi. | D              |
| KNF-27 | Model kecerdasan buatan harus dapat diganti melalui berkas konfigurasi tanpa mengubah kode program.         | D              |
| KNF-28 | Kode sumber harus lolos pemeriksaan standar PSR-12 untuk PHP dan PEP 8 untuk Python.                        | I              |
| KNF-29 | Sistem harus dilengkapi dokumentasi teknis, dokumentasi API, panduan pengguna, dan video tutorial.          | I              |

# 4. Jadwal Pelaksanaan

Jadwal berikut disusun mulai 18 September 2026 dan akan disesuaikan dengan linimasa mata kuliah serta ketetapan dosen pengampu mengenai tanggal presentasi dan Expo.

**Tabel 19. Jadwal Pelaksanaan**

<table>
<colgroup>
<col style="width: 11%" />
<col style="width: 22%" />
<col style="width: 42%" />
<col style="width: 24%" />
</colgroup>
<thead>
<tr class="header">
<th><strong>Pekan</strong></th>
<th><strong>Tanggal</strong></th>
<th><strong>Kegiatan</strong></th>
<th><strong>Luaran</strong></th>
</tr>
</thead>
<tbody>
<tr class="odd">
<td>1</td>
<td>18 s.d. 24 September 2026</td>
<td><ul>
<li><p>Presentasi rancangan proyek (18 September)</p></li>
<li><p>Penyusunan draf SRS</p></li>
<li><p>Pengumpulan data uji awal</p></li>
</ul></td>
<td>Draf SRS, bahan presentasi</td>
</tr>
<tr class="even">
<td>2</td>
<td>25 September s.d. 1 Oktober 2026</td>
<td><ul>
<li><p>Presentasi dan finalisasi SRS (25 September)</p></li>
<li><p>Rancangan templat notula untuk divalidasi mitra</p></li>
<li><p>Penyusunan skenario simulasi rapat</p></li>
</ul></td>
<td>SRS final, rancangan templat</td>
</tr>
<tr class="odd">
<td>3 s.d. 4</td>
<td>2 s.d. 15 Oktober 2026</td>
<td><ul>
<li><p>Uji kelayakan dan pembandingan model pada perangkat acuan</p></li>
<li><p>Penyusunan SDD</p></li>
</ul></td>
<td>Laporan pembandingan model, SDD</td>
</tr>
<tr class="even">
<td>5 s.d. 8</td>
<td>16 Oktober s.d. 12 November 2026</td>
<td><ul>
<li><p>Pengembangan MVP: KF-01 s.d. KF-03, KF-06, KF-07, KF-10, KF-12, KF-14, KF-15, KF-19, KF-24 (revisi 0.4)</p></li>
<li><p>Gladi uji mitra dengan rekaman 60 menit</p></li>
<li><p>Demonstrasi MVP kepada mitra</p></li>
</ul></td>
<td>MVP, umpan balik mitra</td>
</tr>
<tr class="odd">
<td>9 s.d. 11</td>
<td>13 November s.d. 3 Desember 2026</td>
<td><ul>
<li><p>Pengembangan KF-04, KF-05, KF-08, KF-09, KF-11, KF-13, KF-16, KF-20 s.d. KF-23</p></li>
</ul></td>
<td>Sistem fitur lengkap</td>
</tr>
<tr class="even">
<td>12 s.d. 13</td>
<td>4 s.d. 17 Desember 2026</td>
<td><ul>
<li><p>Pengembangan KF-17 (KF-18 ditunda)</p></li>
<li><p>Uji mitra dengan rekaman contoh</p></li>
<li><p>Pengujian unit, integrasi, dan penerimaan pengguna bersama mitra</p></li>
<li><p>Evaluasi KNF-19 s.d. KNF-22</p></li>
<li><p>Kontainerisasi</p></li>
</ul></td>
<td>Laporan pengujian dan evaluasi</td>
</tr>
<tr class="odd">
<td>14</td>
<td>18 s.d. 24 Desember 2026</td>
<td><ul>
<li><p>Dokumentasi teknis, panduan pengguna, video tutorial</p></li>
<li><p>Persiapan Expo</p></li>
</ul></td>
<td>Paket serah terima</td>
</tr>
</tbody>
</table>

#  Lampiran A. Matriks Keterlacakan Kebutuhan

Matriks berikut menelusuri setiap kebutuhan mitra (KM) yang disampaikan pada pertemuan September 2026 ke kebutuhan sistem yang memenuhinya.

**Tabel 20. Matriks Keterlacakan Kebutuhan Mitra**

| **ID** | **Kebutuhan Mitra**                                                    | **Kebutuhan Sistem Terkait**             |
|--------|------------------------------------------------------------------------|------------------------------------------|
| KM-01  | Notula disusun otomatis dari rekaman rapat yang umumnya luring.        | KF-04, KF-06, KF-07, UC-03, UC-04, UC-05 |
| KM-02  | Sistem memilah poin penting dari pembicaraan rapat yang melebar.       | KF-10, KF-11, KF-22, KNF-20, KNF-22      |
| KM-03  | Tersedia formulir tanggal, waktu, tempat, dan acara sebelum perekaman. | KF-03, UC-02                             |
| KM-04  | Transkrip dapat dilihat selama rapat berlangsung.                      | KF-05, KNF-12                            |
| KM-05  | Notula ditandatangani secara digital karena kantor telah paperless.    | KF-14, UC-08                             |
| KM-06  | Keluaran berupa satu dokumen PDF notula.                               | KF-15, KA-08, UC-09                      |
| KM-07  | Keluaran dapat diintegrasikan ke sistem milik mitra (saat ini lewat salin teks). | KF-17, KF-24, KA-10, KA-11, UC-11        |
| KM-08  | Data rapat pemerintah tidak dikirim ke layanan cloud pihak ketiga.     | BT-02, KNF-01                            |
| KM-09  | Sistem mengenali siapa yang berbicara.                                 | KF-08, KF-09, UC-06                      |
| KM-10  | Sistem berkelanjutan, terdokumentasi, dan aman.                        | KNF-02 s.d. KNF-09, KNF-26 s.d. KNF-29   |
| KM-11  | Sistem selaras dengan SIGAP yang berbasis Laravel.                     | BT-01, KA-07                             |

Setiap kebutuhan fungsional juga ditelusuri ke use case melalui kolom Use Case pada Tabel 12, dan setiap use case ditelusuri kembali ke kebutuhan melalui baris Kebutuhan Terkait pada Bagian 3.2.

# Lampiran B. Isu Terbuka

**Tabel 21. Isu Terbuka**

| **ID** | **Isu**                                                 | **Dampak terhadap Kebutuhan** |
|--------|---------------------------------------------------------|-------------------------------|
| IS-01  | Ketersediaan server dan GPU di Brida                    | BT-03, BT-04, KA-04, KNF-13   |
| IS-02  | Templat, kop, dan format notula yang dikehendaki        | KF-15, UC-09                  |
| IS-03  | Versi Laravel dan jenis basis data SIGAP                | BT-01, KA-07                  |
| IS-04  | Susunan penanda tangan standar                          | KF-14, UC-08                  |
| IS-05  | Kebijakan masa simpan audio rapat                       | KNF-07                        |
| IS-06  | Izin perekaman rapat Brida untuk data uji               | KNF-19 s.d. KNF-22            |
| IS-07  | Mekanisme autentikasi integrasi dengan SIGAP            | KF-17, KA-10                  |
| IS-08  | Perlakuan terhadap rapat tertutup atau bersifat rahasia | KNF-03, KNF-07                |
| IS-09  | Versi PHP, ekstensi, batas unggah, dan dukungan cron pada shared hosting Brida | ADR-003, KNF-26 |
| IS-10  | Lokasi Layanan AI di produksi (server GPU mitra atau sewa dengan pusat data Indonesia) | ADR-003, BT-04, KA-04 |
| IS-11  | Judul bagian di PDF: "Pelaksana Kegiatan" (seperti PDF SIGAP) atau "Pelaksanaan Kegiatan" | KF-15 |
| IS-12  | Format dan durasi rekaman contoh yang dipakai mitra untuk pengujian | KF-06, KNF-13, KNF-14 |
| IS-13  | Stack frontend SIGAP dan versi Laravel-nya | BT-01, KF-17 |
| IS-14  | Kesediaan mitra melakukan uji tempel saat gladi dan format teks yang paling pas untuk kolom SIGAP (nomor "1." dengan baris baru, atau paragraf tanpa nomor) | KF-24 |
