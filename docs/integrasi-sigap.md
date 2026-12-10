# Integrasi SINORA dengan SIGAP

- **Status:** dirancang sekarang, dikerjakan nanti (rapat mitra 2, 25 September 2026, keputusan c dan g)
- **Terkait:** KF-17, KF-24, kontrak 2.0 (`contracts/`), ADR-003, `docs/mitra/2026-09-25_rapat-mitra-2.md`

## Batas tanggung jawab

SIGAP Notulensi sudah menangani informasi rapat, surat pengantar/undangan, daftar hadir (dari SIGAP Daftar Hadir), dokumentasi foto (dari SIGAP Bukti Kinerja), dan PDF gabungan. **Undangan, daftar hadir, dan dokumentasi tetap ditangani SIGAP dan tidak dibangun di SINORA.**

SINORA hanya menghasilkan isi kolom **"B. Catatan Notulensi / Jalannya Rapat"**: narasi bernomor kronologis dari rekaman rapat, yang sudah ditinjau notulis. Sebagai pelengkap, SINORA juga dapat mengekspor PDF notula mandiri.

Mitra tidak membutuhkan integrasi langsung sekarang dan ingin bisa mengintegrasikan sendiri di kemudian hari. Tim SINORA **tidak membutuhkan akses ke SIGAP**.

## Opsi integrasi

### (a) Salin teks (sekarang)

Notulis menekan **Salin Teks** di SINORA (KF-24), lalu menempelkan hasilnya ke kolom jalannya rapat di formulir SIGAP.

| Kelebihan | Kekurangan |
|---|---|
| Tidak ada perubahan di SIGAP; bisa dipakai hari ini | Dua aplikasi dan dua kali login |
| Tidak ada ketergantungan teknis atau akses antarsistem | Metadata rapat diisi dua kali (di SINORA dan SIGAP) |
| Notulis tetap memegang kendali isi akhir | Tidak ada jejak otomatis bahwa teks berasal dari SINORA |

Format teks: daftar bernomor polos (`1. ...` per baris). Kecocokan dengan kolom SIGAP diuji saat gladi M3 (IS-14): mitra menempelkan contoh teks dan mengirim balik PDF ekspor SIGAP.

### (b) SIGAP memanggil layanan AI langsung lewat kontrak 2.0 (direkomendasikan untuk jangka panjang)

SIGAP (Laravel) menambah tombol "Unggah rekaman" di formulir notulensi, lalu memakai API layanan AI yang sama dengan yang dipakai web SINORA:

1. Server SIGAP menerbitkan JWT `upload` (HS256, `AI_JWT_SECRET`) untuk browser, dan memanggil AI dengan Bearer `AI_API_KEY`.
2. Browser mengunggah rekaman bertahap ke `/v1/uploads` di layanan AI.
3. Server SIGAP memanggil `POST /v1/jobs`, menerima callback (diverifikasi dengan `AI_CALLBACK_SECRET`) atau melakukan polling, lalu mengambil `AiResult` 2.0 dan mengisi kolom jalannya rapat dari `narrative[]` untuk ditinjau operator.

| Kelebihan | Kekurangan |
|---|---|
| Satu aplikasi bagi notulis; metadata rapat tidak diisi dua kali | SIGAP perlu menambah klien AI, penerbit token, dan tampilan tinjau narasi |
| Kontrak sudah terdokumentasi dan tervalidasi (OpenAPI, JSON Schema, fixture) | Layanan AI harus tersedia untuk SIGAP (IS-10) dan CORS diatur ke origin SIGAP |
| Web SINORA dan SIGAP memakai layanan AI yang sama; perbaikan model langsung dirasakan keduanya | Fitur tinjau berbasis bukti (grounding) perlu dibangun ulang di SIGAP atau dipersingkat |
| Cocok dengan shared hosting SIGAP (audio tidak melewati server web) | Versi kontrak harus dijaga kompatibel untuk dua konsumen |

Rekomendasi: **(b)** untuk jangka panjang, karena tidak memindahkan kode aplikasi dan memanfaatkan kontrak yang sudah stabil. Persiapan yang dilakukan sekarang: kontrak 2.0 dengan JWT dan CORS yang dapat dikonfigurasi, nama field mengikuti SIGAP, dan dokumentasi API.

