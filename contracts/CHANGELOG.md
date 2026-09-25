# Changelog Kontrak

Format: [versi] tanggal, ringkasan. Minor = aditif, mayor = merusak.

## Fixture 2026-09-26 (skema tetap 2.0.0)

- Tambah `fixtures/sample_meeting_30s.wav`: potongan sekitar 33 detik rapat terbuka BALEG DPR RI (WAV mono 16 kHz, 1,06 MB). Sumber dan dasar penggunaan dicatat di `README.md` bagian "Sumber audio fixture". Skema, OpenAPI, dan fixture JSON tidak berubah.

## [2.0.0] 2026-09-26 (diusulkan, berdasarkan rapat mitra 2 tanggal 25 September 2026)

Latar: web harus berjalan di shared hosting pemerintah (tanpa ffmpeg, Redis, Node, Chromium, Docker, atau GPU), layanan AI di mesin GPU terpisah lewat HTTPS, dan keluaran utama berupa narasi Jalannya Rapat yang bisa disalin ke SIGAP.

### Merusak
- `ai_job_request`: `audio_path` dihapus, diganti `upload_id`. Tidak ada lagi volume bersama `/data`.
- `ai_job_status`: enum `stage` menjadi `normalize, diarize, transcribe, clean, segment, extract, compose, validate, done` (diarisasi sebelum transkripsi, tahap baru `compose`).
- `ai_result`: `schema_version` `2.0`; `narrative[]` wajib.
- `notula_pdf_data`: `bagian[]` diganti `jalannya_rapat[]` (string) dan `tindak_lanjut[]` (opsional); `tanda_tangan[].peran` menjadi `notulis|pimpinan` dengan notulis wajib; `verifikasi` nullable dan QR berupa PNG (`qr_png_data_uri`); logo kop menjadi `logo_kiri_data_uri` dan `logo_kanan_data_uri`; `meta` menambah `id_dokumen` dan `dicetak_pada`.
- Kunci pengaturan `webhook.sigap.url` dan `webhook.sigap.secret` dihapus; `instansi.logo_path` diganti `instansi.logo_kiri_path` dan `instansi.logo_kanan_path`.

### Baru
- Autentikasi browser → AI dengan JWT HS256 (`ai_token_claims.schema.json`), scope `upload|live|playback`, masa berlaku paling lama 15 menit, `401 token_expired`, CORS hanya `APP_URL`.
- Unggah bertahap: `POST /v1/uploads`, `GET /v1/uploads/{id}`, `PUT /v1/uploads/{id}/parts/{n}` (8 MiB, idempoten), `POST /v1/uploads/{id}/complete` (ffprobe, batas 4 jam, sha256), `GET /v1/uploads/{id}/playback` (MP3 64 kbps, Range), `DELETE /v1/uploads/{id}` (retensi). Perekaman browser memakai mekanisme yang sama dengan `size_bytes: null`.
- `ai_job_request.meeting.participants_summary` (nullable).
- Fixture: narasi 8 paragraf (1 bertanda), unggahan, klaim token, dan varian minimal data PDF.
- `validate.sh` untuk validasi lokal dan CI.

## [1.0.0] 2026-09 (draf, disahkan pada rapat kontrak M0)
- OpenAPI layanan AI: health, jobs, status, result, retry.
- Skema: ai_job_request, ai_job_status (dengan event callback), ai_result v1.0, live_messages, notula_pdf_data.
- Fixture contoh untuk semua skema (28 segmen, 3 pembicara, 2 topik, 11 butir termasuk 1 butir bertanda).
