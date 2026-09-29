# contracts/

Kontrak antarkomponen SINORA versi **2.2.0**. **Sumber kebenaran** untuk integrasi web (A), AI (B), dan evaluasi/templat (C). Bagian B6 di panduan peran adalah ringkasannya; jika berbeda, file di folder ini yang berlaku.

Pemilik: Orang A **dan** Orang B (keduanya wajib menyetujui PR). Orang C me-review.

## Arsitektur singkat (2.x)

- Web Laravel berjalan di shared hosting: tanpa volume bersama, ffmpeg, Redis, Node, atau GPU di host web.
- Layanan AI berjalan di mesin GPU terpisah dan diakses lewat HTTPS.
- Audio diunggah **langsung dari browser ke layanan AI** secara bertahap (`/v1/uploads`) dan hanya disimpan di sisi AI. Web hanya menyimpan `upload_id`.
- Browser memakai JWT berumur pendek yang diterbitkan web. Sejak 2.1 ada tiga rahasia terpisah: `AI_API_KEY` (server web → AI), `AI_JWT_SECRET` (token browser), dan `AI_CALLBACK_SECRET` (callback AI → web).

| File | Isi | Produsen → Konsumen |
|---|---|---|
| `openapi/ai-service.yaml` | REST layanan AI: health, uploads, jobs (termasuk playback gabungan per job) | B → A |
| `schemas/ai_token_claims.schema.json` | Klaim JWT browser → AI (`upload`, `live`, `playback`) | A → B |
| `schemas/upload_create_request.schema.json` | Isi `POST /v1/uploads` | A (browser) → B |
| `schemas/upload_status.schema.json` | Respons semua endpoint unggahan | B → A |
| `schemas/ai_job_request.schema.json` | Isi `POST /v1/jobs` (`upload_id` atau `upload_ids[]`) | A → B |
| `schemas/ai_job_status.schema.json` | Status pekerjaan + isi callback (`event`, `seq`, `updated_at`) | B → A |
| `schemas/ai_result.schema.json` | Hasil pemrosesan (`AiResult` 2.0, termasuk `narrative[]`; sejak 2.2 `segments[].low_confidence` opsional) | B → A, C |
| `schemas/live_messages.schema.json` | Pesan server WebSocket live | B → A |
| `schemas/notula_pdf_data.schema.json` | Data templat PDF (bentuk JSON dari DTO `NotulaPdfData`; invarian 2.2) | A → C |
| `fixtures/*.example.json` | Contoh valid untuk tiap skema, dipakai tes dan mode mock | Semua |
| `fixtures/invalid/*.json` | Contoh **tidak valid** yang wajib ditolak skema (2.2: invarian `notula_pdf_data`); diperiksa `validate.sh` | Semua |
| `fixtures/ai_callback_signed.example.json` | Vektor uji tanda tangan callback 2.1 (rahasia contoh, header, body mentah) | B → A |
| `fixtures/sample_meeting_30s.wav` | Audio rapat publik sekitar 33 detik (WAV mono 16 kHz) untuk tes dan mock; sumber di bawah | B → Semua |
| `validate.sh` | Validasi semua fixture dan OpenAPI | Semua, CI |

## Sumber audio fixture

`fixtures/sample_meeting_30s.wav` adalah satu-satunya audio yang boleh di-commit (dikecualikan di `.gitignore`). Isinya potongan rapat terbuka lembaga negara, bukan data rapat Brida.

| | |
|---|---|
| Judul | BALEG DPR RI Rapat Panja tentang RUU Pengaturan Reforma Agraria dengan Pemerintah |
| Kanal | DPR RI (kanal resmi, youtube.com/@DPRRIOfficial) |
| URL | https://youtu.be/f6keqPc_BI0 |
| Potongan | Menit 32:18 sampai 32:51 (32,97 detik), dikonversi ke WAV PCM 16-bit mono 16 kHz (1.055.230 byte) |
| Dasar penggunaan | Pasal 42 UU No. 28 Tahun 2014 tentang Hak Cipta: tidak ada hak cipta atas hasil rapat terbuka lembaga negara |

Nama berkas tetap `sample_meeting_30s.wav` sesuai rujukan di panduan dan `.gitignore`, meskipun durasinya sekitar 33 detik. Tidak ada transkrip rujukan untuk berkas ini; pakai untuk uji alur (unggah, playback, pipeline end-to-end), bukan untuk mengukur WER.

