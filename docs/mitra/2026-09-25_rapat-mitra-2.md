# Rapat Mitra 2 · 25 September 2026

- **Bentuk:** pertemuan daring (Google Meet), sekitar 12,5 menit, demonstrasi layar oleh mitra.
- **Peserta:** mitra (pegawai Brida Kota Makassar, pengelola SIGAP) sebagai penyaji; mahasiswa tim SINORA dan anggota kelas proyek sebagai pendengar.
- **Bahan:** rekaman dan transkrip mesin (pembicara tidak dipisah dengan andal), 13 tangkapan layar demonstrasi.
- **Tangkapan layar asli tersedia di Google Drive tim (tidak di-commit karena repo publik).** Transkrip juga tidak di-commit; dokumen ini memuat ringkasan dan kutipan pendek berstempel waktu `[mm:ss]` dari rekaman.

## 1. Ringkasan

Mitra memperlihatkan modul **SIGAP Notulensi**, bagian dari SIGAP (sistem informasi kantor Brida berbasis Laravel). Modul itu sudah menangani informasi rapat, surat pengantar/undangan, daftar hadir (ditarik dari SIGAP Daftar Hadir), dan dokumentasi foto (ditarik dari SIGAP Bukti Kinerja), lalu mengekspor semuanya menjadi satu PDF laporan notula. Satu-satunya bagian yang masih diketik manual adalah kolom **"B. Catatan Notulensi / Jalannya Rapat"**. Itulah lingkup SINORA.

**Undangan, daftar hadir, dan dokumentasi tetap ditangani SIGAP dan tidak dibangun di SINORA.** SINORA menghasilkan teks jalannya rapat (untuk ditempel ke SIGAP) dan PDF notula mandiri; tim tidak membutuhkan akses ke SIGAP.

Kutipan penting:

| Waktu | Kutipan | Makna bagi tim |
|---|---|---|
| [02:41] | "Nah ini bagian kalian kerja ini. Untuk sejauh ini saja, hanya ini, bagian ini." | Lingkup hanya kolom jalannya rapat |
| [02:41–03:16] | "...bagian poin-poinnya ini yang ini masih manual, diketik manual..." | Masalah yang diselesaikan |
| [04:41] | "Dari rekaman suara, tertranskrip jadi teks, dari teksnya itu diambil poin-poinnya." | Alur yang diharapkan |
| [04:41–05:24] | "Tidak usah integrasi langsung ke sini." | Integrasi SIGAP tidak diperlukan sekarang |
| [06:16] | "Rapat dibuka oleh pimpinan, terus langsung dibahas apa, apa isi pembahasannya, ... rapat ditutup." | Bentuk narasi kronologis |
| [07:58–08:32] | "Isinya sama kanvas untuk tanda tangan. Nah, jadi satu PDF begini saja." | PDF mandiri dengan tanda tangan kanvas |
| [08:32–09:05] | "...tinggal copy baru paste-in di sini." | Tombol salin teks siap tempel |
| [07:17–07:48] | "...kalau bisa itu Laravel mau kepakai supaya bisa ... saya integrasikan sendiri." | Mitra ingin mengintegrasikan sendiri nanti |
| [10:00–10:34] | "...itu biasa tidak support karena shared hosting..." | Server pemerintah berupa shared hosting |
| [10:37] | "Kalau bisa full Laravel..." | Web full Laravel |
| [11:11–11:51] | "...contoh rekaman suara rapat ... rekamannya di-testing pada saat itu..." | Penilaian dengan rekaman contoh dari mitra |

Mitra juga bertanya apakah AI memakai Gemini atau model sendiri [07:17–07:48]. Posisi tim tetap: semua model berjalan lokal di mesin yang dikendalikan tim atau mitra (KNF-01), tanpa layanan AI pihak ketiga.

## 2. Keputusan dan tindak lanjut

