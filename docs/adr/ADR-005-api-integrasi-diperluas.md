# ADR-005: API integrasi diperluas dari satu endpoint menjadi API rapat dan notula

- **Status:** Diterima (10 Desember 2026). API dibangun untuk Brida; tidak menunggu persetujuan terpisah.
- **Tanggal:** 10 Desember 2026
- **Pengambil keputusan:** Ikrar
- **Kebutuhan terkait:** KF-17, KF-18 (ditunda), KF-24, UC-11, KNF-08, KNF-09, IS-07

## Konteks
SRS 0.4 merumuskan KF-17 sebagai satu endpoint baca-saja `GET /api/v1/meetings/{id}/minutes`. Dalam praktik endpoint itu kurang berguna bagi SIGAP:

- Sistem pemanggil tidak bisa menemukan ID rapat sendiri; ID harus disalin dari alamat halaman rapat.
- Tanpa webhook (KF-18 ditunda), sistem pemanggil tidak tahu kapan notula berubah atau terbit.
- PDF bertanda tangan, rincian notula (keputusan, tindak lanjut), dan versi terbit lama tidak bisa diambil.
- Data undangan sudah ada di SIGAP, tetapi rapat harus diketik ulang di SINORA.

## Pilihan yang dipertimbangkan
1. Tetap satu endpoint sesuai SRS 0.4.
2. Perluas API baca-saja: daftar rapat dengan sinkronisasi berkala, detail rapat, rincian dan versi pada endpoint notula, dan unduh PDF.
3. Pilihan 2 ditambah endpoint tulis untuk membuat, mengubah, dan membatalkan rapat dari undangan.
4. API tulis penuh (mengubah narasi, mengajukan tanda tangan).

## Keputusan
Pilihan 3:

| Endpoint | Kemampuan token |
|---|---|
| `GET /api/v1/meetings` (saring status, tanggal, kata kunci, referensi, `diperbarui_sejak`; berhalaman) | `minutes:read` |
| `GET /api/v1/meetings/{id}` (peserta, agenda, riwayat terbit) | `minutes:read` |
| `GET /api/v1/meetings/{id}/minutes` (ditambah `rincian`, `verifikasi`, `?versi=n`; kolom lama tidak berubah) | `minutes:read` |
| `GET /api/v1/meetings/{id}/document` (PDF bertanda tangan, SHA-256 di header) | `minutes:read` |
| `POST /api/v1/meetings` (rapat berstatus Dijadwalkan, idempoten lewat `referensi_eksternal`) | `meetings:write` |
| `PATCH /api/v1/meetings/{id}` (ubah sebagian; hanya selama Dijadwalkan dan belum direkam, selain itu 409) | `meetings:write` |
| `DELETE /api/v1/meetings/{id}` (undangan dibatalkan; syarat sama, tercatat di log aktivitas) | `meetings:write` |
| `GET /api/v1/token` (nama, kemampuan, dan pemilik token) | token aktif apa pun |

Pilihan 4 ditolak: narasi, tinjauan, dan tanda tangan harus tetap di SINORA agar penanda tangan melihat isi yang mereka tanda tangani dan jejak audit utuh. Membuat, mengubah, dan membatalkan rapat tidak menyentuh isi notula, jadi aman dibuka. Setelah perekaman dimulai, data rapat menjadi milik notulis di SINORA: undangan SIGAP yang berubah sesudahnya tidak lagi menimpa rapat.

Kemampuan tulis terpisah (`meetings:write`) dan harus dicentang admin saat membuat token; token lama tetap baca-saja. Polling dengan `diperbarui_sejak` menggantikan webhook sampai KF-18 dikerjakan; tidak ada proses yang terus hidup sehingga tetap cocok untuk shared hosting (ADR-003).

## Konsekuensi
- Kolom baru `meetings.external_ref` (unik, boleh kosong) untuk ID dari sistem pemanggil.
- Setiap pemanggilan tercatat di log aktivitas; batas 60 permintaan per menit per token tetap.
- Pesan galat API berbahasa Indonesia, termasuk 404 dan token tanpa kemampuan.
- Dokumentasi: `docs/api/` (Scribe) dan halaman Admin, Token API, Dokumentasi API dibaca dari anotasi controller yang sama.
- KF-17 di `docs/srs/kebutuhan.md` dan `SRS_SINORA_v0.4.md` dirumuskan ulang sebagai revisi 0.5. Berkas resmi `SRS_SINORA_v0.4_draf.docx` diperbarui pada rilis dokumen berikutnya.
- Instalasi yang tidak memakai endpoint tulis cukup tidak menerbitkan token dengan `meetings:write`; tidak perlu perubahan kode.
