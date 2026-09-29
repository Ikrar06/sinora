# Changelog Kontrak

Format: [versi] tanggal, ringkasan. Minor = aditif, mayor = merusak.

## [2.2.0] 2026-09-29 (diusulkan)

Latar: invarian DTO `NotulaPdfData` di web (PR #47) lebih ketat dari skema, dan editor perlu tahu kata mana yang kurang yakin dari ASR. Keduanya aditif bagi produsen dan konsumen yang sudah ada; `AiResult` tetap `schema_version` `2.0`.

### Baru
- `ai_result.segments[].low_confidence` (opsional): `[{start, end, score}]`, rentang karakter kata kurang yakin pada `text_raw` (code point, `end` eksklusif, urut, tidak bertumpuk) dengan probabilitas kata ASR 0 sampai 1. Kosong = diperiksa tanpa temuan; tidak ada = tidak dihitung. Fixture `ai_result.example.json` memuat contoh di segmen 1 (kosong), 5, 13, dan 22.
- `fixtures/invalid/`: contoh `notula_pdf_data` yang wajib ditolak (paragraf hanya spasi, judul hanya spasi, notulis ganda, tanpa notulis). `validate.sh` memastikan keempatnya ditolak karena validasi skema, memeriksa rentang `low_confidence` fixture terhadap `text_raw`, dan menolak `score` > 1.

### Diperketat (sesuai DTO web yang sudah berjalan)
- `notula_pdf_data.rapat.judul` dan `jalannya_rapat[]`: `pattern: "\\S"` (minimal satu karakter bukan spasi).
- `notula_pdf_data.tanda_tangan[]`: tepat satu `notulis` (`contains` dengan `minContains`/`maxContains` 1). "Paling banyak satu `pimpinan`" mengikuti dari `enum` peran dan `maxItems` 2, tanpa aturan `contains` kedua: `minContains: 0` tidak didukung semua validator (opis/json-schema di web menolak data sah). Data yang melanggar sudah ditolak DTO sejak PR #47, jadi tidak ada data sah yang menjadi tidak valid.

### Dampak
- Web: salin ulang `resources/contracts/fixtures/ai_result.example.json`; tes DTO yang memastikan skema *menerima* data lebih ketat perlu diubah menjadi "skema dan DTO sama-sama menolak".
- AI: `asr.low_confidence_threshold` (bawaan `null` = mati) menyalakan `word_timestamps` faster-whisper dan mengisi field ini; mock menyajikan fixture di atas.
- OpenAPI: hanya versi naik ke 2.2.0.

### Ditunda ke 2.3
- Issue #7 butir 7 sampai 10: kode tersendiri untuk konversi pemutar gagal (`playback_failed`) dan format tidak didukung, `ETag`/`If-None-Match`/`If-Range` di OpenAPI, serta `404 upload_not_found` untuk unggahan basi. Perilaku sementaranya ada di `services/ai/README.md` bagian "Catatan kontrak".
- `flag_reason` tersendiri untuk isi yang bertentangan dengan transkrip (sejak #42 memakai `new_fact_in_text`).
- Pemetaan rentang `low_confidence` ke `text_clean`.

## [2.1.0] 2026-09-27 (disahkan 27 September 2026, PR #26; dari tanggapan A di issue #7)

Latar: tinjauan kontrak dari sisi web (issue #7 butir 1–11) dan catatan implementasi mock. Web belum mengimplementasikan klien AI, sehingga perubahan ini tidak memutus konsumen mana pun. **Butir 10 dan 11 secara teknis merusak** (nama rahasia dan cara tanda tangan callback berubah), tetapi dinaikkan sebagai minor karena belum ada konsumen; `AiResult` tetap `schema_version` `2.0` karena isinya tidak berubah.

### Merusak (belum ada konsumen)
- Rahasia dipisah menjadi tiga: `AI_API_KEY` (Bearer server web → AI, skema OpenAPI `apiKey` menggantikan `sharedSecret`), `AI_JWT_SECRET` (JWT browser), dan `AI_CALLBACK_SECRET` (HMAC callback). `AI_SHARED_SECRET` dihapus.
- Callback menambah header `X-Sinora-Timestamp`; tanda tangan menjadi `HMAC-SHA256(timestamp + "." + body_mentah, AI_CALLBACK_SECRET)`. Web menolak selisih waktu lebih dari 5 menit.

### Baru
- `ai_job_request.upload_ids[]` (1 sampai 50, berurutan, unik); tepat salah satu dari `upload_id` atau `upload_ids`. Total durasi paling lama 4 jam (`422 audio_too_long`).
- `GET /v1/jobs/{job_id}/playback`: MP3 gabungan per job dengan Range (JWT scope playback).
- `AiJobStatus.updated_at` dan `AiJobStatus.seq` (wajib), naik per job termasuk lintas retry.
- Header `Idempotency-Key` di `POST /v1/jobs` (24 jam): 200 dengan job yang sama, atau `409 idempotency_conflict`. Skema respons `JobCreated` dengan `status` saat ini.
- Kode galat HTTP `size_mismatch` (422, juga di `upload_status.error.code`), `upload_deleted` (409), `upload_in_use` (409), `idempotency_conflict` (409).
- `GET /v1/uploads/{upload_id}` menerima Bearer server (`AI_API_KEY`) selain JWT.
- Fixture: `ai_job_request_multi`, `upload_status_deleted`, `ai_callback_signed` (vektor uji HMAC); `seq` dan `updated_at` di fixture status dan callback. `validate.sh` memeriksa tanda tangan vektor uji.

### Ditegaskan
- `token_expired` dan `token_invalid` dibedakan secara eksplisit beserta perilaku klien.
- Unggahan terhapus: 200 `status: deleted`, `received_parts: []`, `received_bytes: 0`, `duration_ms` dan `sha256` tetap; PUT, complete, playback `409 upload_deleted`; 404 hanya untuk ID yang tidak ada (divalidasi skema).
- `POST /v1/jobs/{job_id}/retry` mempertahankan `job_id` yang sama.
- Header CORS menambah `If-Range`, `If-None-Match`, `Idempotency-Key`, serta mengekspos `ETag` dan `Last-Modified`.

## Fixture 2026-09-26 (skema tetap 2.0.0)

- Tambah `fixtures/sample_meeting_30s.wav`: potongan sekitar 33 detik rapat terbuka BALEG DPR RI (WAV mono 16 kHz, 1,06 MB). Sumber dan dasar penggunaan dicatat di `README.md` bagian "Sumber audio fixture". Skema, OpenAPI, dan fixture JSON tidak berubah.

## [2.0.0] 2026-09-26 (disahkan 26 September 2026, PR #3; berdasarkan rapat mitra 2 tanggal 25 September 2026)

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