| No | Keputusan | Dampak |
|---|---|---|
| a | Lingkup SINORA hanya kolom jalannya rapat; SIGAP menangani info rapat, undangan, daftar hadir, dokumentasi, dan PDF gabungan | Fokus pada kualitas narasi |
| b | Keluaran berupa narasi bernomor kronologis: pembukaan oleh pimpinan, pemaparan dan pembahasan, tanya jawab, kesepakatan tindak lanjut, penutupan. Di PDF SIGAP judulnya "B. PELAKSANA KEGIATAN" | `narrative[]` di AiResult 2.0 (KF-10) |
| c | Tanpa integrasi SIGAP sekarang. Keluaran: tombol **Salin Teks** (daftar bernomor polos) dan **ekspor PDF mandiri** yang meniru halaman notula SIGAP | KF-24 baru; KF-15; KF-18 ditunda |
| d | Web full Laravel untuk shared hosting: tanpa Node, Chromium, ffmpeg, Redis, Docker, atau GPU di host web. Layanan AI di mesin GPU terpisah lewat HTTPS | ADR-003, kontrak 2.0 |
| e | Penilaian: mitra membawa rekaman contoh dan mengujinya langsung. Jalur kritis: unggah, proses cepat, kualitas narasi, sunting, salin, PDF | Gladi uji mitra di M3, uji mitra di M5 |
| f | Penanda tangan default hanya notulis; pimpinan opsional | KF-14 |
| g | Mitra ingin bisa mengintegrasikan sendiri ke SIGAP di kemudian hari | Prinsip "kode siap pindah", `docs/integrasi-sigap.md` |

Isu terbuka baru: IS-09 (spesifikasi shared hosting Brida), IS-10 (lokasi layanan AI di produksi), IS-11 (judul bagian "Pelaksana" atau "Pelaksanaan Kegiatan"), IS-12 (format dan durasi rekaman uji mitra), IS-13 (stack frontend dan versi Laravel SIGAP), IS-14 (kesediaan mitra melakukan uji tempel saat gladi dan format teks yang paling pas untuk kolom SIGAP: nomor "1." dengan baris baru, atau paragraf tanpa nomor). Lihat `docs/srs/kebutuhan.md`.

## 3. Formulir SIGAP Notulensi (deskripsi dari tangkapan layar)

### 3.1 Halaman daftar

- Judul "SIGAP NOTULENSI", subjudul "Penyusunan laporan rapat dinas: Undangan, Notula, Daftar Hadir, dan Dokumentasi." Tombol "+ Buat Notulensi".
- Empat kartu statistik: Total Notulensi, Tersinkron Presensi, Presensi Manual, Status Selesai.
- Tabel "Daftar Dokumen Notulensi" (keterangan "Standar 4 Lembar Gabungan") dengan kolom: Nama Rapat / Agenda (dengan "Dibuat oleh"), No. Undangan, Waktu & Tempat, Pimpinan & Notulis, Sumber Presensi (lencana "Sync SIGAP DH"), Status (lencana "DRAFT"), Aksi (Detail, Edit, Export PDF, Hapus).

### 3.2 Halaman buat/ubah ("Pencatatan Notulensi Rapat")

- Label "Form Notulensi Fleksibel · Edit data tanpa mengubah data asli SIGAP Daftar Hadir". Tombol: Batal, Simpan Draft Cepat, Simpan Dokumen.
- Kotak "Tarik Data dari SIGAP DAFTAR HADIR": "Kloning data daftar hadir ke notulensi ini. Judul, tempat, waktu, & peserta dapat diedit tanpa mengubah data aslinya." dengan dropdown "-- Pilih / Cari Kegiatan Hadir --".
- Empat tab: **1 Notulensi Rapat (Prioritas)**, 2 Surat Pengantar / Undangan, 3 Daftar Hadir (Format Resmi) dengan jumlah peserta, 4 Dokumentasi Foto dengan jumlah foto.

**Tab 1, bagian "A. Informasi Rapat / Acara Notulensi"** (catatan kecil: "*Bisa berbeda dari judul kegiatan asli"):

