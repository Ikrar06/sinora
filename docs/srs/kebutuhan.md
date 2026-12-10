# Indeks Kebutuhan SINORA (ringkas)

> Ringkasan dari `SRS_SINORA_v0.4.md` (dengan catatan **revisi 0.4 berdasarkan rapat mitra 2**, 25 September 2026) untuk rujukan cepat. Jika berbeda, SRS yang berlaku. Kolom **Pemilik** mengikuti pembagian peran di `docs/roles/`.
>
> **Revisi 0.4:** KF-03, KF-04, KF-10, KF-13, KF-14, dan KF-17 dirumuskan ulang; KF-18 dihapus dari rencana (pengembangan lanjutan); KF-24 baru; prioritas disusun ulang; isu terbuka IS-09 s.d. IS-14. Rujukan: `docs/mitra/2026-09-25_rapat-mitra-2.md`, ADR-002, ADR-003, kontrak 2.0. Berkas resmi: `SRS_SINORA_v0.4_draf.docx`.

Prioritas: Wajib = MVP (Pekan 8), Tinggi = rilis akhir, Sedang = bila waktu cukup. Verifikasi: I Inspeksi, A Analisis, D Demonstrasi, U Uji. Sumber: M mitra, T tim, R regulasi.

## Kebutuhan Fungsional (KF)

