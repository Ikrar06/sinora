# contracts/

Kontrak antarkomponen SINORA. **Sumber kebenaran** untuk integrasi web (A), AI (B), dan evaluasi/templat (C). Bagian B6 di panduan peran adalah ringkasannya; jika berbeda, file di folder ini yang berlaku.

Pemilik: Orang A **dan** Orang B (keduanya wajib menyetujui PR). Orang C me-review.

| File | Isi | Produsen → Konsumen |
|---|---|---|
| `openapi/ai-service.yaml` | REST layanan AI | B → A |
| `schemas/ai_job_request.schema.json` | Isi `POST /v1/jobs` | A → B |
| `schemas/ai_job_status.schema.json` | Status pekerjaan + isi callback (`event`) | B → A |
| `schemas/ai_result.schema.json` | Hasil pemrosesan (`AiResult` v1.0) | B → A, C |
| `schemas/live_messages.schema.json` | Pesan server WebSocket live | B → A |
| `schemas/notula_pdf_data.schema.json` | Data templat PDF (bentuk JSON dari DTO `NotulaPdfData`) | A → C |
| `fixtures/*.example.json` | Contoh valid untuk tiap skema, dipakai tes dan mode mock | Semua |
| `fixtures/sample_meeting_30s.wav` | Audio pendek berizin untuk tes (dibuat B, belum ada) | B → Semua |

## Aturan semantik penting

- `segments[].id` unik dan berurutan mulai 1.
- Setiap `evidence[].segment_id` merujuk segmen yang ada. Butir tanpa bukti valid wajib `flagged: true` dengan `flag_reason`.
- `assignee` dan `due_date` hanya diisi jika diucapkan; jika tidak, `null`.
- `keputusan` hanya untuk kesepakatan eksplisit; usulan yang tidak disepakati memakai `usulan`.
- Fixture `ai_result.example.json` sengaja memuat satu butir bertanda (`I4`) untuk menguji UI dan validasi.

## Enum bersama

| Enum | Nilai |
|---|---|
| `meetings.status` (web) | `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final` |
| `minutes.status` (web) | `draft`, `awaiting_signature`, `final` |
| `section` | `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `users.role` (web) | `notulis`, `pimpinan`, `admin` |
| `stage` (AI) | `normalize`, `transcribe`, `diarize`, `clean`, `segment`, `extract`, `validate`, `done` |

## Kunci pengaturan (dibaca lewat `App\Support\Settings::get`)

`instansi.nama`, `instansi.alamat`, `instansi.logo_path`, `instansi.kop_baris`, `penandatangan.default`, `retensi.audio_hari`, `webhook.sigap.url`, `webhook.sigap.secret`. Default ada di panduan peran bagian B6.6.

## Validasi lokal

```bash
pip install check-jsonschema openapi-spec-validator
check-jsonschema --schemafile contracts/schemas/ai_result.schema.json contracts/fixtures/ai_result.example.json
check-jsonschema --schemafile contracts/schemas/ai_job_request.schema.json contracts/fixtures/ai_job_request.example.json
check-jsonschema --schemafile contracts/schemas/ai_job_status.schema.json contracts/fixtures/ai_job_status.example.json contracts/fixtures/ai_callback_succeeded.example.json contracts/fixtures/ai_callback_failed.example.json
check-jsonschema --schemafile contracts/schemas/notula_pdf_data.schema.json contracts/fixtures/notula_pdf_data.example.json
openapi-spec-validator contracts/openapi/ai-service.yaml
```

## Mengubah kontrak

Ikuti proses B6.8 di panduan peran: PR berlabel `contract-change`, versi dinaikkan, `CHANGELOG.md` diperbarui, A dan B menyetujui.