### (c) Modul Laravel SINORA dipindahkan ke SIGAP

Kode notulensi di web SINORA dipindahkan sebagai modul ke SIGAP.

| Kelebihan | Kekurangan |
|---|---|
| Pengalaman paling menyatu, termasuk editor dengan grounding | Butuh penyesuaian versi Laravel, stack frontend, autentikasi, dan skema basis data SIGAP (IS-13) |
| Tidak ada aplikasi kedua yang harus dipelihara | Pemeliharaan jangka panjang berpindah ke tim SIGAP |
| | Risiko tertinggi bila stack SIGAP berbeda (Livewire vs Vue atau React) |

Persiapan agar opsi ini tetap mungkin ("kode siap pindah", ROLE_A_WEB.md A6.9): logika domain di `app/Domain/Notulensi` (service, DTO, formatter teks SIGAP), controller dan komponen UI tipis, dan nama field mengikuti formulir SIGAP.

## Titik integrasi yang disediakan SINORA

| Titik | Isi | Status |
|---|---|---|
| Salin Teks (KF-24) | Daftar bernomor polos | Wajib, M1 s.d. M3 |
| `GET /api/v1/meetings` (KF-17, ADR-005) | Daftar rapat dengan status notula; saring status, tanggal, kata kunci, `referensi`, dan `diperbarui_sejak` untuk sinkronisasi berkala | Tersedia |
| `GET /api/v1/meetings/{id}` | Detail rapat: peserta, agenda, riwayat versi terbit | Tersedia |
| `GET /api/v1/meetings/{id}/minutes` (KF-17) | Metadata rapat dengan nama field SIGAP + `jalannya_rapat` (teks bernomor dan larik) + `rincian` + `verifikasi`; `?versi=n` untuk versi terbit lama | Tersedia |
| `GET /api/v1/meetings/{id}/document` | PDF notula bertanda tangan; SHA-256 dan kode verifikasi di header | Tersedia |
| `POST /api/v1/meetings` (kemampuan `meetings:write`) | Membuat rapat dari undangan SIGAP; `referensi_eksternal` mencegah rapat ganda | Tersedia |
| `PATCH /api/v1/meetings/{id}` (kemampuan `meetings:write`) | Mengubah data undangan (jadwal ulang, tempat, peserta, notulis) selama rapat masih Dijadwalkan dan belum direkam | Tersedia |
| `DELETE /api/v1/meetings/{id}` (kemampuan `meetings:write`) | Menghapus rapat yang undangannya dibatalkan, selama belum direkam | Tersedia |
| `GET /api/v1/token` | Cek token: nama, kemampuan, dan pemilik, untuk menguji koneksi saat memasang integrasi | Tersedia |
| Kontrak layanan AI 2.0 | `/v1/uploads`, `/v1/jobs`, `AiResult` 2.0 dengan `narrative[]` | Tersedia (`contracts/`) |
| Webhook ke SIGAP (KF-18) | Notifikasi saat notula final | Ditunda; sementara pakai `diperbarui_sejak` di daftar rapat |

## Padanan field

| Formulir SIGAP | API SINORA (`/api/v1/.../minutes`) | `AiResult` / kontrak |
|---|---|---|
| Nama Acara / Pembahasan Rapat | `rapat.nama_acara` | `meeting.title` di `POST /v1/jobs` |
| Hari & Tanggal Notulensi | `rapat.hari_tanggal` | `meeting.date` |
| Waktu Pelaksanaan Notulensi | `rapat.waktu_pelaksanaan` | - |
| Tempat / Ruangan Notulensi | `rapat.tempat` | - |
| Pimpinan Rapat | `rapat.pimpinan_rapat` | - |
| Nama Notulis | `rapat.nama_notulis` | - |
| Keterangan Ringkas Peserta | `rapat.keterangan_ringkas_peserta` | `meeting.participants_summary` |
| Catatan Notulensi / Jalannya Rapat | `jalannya_rapat.teks`, `jalannya_rapat.paragraf` | `narrative[].text` |

## Isu terbuka terkait

- IS-10: lokasi layanan AI di produksi (menentukan apakah SIGAP dapat menjangkaunya).
- IS-13: stack frontend SIGAP dan versi Laravel-nya (menentukan kelayakan opsi c).
- IS-14: format teks yang paling pas untuk kolom SIGAP.