| ID | Pernyataan | Prioritas | Verif. | Sumber | Use Case | Pemilik |
|---|---|---|---|---|---|---|
| KF-01 | Sistem harus mengautentikasi pengguna menggunakan email dan kata sandi sebelum memberikan akses ke fitur internal. | Wajib | U | T | UC-01 | A |
| KF-02 | Sistem harus membatasi akses fitur berdasarkan peran pengguna (Notulis, Pimpinan Rapat, Administrator). | Wajib | U | T | UC-01 | A |
| KF-03 | Sistem harus memungkinkan Notulis membuat dan mengubah data rapat yang memuat acara, tanggal, waktu, tempat, pimpinan rapat, dan keterangan ringkas peserta, dengan agenda sebagai isian opsional. | Wajib | D | M | UC-02 | A |
| KF-04 | Sistem harus merekam audio rapat melalui peramban dan mengirimkannya ke Layanan AI secara bertahap selama perekaman berlangsung, dalam bagian berukuran paling besar 8 MiB yang dapat dikirim ulang setelah gangguan koneksi. | Tinggi | U | M | UC-03 | A |
| KF-05 | Sistem harus menampilkan transkrip sementara selama perekaman berlangsung. | Sedang | D | M | UC-03 | A (UI) + B (server) |
| KF-06 | Sistem harus menerima unggahan berkas rekaman berformat MP3, M4A, WAV, OGG, WEBM, dan MP4. | Wajib | U | T | UC-04 | A |
| KF-07 | Sistem harus mentranskripsi audio berbahasa Indonesia menjadi segmen teks bercap waktu. | Wajib | U | M | UC-05 | B |
| KF-08 | Sistem harus memberi label pembicara pada setiap segmen transkrip melalui diarisasi. | Tinggi | U | M | UC-05 | B |
| KF-09 | Sistem harus memungkinkan Notulis memetakan setiap label pembicara ke nama dan jabatan. | Tinggi | D | T | UC-06 | A |
| KF-10 | Sistem harus menyusun draf jalannya rapat berupa paragraf bernomor yang kronologis (pembukaan oleh pimpinan, pemaparan dan pembahasan, tanya jawab, kesepakatan tindak lanjut, penutupan) beserta rincian terstruktur berupa pokok pembahasan, keputusan, dan tindak lanjut. | Wajib | A | M | UC-05 | B |
| KF-11 | Sistem harus menautkan setiap butir draf notula ke paling sedikit satu segmen transkrip sumber, atau menandai butir tersebut apabila sumber tidak ditemukan. | Tinggi | U | T | UC-05, UC-07 | B (validasi) + A (tampilan) |
| KF-12 | Sistem harus memungkinkan Notulis menyunting draf notula dan menyimpan setiap perubahan sebagai versi baru. | Wajib | D | T | UC-07 | A |
| KF-13 | Sistem harus menggunakan glosarium istilah untuk mengoreksi penulisan istilah pada transkrip hasil transkripsi, tanpa menambah informasi baru. | Sedang | A | T | UC-05, UC-13 | B (pakai) + C (kelola) |
| KF-14 | Sistem harus merekam tanda tangan digital melalui kanvas beserta identitas penanda tangan dan waktu penandatanganan, dengan Notulis sebagai penanda tangan bawaan dan Pimpinan Rapat sebagai penanda tangan opsional. | Wajib | D | M | UC-08 | A |
| KF-15 | Sistem harus menerbitkan notula final dalam format PDF sesuai templat notula yang disetujui mitra. | Wajib | I | M | UC-09 | A (render) + C (templat) |
| KF-16 | Sistem harus menyematkan kode QR pada PDF yang mengarah ke halaman verifikasi keaslian dokumen. | Sedang | D | T | UC-09, UC-10 | A (QR, hash) + C (halaman) |
| KF-17 | Sistem harus menyediakan API untuk sistem eksternal: daftar rapat (dengan saringan dan sinkronisasi berkala `diperbarui_sejak`), detail rapat, notula (metadata, jalannya rapat sebagai teks bernomor dan larik, rincian, versi terbit), unduh PDF bertanda tangan, pembuatan rapat berstatus Dijadwalkan, serta pengubahan dan penghapusan rapat yang masih Dijadwalkan dan belum direkam, dengan kemampuan token terpisah, dan cek token. *(Revisi 0.5, ADR-005.)* | Sedang | U | M | UC-11 | A |
| KF-18 | *(Dihapus dari rencana revisi 0.4; dicatat sebagai pengembangan lanjutan.)* Sistem mengirim webhook ke Sistem Eksternal ketika notula berstatus Final. | - | U | M | UC-09, UC-11 | A |
| KF-19 | Sistem harus memungkinkan Administrator menambah, mengubah, dan menonaktifkan akun pengguna. | Wajib | D | T | UC-12 | C |
| KF-20 | Sistem harus memungkinkan Administrator mengatur kop, logo, nama instansi, dan penanda tangan bawaan. | Sedang | D | T | UC-13 | C |
| KF-21 | Sistem harus memungkinkan pemrosesan ulang rekaman yang gagal diproses mulai dari tahap terakhir yang berhasil. | Tinggi | U | T | UC-05 | B (retry) + A (tombol) |
| KF-22 | Sistem harus menyusun kerangka topik rapat secara otomatis dari isi transkrip apabila agenda tidak diisi. | Tinggi | A | T | UC-05 | B |
| KF-23 | Sistem harus memungkinkan Notulis mengubah nama, menggabungkan, dan memisahkan topik hasil deteksi. | Tinggi | D | T | UC-07 | A |
| KF-24 | Sistem harus menyediakan tombol untuk menyalin teks jalannya rapat sebagai daftar bernomor polos yang siap ditempel ke kolom Catatan Notulensi / Jalannya Rapat di SIGAP. | Wajib | D | M | UC-07 | A |

## Kebutuhan Non-Fungsional (KNF)