## Autentikasi dan CORS

| Rahasia (2.1) | Dipakai untuk | Dipegang |
|---|---|---|
| `AI_API_KEY` | `Authorization: Bearer` server web → AI | web, AI |
| `AI_JWT_SECRET` | Kunci HS256 JWT browser → AI | web (menerbitkan), AI (memeriksa) |
| `AI_CALLBACK_SECRET` | HMAC callback AI → web | AI (menandatangani), web (memeriksa) |

`AI_SHARED_SECRET` (2.0) dihapus. Satu rahasia yang bocor tidak lagi membuka fungsi yang lain, misalnya saat demo lewat tunnel.

- **Web → AI:** `Authorization: Bearer <AI_API_KEY>` untuk `POST /v1/jobs`, status, hasil, retry, `DELETE /v1/uploads/{id}`, dan (sejak 2.1) `GET /v1/uploads/{id}`.
- **Browser → AI:** JWT HS256 dengan kunci `AI_JWT_SECRET`, klaim `{sub: meeting_id, scope, exp, iat?}`. Web menerbitkan token lewat endpoint internalnya setelah memeriksa hak pengguna atas rapat.
  - Masa berlaku **paling lama 15 menit** untuk semua scope.
  - Galat token dibedakan: `401 token_expired` (minta token baru lalu ulangi otomatis) vs `401 token_invalid` (rusak, salah tanda tangan, atau lebih dari 15 menit; jangan diulang otomatis). `403 token_scope` dan `403 forbidden_meeting` untuk scope atau rapat yang salah.
  - Unggahan bertahap **dapat dilanjutkan** setelah token diperbarui tanpa mengulang bagian yang sudah diterima: `GET /v1/uploads/{id}` mengembalikan `received_parts`, dan `PUT` bagian bersifat idempoten.
  - Header `Authorization: Bearer <jwt>`, kecuali `GET .../playback` (unggahan dan job) dan WebSocket live yang memakai `?token=<jwt>`.
  - Token live hanya diperiksa saat koneksi dibuka.
- **AI → web (callback):** header `X-Sinora-Timestamp` (detik Unix) dan `X-Sinora-Signature: sha256=<HMAC-SHA256(timestamp + "." + body_mentah, AI_CALLBACK_SECRET)>`. Web memeriksa dengan `hash_equals` pada body mentah dan menolak (401) bila selisih waktu lebih dari 5 menit. Vektor uji: `fixtures/ai_callback_signed.example.json`.
- **CORS:** layanan AI hanya mengizinkan origin `APP_URL` (juga untuk `Origin` WebSocket).

## Perilaku yang ditegaskan di 2.1

- **Unggahan terhapus:** `GET` menjawab 200 dengan `status: deleted`, `received_parts: []`, `received_bytes: 0`; `duration_ms` dan `sha256` tetap diisi. PUT, complete, dan playback menjawab `409 upload_deleted`. 404 hanya untuk ID yang tidak ada.
- **DELETE saat dipakai:** `409 upload_in_use` selama ada job `queued` atau `running` yang memakai unggahan itu; retensi mencoba lagi di jadwal berikutnya.
- **Ukuran tidak cocok:** `422 size_mismatch` saat complete bila byte yang diterima berbeda dari `size_bytes`; unggahan tetap `receiving`.
- **Beberapa unggahan per job:** `upload_ids[]` berurutan (tepat salah satu dari `upload_id` atau `upload_ids`), total paling lama 4 jam. Audio digabung dengan dekode, dan `segments[].start_ms` dihitung dari audio gabungan. Pemutar editor memakai `GET /v1/jobs/{job_id}/playback` (JWT scope playback), bukan pemutar per unggahan.
- **Idempotensi job:** header `Idempotency-Key` di `POST /v1/jobs`, berlaku 24 jam. Kunci sama dan isi sama: 200 dengan job yang sama. Kunci sama dan isi berbeda: `409 idempotency_conflict`.
- **Urutan status:** `AiJobStatus.seq` naik per job (termasuk lintas retry) dan `updated_at`. Web mengabaikan status dengan `seq` lebih kecil atau sama dengan yang terakhir diproses.
- **Retry** mempertahankan `job_id` yang sama.