| Field SIGAP | Placeholder | Padanan SINORA |
|---|---|---|
| Nama Acara / Pembahasan Rapat * | "Contoh: Rapat Koordinasi Teknis Evaluasi Litbang Sesi 1" | `meetings.title` → `rapat.judul` |
| Hari & Tanggal Notulensi | "Contoh: Senin, 27 Juli 2026" | `meetings.date` → `rapat.hari_tanggal` |
| Waktu Pelaksanaan Notulensi | "Contoh: 09.00 WITA - Selesai" | `meetings.start_time` → `rapat.waktu` |
| Tempat / Ruangan Notulensi | "Contoh: Ruang Rapat BRIDA Kota Makassar" | `meetings.location` → `rapat.tempat` |
| Pimpinan Rapat | "Contoh: Kepala BRIDA Kota Makassar" | `meetings.chair_name` → `rapat.pimpinan` |
| Nama Notulis | terisi dari akun yang masuk | notulis rapat → `rapat.notulis` |
| Keterangan Ringkas Peserta | "Contoh: Seluruh Pejabat Struktural dan Tim Fungsional" | `meetings.participants_summary` → `rapat.peserta` |

**Tab 1, bagian "B. Catatan Notulensi / Jalannya Rapat"**: subjudul "Tulis poin bahasan, paparan bidang, arahan pimpinan, dan kesimpulan rapat.", lencana "Live Notes" di kanan, dan satu area teks besar dengan placeholder:

```
1. Pembukaan oleh Pimpinan Rapat...
2. Pemaparan realisasi program...
3. Sesi tanya jawab dan kendala teknis...
4. Kesepakatan tindak lanjut dan penutupan...
```

Area teks ini menerima teks polos bernomor, sehingga keluaran tombol Salin Teks SINORA (KF-24) harus berbentuk `1. ...`, `2. ...` tanpa format tambahan. Kecocokan format nomor dan baris baru diuji saat gladi M3: tim mengirim contoh teks hasil salin, mitra menempelkannya ke kolom ini di SIGAP dan mengirim balik PDF ekspornya (IS-14).

**Tab 2 (Surat Pengantar / Undangan):** Nomor Surat, Perihal Surat, Tanggal Surat, Tujuan Surat (Kepada Yth.), Isi Paragraf Pembuka Undangan, Nama Pimpinan Penandatangan, Jabatan Pimpinan, Pangkat / Golongan, NIP Pimpinan, unggah Scan Stempel & TTD Pimpinan.

**Tab 3 (Daftar Hadir):** catatan bahwa tata letak dan kop dicetak sama persis dengan templat PDF SIGAP Daftar Kegiatan; tabel presensi dengan kolom No, Nama Peserta, Instansi / Unit Kerja, Gender, No. HP, Email, Paraf / TTD, Aksi; tombol "+ Tambah Baris Peserta".

**Tab 4 (Dokumentasi Foto):** "A. Pilih dari SIGAP BUKTI KINERJA" (tombol cari dan pilih) dan "B. Unggah Manual Foto Rapat" (JPG, PNG, atau WEBP).

Tab 2 sampai 4 **di luar lingkup SINORA**: undangan, daftar hadir, dan dokumentasi tetap ditangani SIGAP.

## 4. PDF gabungan SIGAP (6 halaman pada contoh)

| Halaman | Isi |
|---|---|
| 1 · Sampul | Bingkai halaman; logo Pemkot Makassar di kiri, logo BRIDA di kanan; lencana "SISTEM INFORMASI & PENGELOLAAN ADMINISTRASI"; "PEMERINTAH KOTA MAKASSAR" / "BADAN RISET DAN INOVASI DAERAH"; judul "NOTULA RAPAT", subjudul "DOKUMEN LAPORAN RESMI KEDINASAN"; kotak berisi nama acara (huruf besar, dalam tanda kutip) dan baris Hari / Tanggal, Waktu, Tempat, No. Undangan, Pimpinan Rapat, Notulis |
| 2 · Surat pengantar | Kop lengkap (logo, nama instansi, alamat, email, situs); Nomor, Lampiran, Perihal; "Makassar, <tanggal>"; Kepada Yth.; paragraf pembuka; "Adapun kegiatan rapat tersebut telah dilaksanakan pada:" dengan Hari / Tanggal, Waktu, Tempat, Acara; penutup; blok tanda tangan pimpinan (jabatan, TTD, nama, pangkat, NIP) |
| 3 · Notula | Lihat bagian 5 |
| 4–5 · Daftar hadir | Kepala dengan dua logo, nama acara, tanggal, tempat, waktu; tabel No, Nama, Instansi, Gender, No. HP, Email, TTD |
| 6 · Dokumentasi | "DOKUMENTASI KEGIATAN" + nama acara; foto dalam kisi dua kolom |