| ID | Pernyataan | Verif. | Pemilik |
|---|---|---|---|
| KNF-01 | Sistem harus memproses audio, transkrip, dan notula hanya pada server yang dikendalikan mitra atau tim. | I | B |
| KNF-02 | Sistem harus menyimpan kata sandi dalam bentuk hash menggunakan algoritma bcrypt atau Argon2. | I | A |
| KNF-03 | Sistem harus membatasi akses Notulis hanya pada rapat yang menjadi tanggung jawabnya, kecuali diberi akses oleh Administrator. | U | A |
| KNF-04 | Sistem harus menyediakan berkas audio dan PDF hanya melalui URL bertanda tangan dengan masa berlaku paling lama 15 menit. | U | A |
| KNF-05 | Sistem harus mengakhiri sesi pengguna yang tidak aktif selama 30 menit. | U | A |
| KNF-06 | Sistem harus menolak setiap perubahan pada notula berstatus Final. | U | A |
| KNF-07 | Sistem harus memungkinkan Administrator mengatur masa simpan berkas audio, termasuk penghapusan otomatis setelah notula berstatus Final. | D | C |
| KNF-08 | Sistem harus mencatat aktivitas masuk, perubahan notula, penandatanganan, penerbitan, pengelolaan pengguna, dan akses API pada log audit. | U | A + C |
| KNF-09 | Sistem harus memungkinkan pencabutan token API dan membatasi laju permintaan paling banyak 60 permintaan per menit per token. | U | A + C |
| KNF-10 | Sistem harus menampilkan pemberitahuan perekaman sebelum perekaman dimulai. | D | A |
| KNF-11 | Sistem harus memuat 95% halaman aplikasi dalam waktu paling lama 2 detik pada jaringan lokal. | U | A (ukur: C) |
| KNF-12 | Sistem harus menampilkan transkrip sementara dengan jeda paling lama 10 detik dari ucapan. | U | B + A |
| KNF-13 | Sistem harus menyelesaikan pemrosesan rekaman berdurasi 60 menit dalam waktu paling lama 20 menit pada perangkat acuan (BT-03). | U | B (ukur: C) |
| KNF-14 | Sistem harus mampu memproses rekaman berdurasi hingga 4 jam. | U | B |
| KNF-15 | Sistem harus melayani paling sedikit 10 pengguna aktif bersamaan tanpa melanggar KNF-11 saat pemrosesan berjalan di latar belakang. | U | A (ukur: C) |
| KNF-16 | Sistem harus mempertahankan seluruh audio yang direkam selama gangguan koneksi hingga 10 menit dan mengirimkannya setelah koneksi pulih. | U | A |
| KNF-17 | Sistem harus menyimpan draf notula secara otomatis paling lama setiap 60 detik selama penyuntingan. | U | A |
| KNF-18 | Sistem harus dicadangkan setiap hari dengan prosedur pemulihan yang terdokumentasi. | I | C |
| KNF-19 | Transkripsi harus mencapai WER paling tinggi 20% pada data uji rapat luring. | A | B (ukur: C) |
| KNF-20 | Draf notula harus mencakup paling sedikit 80% keputusan dan tindak lanjut yang terdapat pada notula acuan, baik pada rapat dengan agenda maupun tanpa agenda. | A | B (ukur: C) |
| KNF-21 | Seluruh butir pada dokumen Final harus memiliki rujukan sumber yang valid atau telah dikonfirmasi Notulis. | U | B + A (ukur: C) |
| KNF-22 | Draf notula harus memperoleh skor rata-rata paling rendah 4 dari 5 pada penilaian ketepatan isi, kelengkapan, dan kebakuan bahasa oleh paling sedikit tiga penilai. | A | B (ukur: C) |
| KNF-23 | Seluruh antarmuka dan pesan sistem harus menggunakan bahasa Indonesia. | I | A + C |
| KNF-24 | Paling sedikit 80% peserta uji kegunaan harus mampu menyelesaikan satu notula hingga terbit tanpa pendampingan setelah membaca panduan singkat. | U | C |
| KNF-25 | Notulis harus dapat memulai perekaman dari dasbor dalam paling banyak tiga langkah setelah data rapat dibuat. | D | A (uji: C) |
| KNF-26 | Sistem harus dapat dipasang pada server baru menggunakan Docker Compose dengan mengikuti panduan instalasi. | D | C |
| KNF-27 | Model kecerdasan buatan harus dapat diganti melalui berkas konfigurasi tanpa mengubah kode program. | D | B |
| KNF-28 | Kode sumber harus lolos pemeriksaan standar PSR-12 untuk PHP dan PEP 8 untuk Python. | I | Semua (CI: C) |
| KNF-29 | Sistem harus dilengkapi dokumentasi teknis, dokumentasi API, panduan pengguna, dan video tutorial. | I | C (+ semua) |

## Antarmuka Eksternal (KA)

