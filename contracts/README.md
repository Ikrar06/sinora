# contracts/

Kontrak antarkomponen SINORA versi **2.0.0**. **Sumber kebenaran** untuk integrasi web (A), AI (B), dan evaluasi/templat (C). Bagian B6 di panduan peran adalah ringkasannya; jika berbeda, file di folder ini yang berlaku.

Pemilik: Orang A **dan** Orang B (keduanya wajib menyetujui PR). Orang C me-review.

## Arsitektur singkat (2.0)

- Web Laravel berjalan di shared hosting: tanpa volume bersama, ffmpeg, Redis, Node, atau GPU di host web.
- Layanan AI berjalan di mesin GPU terpisah dan diakses lewat HTTPS.
- Audio diunggah **langsung dari browser ke layanan AI** secara bertahap (`/v1/uploads`) dan hanya disimpan di sisi AI. Web hanya menyimpan `upload_id`.
- Browser memakai JWT berumur pendek yang diterbitkan web; server web ke AI memakai `AI_SHARED_SECRET`.

| File | Isi | Produsen → Konsumen |
|---|---|---|
| `openapi/ai-service.yaml` | REST layanan AI: health, uploads, jobs | B → A |
| `schemas/ai_token_claims.schema.json` | Klaim JWT browser → AI (`upload`, `live`, `playback`) | A → B |
| `schemas/upload_create_request.schema.json` | Isi `POST /v1/uploads` | A (browser) → B |
| `schemas/upload_status.schema.json` | Respons semua endpoint unggahan | B → A |
| `schemas/ai_job_request.schema.json` | Isi `POST /v1/jobs` | A → B |
| `schemas/ai_job_status.schema.json` | Status pekerjaan + isi callback (`event`) | B → A |
| `schemas/ai_result.schema.json` | Hasil pemrosesan (`AiResult` 2.0, termasuk `narrative[]`) | B → A, C |
| `schemas/live_messages.schema.json` | Pesan server WebSocket live | B → A |
| `schemas/notula_pdf_data.schema.json` | Data templat PDF (bentuk JSON dari DTO `NotulaPdfData` 2.0) | A → C |
| `fixtures/*.example.json` | Contoh valid untuk tiap skema, dipakai tes dan mode mock | Semua |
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

- **Web → AI:** `Authorization: Bearer <AI_SHARED_SECRET>` untuk `POST /v1/jobs`, status, hasil, retry, dan `DELETE /v1/uploads/{id}`.
- **Browser → AI:** JWT HS256 dengan kunci `AI_SHARED_SECRET`, klaim `{sub: meeting_id, scope, exp}`. Web menerbitkan token lewat endpoint internalnya setelah memeriksa hak pengguna atas rapat.
  - Masa berlaku **paling lama 15 menit** untuk semua scope. Token kedaluwarsa dijawab `401` dengan `error.code = "token_expired"`; klien meminta token baru ke web lalu mengulang permintaan terakhir.
  - Unggahan bertahap **dapat dilanjutkan** setelah token diperbarui tanpa mengulang bagian yang sudah diterima: `GET /v1/uploads/{id}` mengembalikan `received_parts`, dan `PUT` bagian bersifat idempoten.
  - Header `Authorization: Bearer <jwt>`, kecuali `GET .../playback` dan WebSocket live yang memakai `?token=<jwt>`.
  - Token live hanya diperiksa saat koneksi dibuka.
- **CORS:** layanan AI hanya mengizinkan origin `APP_URL` (juga untuk `Origin` WebSocket).

## Aturan semantik penting

- `segments[].id` unik dan berurutan mulai 1.
- Setiap `evidence[].segment_id` merujuk segmen yang ada, dan `quote` disalin persis dari segmen itu.
- Butir atau paragraf tanpa bukti valid, atau yang memuat fakta di luar bukti, wajib `flagged: true` dengan `flag_reason`.
- `narrative[]`: bernomor mulai 1, kronologis, bahasa baku, tanpa fakta baru. Pembukaan di paragraf pertama dan penutupan di paragraf terakhir jika terekam. Teks boleh memuat label `SPK_n`; web menggantinya dengan nama hasil pemetaan pembicara. `item_ids` merujuk `items[].id` yang ada.
- `assignee` dan `due_date` hanya diisi jika diucapkan; jika tidak, `null`.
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

## Kunci pengaturan (dibaca lewat `App\Support\Settings::get`)

`instansi.nama`, `instansi.alamat`, `instansi.kop_baris`, `instansi.logo_kiri_path`, `instansi.logo_kanan_path`, `penandatangan.default`, `retensi.audio_hari`. Default ada di panduan peran bagian B6.6. Kunci webhook SIGAP dihapus pada 2.0 (KF-18 menjadi pengembangan lanjutan).

## Validasi lokal

```bash
contracts/validate.sh
```

Skrip memakai `check-jsonschema` dan `openapi-spec-validator` bila terpasang, atau menjalankannya lewat `uvx`.

## Mengubah kontrak

Ikuti proses B6.8 di panduan peran: PR berlabel `contract-change`, versi dinaikkan, `CHANGELOG.md` diperbarui, A dan B menyetujui.