## 5. Susunan halaman notula (acuan templat PDF mandiri SINORA)

Pada PDF SIGAP, halaman notula **tidak memakai kop** karena kop sudah ada di sampul dan surat pengantar. PDF mandiri SINORA **memakai kop** (logo Pemkot kiri, baris kop, logo BRIDA kanan) karena berdiri sendiri. Selain kop, susunannya mengikuti halaman SIGAP:

1. Judul "NOTULA RAPAT" (tebal, bergaris bawah, rata tengah), lalu nama acara (huruf besar, tebal, rata tengah).
2. **A. KEGIATAN RAPAT**: tabel dua kolom tanpa garis dengan titik dua: Hari / Tanggal, Waktu, Tempat, Acara / Pembahasan, Pimpinan Rapat, Peserta Rapat, Notulis.
3. **B. PELAKSANA KEGIATAN** di SIGAP (SINORA memakai "B. PELAKSANAAN KEGIATAN", IS-11): paragraf bernomor `1.`, `2.`, ... rata kiri-kanan dengan indentasi gantung.
4. Blok tanda tangan di kanan: "Makassar, <tanggal>", "Notulis Kegiatan,", gambar tanda tangan, **NAMA** (tebal, bergaris bawah, huruf besar), jabatan. Pimpinan opsional di kiri bila diaktifkan.
5. Footer: garis pemisah; di kiri lencana "SIGAP NOTULENSI — DOKUMEN RESMI", tiga baris keterangan bahwa notula dibuat dan diverifikasi secara digital, lalu "ID Dokumen: <ID> • Dicetak pada: <dd/mm/yyyy hh.mm> WITA"; di kanan kode QR. SINORA mengganti teks lencana dengan identitas SINORA dan tidak mengklaim sebagai dokumen SIGAP.

Sketsa (A4 tegak, tidak berskala):

```
+--------------------------------------------------------------+
| [LOGO PEMKOT]   PEMERINTAH KOTA MAKASSAR       [LOGO BRIDA]  |
|                 BADAN RISET DAN INOVASI DAERAH               |
|                 <alamat> · <email> · <situs>                 |
|==============================================================|
|                        NOTULA RAPAT                          |
|                        ============                          |
|           <NAMA ACARA / PEMBAHASAN RAPAT, HURUF BESAR>       |
|                                                              |
| A. KEGIATAN RAPAT                                            |
|    Hari / Tanggal       : Rabu, 23 September 2026            |
|    Waktu                : 08.30 WITA - Selesai               |
|    Tempat               : <ruang rapat>                      |
|    Acara / Pembahasan   : <nama acara>                       |
|    Pimpinan Rapat       : <jabatan atau nama>                |
|    Peserta Rapat        : <keterangan ringkas peserta>       |
|    Notulis              : <nama notulis>                     |
|                                                              |
| B. PELAKSANAAN KEGIATAN                                      |
|    1. Rapat dibuka oleh ... xxxxxxxxxxxxxxxxxxxxxxxxxxxxxx   |
|       xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx   |
|    2. xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx    |
|    3. ...                                                    |
|    n. Rapat ditutup ...                                      |
|                                                              |
|                                  Makassar, 25 September 2026 |
|  [Pimpinan Rapat,]               Notulis Kegiatan,           |
|  [ttd opsional]                  [tanda tangan kanvas]       |
|  [NAMA PIMPINAN]                 NAMA NOTULIS                |
|                                  ------------                |
|                                  <jabatan>                   |
|--------------------------------------------------------------|
| SINORA · dokumen notula                            +------+  |
| Dibuat dari rekaman rapat dan ditinjau notulis.    |  QR  |  |
| ID Dokumen: NTL-000123 · Dicetak: 25/09/2026 20.15 +------+  |
+--------------------------------------------------------------+
```

Catatan teknis untuk templat (C7): DomPDF, tabel untuk tata letak (tanpa flex/grid), gambar logo, tanda tangan, dan QR berupa data URI PNG, font yang tersedia di DomPDF. Data mengikuti `contracts/schemas/notula_pdf_data.schema.json` 2.0.