## Perilaku yang ditambahkan di 2.2

- **Kata kurang yakin (`segments[].low_confidence`, opsional).** Daftar `{start, end, score}`: rentang karakter pada `text_raw` (indeks code point Unicode, `start` inklusif, `end` eksklusif; `text_raw[start:end]` adalah kata itu), urut naik dan tidak bertumpuk, `score` = probabilitas kata dari ASR (0 sampai 1) di bawah ambang konfigurasi layanan AI. Array kosong berarti ASR sudah memeriksa dan tidak ada kata yang kurang yakin; field tidak ada berarti tidak dihitung (fitur mati atau mesin ASR tanpa probabilitas kata). Editor boleh menyorot rentang ini; teks dan bukti tidak berubah. `text_clean` tidak punya rentang karena aturan `clean` menggeser posisi karakter. `schema_version` tetap `"2.0"` karena perubahannya aditif.
- **Invarian `notula_pdf_data` (dari DTO web, PR #47):** `rapat.judul` dan setiap paragraf `jalannya_rapat[]` minimal memuat satu karakter bukan spasi; `tanda_tangan[]` memuat tepat satu `notulis` dan paling banyak satu `pimpinan`. Contoh yang harus ditolak ada di `fixtures/invalid/`.

## Aturan semantik penting

- `segments[].id` unik dan berurutan mulai 1.
- Setiap `evidence[].segment_id` merujuk segmen yang ada, dan `quote` disalin persis dari segmen itu.
- Butir atau paragraf tanpa bukti valid, atau yang memuat fakta di luar bukti, wajib `flagged: true` dengan `flag_reason`.
- `narrative[]`: bernomor mulai 1, kronologis, bahasa baku, tanpa fakta baru. Pembukaan di paragraf pertama dan penutupan di paragraf terakhir jika terekam. Teks boleh memuat label `SPK_n`; web menggantinya dengan nama hasil pemetaan pembicara. `item_ids` merujuk `items[].id` yang ada.
- `assignee` dan `due_date` hanya diisi jika diucapkan; jika tidak, `null`.
- `segments[].low_confidence` (bila ada) menunjuk teks di `text_raw` segmen yang sama, urut dan tidak bertumpuk.
- `keputusan` hanya untuk kesepakatan eksplisit; usulan yang tidak disepakati memakai `usulan`.
- Web menampilkan tahap pemrosesan berdasarkan nilai `stage` yang diterima, bukan urutan tetap.
- Fixture `ai_result.example.json` sengaja memuat satu butir bertanda (`I4`) dan satu paragraf bertanda (`no` 7) untuk menguji UI dan validasi.

## Enum bersama

| Enum | Nilai |
|---|---|
| `meetings.status` (web) | `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final` |
| `minutes.status` (web) | `draft`, `awaiting_signature`, `final` |
| `minute_items.section` (web) | `jalannya_rapat`, `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `items[].section` (AI) | `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `users.role` (web) | `notulis`, `pimpinan`, `admin` |
| `signatures.role` (web) | `notulis`, `pimpinan` (notulis wajib, pimpinan opsional) |
| `stage` (AI) | `normalize`, `diarize`, `transcribe`, `clean`, `segment`, `extract`, `compose`, `validate`, `done` |
| `upload_status.status` (AI) | `receiving`, `ready`, `failed`, `deleted` |
| `upload_status.error.code` (AI) | `audio_decode_failed`, `audio_too_long`, `parts_missing`, `size_mismatch`, `internal` |

## Kunci pengaturan (dibaca lewat `App\Support\Settings::get`)

`instansi.nama`, `instansi.alamat`, `instansi.kop_baris`, `instansi.logo_kiri_path`, `instansi.logo_kanan_path`, `penandatangan.default`, `retensi.audio_hari`. Default ada di panduan peran bagian B6.6. Kunci webhook SIGAP dihapus pada 2.0 (KF-18 menjadi pengembangan lanjutan).

## Validasi lokal

```bash
contracts/validate.sh
```

Skrip memakai `check-jsonschema` dan `openapi-spec-validator` bila terpasang, atau menjalankannya lewat `uvx`.

## Mengubah kontrak

Ikuti proses B6.8 di panduan peran: PR berlabel `contract-change`, versi dinaikkan, `CHANGELOG.md` diperbarui, A dan B menyetujui.