| ID | Pernyataan | Verif. |
|---|---|---|
| KA-01 | Antarmuka pengguna harus dapat diakses melalui dua versi terbaru Google Chrome, Microsoft Edge, dan Mozilla Firefox. | U |
| KA-02 | Antarmuka pengguna harus dapat digunakan tanpa pengguliran horizontal pada lebar layar paling kecil 768 piksel. | U |
| KA-03 | Editor notula harus menampilkan draf notula dan transkrip secara berdampingan beserta pemutar audio. | D |
| KA-04 | Layanan AI harus berjalan pada server dengan GPU NVIDIA berkapasitas VRAM paling sedikit 12 GB. | D |
| KA-05 | Fitur perekaman harus menggunakan mikrofon yang terdeteksi oleh peramban pada perangkat klien. | D |
| KA-06 | Aplikasi Web harus berkomunikasi dengan Layanan AI melalui antrean pekerjaan sehingga kegagalan Layanan AI tidak menghentikan Aplikasi Web. | U |
| KA-07 | Sistem harus menyimpan data pada basis data relasional yang didukung Laravel. | I |
| KA-08 | Dokumen PDF yang diterbitkan harus memuat teks yang dapat dicari dan disalin, bukan hanya gambar. | I |
| KA-09 | Seluruh komunikasi antara klien dan server harus menggunakan HTTPS dengan TLS versi 1.2 atau lebih baru. | I |
| KA-10 | API harus menggunakan format JSON dan autentikasi token. | U |
| KA-11 | Dokumentasi API harus disediakan dalam format OpenAPI 3. | I |

## Batasan (BT)

| ID | Batasan | Sumber |
|---|---|---|
| BT-01 | Aplikasi web harus dibangun menggunakan kerangka kerja Laravel agar selaras dengan SIGAP. | M |
| BT-02 | Pemrosesan transkripsi, diarisasi, dan penyusunan notula harus menggunakan model yang dijalankan secara mandiri, bukan layanan kecerdasan buatan pihak ketiga. | M |
| BT-03 | Sistem harus dapat dijalankan pada perangkat acuan dengan GPU NVIDIA RTX 3060 12 GB yang digunakan selama pengembangan dan Expo. | T |
| BT-04 | Apabila server mitra tidak tersedia dan digunakan server sewaan, pusat data harus berada di Indonesia. | R |
| BT-05 | Format notula harus mengacu pada pedoman tata naskah dinas pemerintah daerah. | R |
| BT-06 | Pengelolaan data pribadi harus memenuhi Undang-Undang Nomor 27 Tahun 2022. | R |
| BT-07 | Pengembangan harus diselesaikan dalam satu semester sesuai jadwal mata kuliah. | T |

## Asumsi (AS)

| ID | Asumsi |
|---|---|
| AS-01 | Rapat didominasi bahasa Indonesia ragam formal dengan sisipan dialek atau bahasa daerah dalam jumlah terbatas. |
| AS-02 | Tersedia perangkat perekam yang memadai di ruang rapat, disarankan mikrofon konferensi atau mikrofon eksternal omnidirectional. |
| AS-03 | Mitra bersedia memvalidasi rancangan templat notula karena belum tersedia templat baku. |
| AS-04 | Rincian teknis SIGAP belum diketahui; integrasi bergantung pada kesediaan mitra menggunakan API SINORA. |
| AS-05 | Rekaman rapat asli mitra belum tersedia; evaluasi awal menggunakan data pengganti sebagaimana Bagian 3.3.5. |

## Use Case

| ID | Nama | Aktor | Rincian di SRS |
|---|---|---|---|
| UC-01 | Masuk Sistem | Notulis, Pimpinan Rapat, Administrator | 3.2.1 |
| UC-02 | Buat Rapat | Notulis | 3.2.2 |
| UC-03 | Rekam Rapat | Notulis | 3.2.3 |
| UC-04 | Unggah Rekaman | Notulis | 3.2.4 |
| UC-05 | Proses Rekaman | Sistem (include dari UC-03, UC-04) | 3.2.5 |
| UC-06 | Petakan Pembicara | Notulis | 3.2.6 |
| UC-07 | Tinjau dan Sunting Draf Notula | Notulis | 3.2.7 |
| UC-08 | Tanda Tangani Notula | Notulis, Pimpinan Rapat | 3.2.8 |
| UC-09 | Terbitkan dan Unduh PDF | Notulis; Sistem Eksternal | 3.2.9 |
| UC-10 | Verifikasi Dokumen | Pemeriksa Dokumen | 3.2.10 |
| UC-11 | Ambil Notula via API | Sistem Eksternal (SIGAP) | 3.2.11 |
| UC-12 | Kelola Pengguna | Administrator | 3.2.12 |
| UC-13 | Kelola Pengaturan dan Glosarium | Administrator | 3.2.13 |

## Kebutuhan Mitra (KM) dan Isu Terbuka (IS)

| ID | Isi | Terkait |
|---|---|---|
| KM-01 | Notula disusun otomatis dari rekaman rapat yang umumnya luring. | KF-04, KF-06, KF-07, UC-03, UC-04, UC-05 |
| KM-02 | Sistem memilah poin penting dari pembicaraan rapat yang melebar. | KF-10, KF-11, KF-22, KNF-20, KNF-22 |
| KM-03 | Tersedia formulir tanggal, waktu, tempat, dan acara sebelum perekaman. | KF-03, UC-02 |
| KM-04 | Transkrip dapat dilihat selama rapat berlangsung. | KF-05, KNF-12 |
| KM-05 | Notula ditandatangani secara digital karena kantor telah paperless. | KF-14, UC-08 |
| KM-06 | Keluaran berupa satu dokumen PDF notula. | KF-15, KA-08, UC-09 |
| KM-07 | Keluaran dapat diintegrasikan ke sistem milik mitra (saat ini lewat salin teks; integrasi langsung oleh mitra kemudian). | KF-17, KF-24, KA-10, KA-11, UC-11 |
| KM-08 | Data rapat pemerintah tidak dikirim ke layanan cloud pihak ketiga. | BT-02, KNF-01 |
| KM-09 | Sistem mengenali siapa yang berbicara. | KF-08, KF-09, UC-06 |
| KM-10 | Sistem berkelanjutan, terdokumentasi, dan aman. | KNF-02 s.d. KNF-09, KNF-26 s.d. KNF-29 |
| KM-11 | Sistem selaras dengan SIGAP yang berbasis Laravel. | BT-01, KA-07 |
| IS-01 | Ketersediaan server dan GPU di Brida | BT-03, BT-04, KA-04, KNF-13 |
| IS-02 | Templat, kop, dan format notula yang dikehendaki | KF-15, UC-09 |
| IS-03 | Versi Laravel dan jenis basis data SIGAP | BT-01, KA-07 |
| IS-04 | Susunan penanda tangan standar | KF-14, UC-08 |
| IS-05 | Kebijakan masa simpan audio rapat | KNF-07 |
| IS-06 | Izin perekaman rapat Brida untuk data uji | KNF-19 s.d. KNF-22 |
| IS-07 | Mekanisme autentikasi integrasi dengan SIGAP | KF-17, KA-10 |
| IS-08 | Perlakuan terhadap rapat tertutup atau bersifat rahasia | KNF-03, KNF-07 |
| IS-09 | Versi PHP, ekstensi, batas unggah, dan dukungan cron pada shared hosting Brida | ADR-003, KNF-26 |
| IS-10 | Lokasi Layanan AI di produksi (server GPU mitra atau sewa dengan pusat data Indonesia) | ADR-003, BT-04, KA-04 |
| IS-11 | Judul bagian di PDF: "Pelaksana Kegiatan" (seperti PDF SIGAP) atau "Pelaksanaan Kegiatan" | KF-15 |
| IS-12 | Format dan durasi rekaman contoh yang dipakai mitra untuk pengujian | KF-06, KNF-13, KNF-14 |
| IS-13 | Stack frontend SIGAP dan versi Laravel-nya | BT-01, KF-17 |
| IS-14 | Kesediaan mitra melakukan uji tempel saat gladi dan format teks yang paling pas untuk kolom SIGAP (nomor "1." dengan baris baru, atau paragraf tanpa nomor) | KF-24 |
