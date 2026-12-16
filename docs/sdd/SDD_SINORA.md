# Dokumen Perancangan Perangkat Lunak (SDD) SINORA

- **Versi:** 0.2 (8 Desember 2026), bagian 3 s.d. 6, 8.6, dan 11 diisi dari kode, kontrak, dan ADR
- **Status:** draf; target awal Pekan 4 (15 Oktober 2026)
- **Koordinator:** Orang C
- **Kontributor:** A (web, basis data), B (layanan AI), C (infrastruktur, evaluasi)
- **Rujukan:** SRS revisi 0.4 (`docs/srs/`), kontrak 2.2.0 (`contracts/`), ADR-001 s.d. ADR-004 (`docs/adr/`), catatan rapat mitra 2 (`docs/mitra/`)

> Bagian bertanda **[A]**, **[B]**, atau **[C]** diisi oleh pemilik peran tersebut lewat PR ke `docs/sdd/`.

## 1. Pendahuluan

### 1.1 Tujuan dan lingkup
SINORA mengubah rekaman rapat luring Brida Kota Makassar menjadi teks **Jalannya Rapat** bernomor yang dapat disalin ke kolom SIGAP (KF-24) dan PDF notula mandiri bertanda tangan (KF-15). Undangan, daftar hadir, dan dokumentasi tetap ditangani SIGAP (rapat mitra 2).

### 1.2 Definisi
Mengikuti SRS bagian 1.3. Tambahan: *shared hosting* (hosting PHP + MySQL tanpa akses sistem), *tunnel HTTPS* (saluran aman yang membuka layanan lokal ke internet), *upload_id* (pengenal unggahan audio di layanan AI).

## 2. Arsitektur sistem

### 2.1 Gambaran komponen [C]

| Komponen | Lokasi | Teknologi | Tanggung jawab |
|---|---|---|---|
| Aplikasi web | Shared hosting | Laravel 13, Livewire 4, MySQL 8 (ADR-004) | Autentikasi, rapat, editor narasi, tanda tangan, PDF, API baca-saja |
| Peramban | Perangkat pengguna | JS (unggah bertahap, IndexedDB, wavesurfer, signature_pad) | Unggah dan rekam audio **langsung ke layanan AI** |
| Layanan AI | Mesin GPU | FastAPI, RQ, Redis, faster-whisper, pyannote, Ollama | Unggahan, pemutar, pipeline batch, transkrip live |

Alur utama (UC-04 → UC-05 → UC-07 → UC-09):

1. Peramban meminta JWT `upload` (15 menit) ke web, lalu mengunggah audio bertahap ke `AI_PUBLIC_URL/v1/uploads`.
2. Web mengirim `POST /v1/jobs` (Bearer `AI_API_KEY`); AI memproses dan mengirim callback HMAC bertimestamp (`AI_CALLBACK_SECRET`). Scheduler web melakukan polling sebagai cadangan.
3. Web mengambil `AiResult` 2.0, menyimpannya di MySQL, dan menampilkan narasi beserta bukti.
4. Notulis menyunting, menyalin teks, menandatangani; web merender PDF dengan DomPDF.

### 2.2 Keputusan arsitektur
ADR-001 (stack awal), ADR-002 (model dan pola pipeline), ADR-003 (web di shared hosting, AI di mesin GPU lewat HTTPS, tanpa volume bersama), ADR-004 (Laravel 13, Livewire 4, starter kit resmi).

## 3. Rancangan data [A]

Basis data relasional MySQL 8 (KA-07) milik web. Skema ditetapkan migrasi di `apps/web/database/migrations/`; nilai enum kolom sama dengan enum PHP di `apps/web/app/Enums/` dan tabel enum bersama di `contracts/README.md`. Layanan AI tidak memakai basis data ini; ia menyimpan unggahan dan job sebagai berkas di `SINORA_AI_DATA_DIR` (bagian 5.5).

### 3.1 ERD

```mermaid
erDiagram
    users ||--o{ meetings : "secretary_user_id, created_by"
    users |o--o{ meetings : "chair_user_id"
    meetings ||--o{ recordings : ""
    meetings ||--o{ ai_jobs : ""
    ai_jobs ||--o{ ai_job_recordings : ""
    recordings ||--o{ ai_job_recordings : ""
    meetings ||--o{ speakers : ""
    speakers |o--o{ speakers : "merged_into_id"
    meetings ||--o{ transcript_segments : ""
    speakers |o--o{ transcript_segments : "speaker_id, original_speaker_id"
    meetings ||--o{ topics : ""
    meetings ||--o{ minutes : ""
    meetings |o--o| minutes : "current_minute_id"
    minutes ||--o{ minute_items : ""
    topics |o--o{ minute_items : "topic_id"
    minutes ||--o{ signatures : ""
    users ||--o{ signatures : ""
    minutes ||--o| published_documents : ""
    meetings ||--o{ published_documents : ""
```

### 3.2 Tabel

| Tabel | Kolom kunci | Keterangan |
|---|---|---|
| `users` | `role` (`notulis`, `pimpinan`, `admin`), `nip`, `jabatan`, `is_active`, `signature_path`, kolom dua faktor | Akun tidak dihapus, hanya dinonaktifkan (`UserIndex`); kata sandi di-cast `hashed` (`User::casts`) |
| `meetings` | PK ULID, `title`, `date`, `start_time`, `time_label`, `location`, `agenda` (opsional), `participants` (JSON), `participants_summary`, `chair_name`, `chair_user_id`, `secretary_user_id`, `require_chair_signature`, `status`, `current_minute_id`, `created_by` | Data formulir rapat (KF-03). ULID juga dipakai sebagai `meeting_id` di kontrak AI dan `sub` JWT |
| `recordings` | `meeting_id`, `source` (`live`, `upload`), `ai_upload_id` (unik), `filename`, `mime`, `size_bytes`, `duration_ms`, `sha256`, `upload_status`, `playback_ready`, `purged_at` | Hanya pengenal unggahan di layanan AI; web tidak menyimpan audio (kontrak 2.0) |
| `ai_jobs` | `meeting_id`, `external_job_id` (unik), `status` (`pending`, `queued`, `running`, `succeeded`, `failed`), `stage`, `progress`, `last_seq`, `error_code`, `error_message`, `started_at`, `finished_at`, `result_imported_at` | Cermin status job AI; `last_seq` menolak status lama (bagian 5.3) |
| `ai_job_recordings` | PK (`ai_job_id`, `recording_id`), `position` | Urutan `upload_ids[]` satu job (mulai 1) |
| `speakers` | `meeting_id`, `label` (`SPK_n`, unik per rapat), `name`, `title`, `user_id`, `merged_into_id`, `talk_time_ms`, `sample_start_ms`, `sample_end_ms`, `suggested_name` | Pemetaan pembicara (KF-09); `suggested_name` dari AI tidak otomatis menjadi `name` |
| `transcript_segments` | `meeting_id`, `seq` (= `segments[].id`, unik per rapat), `start_ms`, `end_ms`, `speaker_id`, `original_speaker_id`, `text_raw`, `text_clean` | Transkrip resmi dari job batch; transkrip live tidak disimpan |
| `topics` | `meeting_id`, `key`, `title`, `start_ms`, `end_ms`, `source` (`agenda`, `detected`, `manual`), `position` | Topik milik rapat, berlaku untuk semua versi (KF-22, KF-23) |
| `minutes` | `meeting_id`, `version` (unik per rapat), `status` (`draft`, `awaiting_signature`, `final`), `created_by`, `revision_note`, `edited_at`, `saved_at` | Satu baris per versi notula (bagian 3.4) |
| `minute_items` | `minute_id`, `lineage_id` (ULID, unik per versi), `section`, `topic_id`, `position`, `text`, `speaker_labels`, `evidence` (JSON `[{segment_seq, quote}]`), `item_keys`, `assignee`, `due_date`, `flagged`, `flag_reason`, `confirmed_by`, `confirmed_at`, `origin_key` | `section = jalannya_rapat` untuk paragraf narasi; bagian lain untuk Rincian. `lineage_id` memasangkan paragraf yang sama antarversi |
| `signatures` | `minute_id`, `user_id`, `role` (`notulis`, `pimpinan`, unik per versi), `image_path`, `signed_at`, `ip`, `user_agent` | Gambar PNG di disk privat (KF-14) |
| `published_documents` | `minute_id` (unik), `meeting_id`, `document_no` (`NTL-000001`, unik), `pdf_path` (`pdf/{meeting_id}/v{versi}.pdf`), `sha256`, `verification_code` (10 karakter, null bila QR mati), `published_at` | Satu dokumen per versi final; FK `restrictOnDelete` |
| `glossary_terms` [C] | `term` (unik), `note` | Dikirim ke AI per job lewat `GlossaryTerm::forAiJob()` (KF-13) |
| `app_settings` [C] | `key` (PK), `value` (JSON) | Kunci `instansi.*`, `penandatangan.default`, `retensi.audio_hari`; nilai bawaan ditanam migrasi dari `Settings::DEFAULTS` |
| `activity_log` | `log_name`, `description`, `event`, `subject_*`, `causer_*`, `properties` | `spatie/laravel-activitylog` untuk log audit (KNF-08) |
| `personal_access_tokens` | `tokenable_*`, `name`, `token`, `abilities`, `last_used_at`, `expires_at` | Token Sanctum API KF-17 (ability `minutes:read`) |
| `notifications` | `notifiable_*`, `type`, `data`, `read_at` | Pemberitahuan pemrosesan AI selesai atau gagal |
| `sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens` | bawaan Laravel | Driver `database` untuk sesi, cache, dan antrean (ADR-003) |

Pemetaan nama tabel ke ERD SRS (ROLE_A_WEB.md B6.7): `meetings` = rapat, `recordings` = rekaman (menyimpan `ai_upload_id`, bukan berkas), `speakers` = pembicara, `transcript_segments` = segmen_transkrip, `minutes` = notula, `minute_items` = butir_notula (narasi dengan `section = jalannya_rapat`, tindak lanjut dengan `section = tindak_lanjut`), `signatures` = tanda_tangan, `published_documents` = dokumen_final, `glossary_terms` = glosarium, `activity_log` = log_audit.

Perbedaan implementasi terhadap B6.7: `ai_jobs.recording_id` diganti tabel penghubung `ai_job_recordings` (satu job dapat memakai beberapa unggahan, kontrak 2.1); `ai_jobs.last_seq`, `minutes.edited_at`/`saved_at`, `minute_items.lineage_id`, `speakers.merged_into_id`, dan `transcript_segments.original_speaker_id` ditambahkan oleh migrasi lanjutan; tabel `notifications` ditambahkan untuk pemberitahuan AI.

### 3.3 Status rapat

```mermaid
stateDiagram-v2
    [*] --> scheduled: MeetingForm / QuickMeeting
    scheduled --> processing: AiJobStarter
    failed --> processing: proses ulang atau AiJobRetry
    processing --> failed: job gagal (AiJobSync, AiJobFailures)
    processing --> draft_ready: AiResultImporter
    draft_ready --> awaiting_signature: MinuteSigning::submit
    awaiting_signature --> draft_ready: minta revisi / tarik pengajuan
    awaiting_signature --> final: MinutePublishing
    final --> draft_ready: MinuteRevision::start
```

Nilai `recording` ada di enum dan diterima `AiJobStarter` dan `AiJobSync` sebagai status asal, tetapi saat ini tidak ada kode yang mengisinya.

### 3.4 Versi notula dan penguncian final (KF-12, KNF-06)

- **Impor.** `AiResultImporter` membuat versi 1 berisi draf asli AI yang langsung dibekukan (`saved_at` terisi) dan versi 2 sebagai versi kerja.
- **Versi kerja.** Notula aktif (`meetings.current_minute_id`) berstatus `draft` dengan `saved_at` kosong. Hanya versi ini yang boleh disunting (`MeetingPolicy::editMinute`, dijaga lagi di `MinuteEditing`, `MinuteReview`, dan `TopicEditing` lewat `MinuteNotEditable`). Simpan otomatis mengubahnya langsung dan menandai `edited_at`.
- **Simpan versi.** `MinuteVersions::save` membekukan versi kerja lalu menyalin seluruh butir, termasuk konfirmasi dan `lineage_id`, ke versi berikutnya. `MinuteVersions::restore` memulihkan isi versi tersimpan ke versi kerja; bila versi kerja sudah berubah, ia disimpan dulu sebagai versi agar tidak ada suntingan yang hilang. `VersionComparison` memasangkan butir lewat `lineage_id`.
- **Tanda tangan.** `MinuteSigning::submit` membekukan versi kerja menjadi `awaiting_signature`. Minta revisi atau tarik pengajuan membatalkan tanda tangan versi itu dan membuka versi kerja baru.
- **Final.** `MinutePublishing` mengubah versi menjadi `final` setelah PDF dan `published_documents` tersimpan. Versi final tidak pernah diubah; `MinuteRevision::start` menyalinnya ke versi kerja baru yang harus ditandatangani ulang dan terbit dengan nomor dokumen baru. Dokumen lama tetap bisa diunduh.

### 3.5 Berkas di luar basis data

Tanda tangan, logo, dan PDF disimpan di disk `local` (`storage/app/private`) dan hanya disajikan lewat signed URL 15 menit (bagian 8.4). Audio hanya ada di layanan AI.

## 4. Rancangan aplikasi web [A]

### 4.1 Lapisan

| Lapisan | Lokasi | Isi |
|---|---|---|
| Rute | `apps/web/routes/web.php`, `api.php`, `admin.php`, `verify.php`, `settings.php`, `console.php` | Lihat 4.2 |
| Komponen Livewire | `app/Livewire/` | Tipis: validasi masukan, otorisasi, panggil service domain |
| Domain | `app/Domain/Notulensi/` | Logika inti yang dapat dipindah ke SIGAP: `Services/`, `Ai/`, `Pdf/`, `Formatters/`, `Signing/`, `Schema/`, `Events/`, `Exceptions/`. Domain tidak bergantung pada Livewire, view, atau HTTP masuk (dipaksakan `tests/Unit/Domain/DomainArchitectureTest.php`) |
| Model dan enum | `app/Models/`, `app/Enums/` | Eloquent; status sebagai enum PHP |
| Otorisasi | `app/Policies/MeetingPolicy.php`, gate `admin`, middleware `EnsureUserHasRole` dan `EnsureUserIsActive` | Bagian 4.4 |
| Antrean dan perintah | `app/Jobs/`, `app/Listeners/`, `app/Console/Commands/` | Bagian 4.5 |
| Dukungan | `app/Support/` | `Settings` [C], `Pdf/DomPdfRenderer`, `TrustedHosts` |
| Peramban | `resources/js/` | `ai-upload/` (unggah bertahap), `recording/` (perekam, antrean IndexedDB, PCM live), `signing/` (kanvas), `penjaga-navigasi.js` |

### 4.2 Rute

| Rute | Penangan | Akses |
|---|---|---|
| `GET /dashboard` | `Dashboard\MeetingList` | login |
| `GET /meetings/create`, `GET /meetings/{meeting}/edit` | `Meetings\MeetingForm` | `can:create`, `can:update` |
| `POST /meetings/rekam-sekarang` | `QuickMeetingController` | `can:create`, 10 per menit |
| `GET /meetings/{meeting}` | `Meetings\MeetingShow` (berisi `RecordingPanel`) | `can:view` |
| `GET /meetings/{meeting}/editor` | `Editor\NarrativeEditor` (berisi `TranscriptPanel`, `TopicManager`) | `can:view`; aksi lewat `editMinute` |
| `GET /meetings/{meeting}/versi` | `Editor\VersionCompare` | `can:view` |
| `GET /meetings/{meeting}/speakers` | `Editor\SpeakerMapping` | `can:view` |
| `GET /meetings/{meeting}/sign` | `Signing\SignMinute` | `can:view`; aksi lewat `sign`, `requestRevision`, `withdrawSubmission` |
| `GET /meetings/{meeting}/document/{dokumen?}` | `MeetingDocumentController` | middleware `signed` (15 menit) |
| `GET /signatures/{ttd}`, `GET /profile/signature` | `SignatureImageController` | middleware `signed` |
| `GET /pemberitahuan` | `Notifications\NotificationIndex` | login |
| `/admin/users`, `/admin/settings`, `/admin/glossary`, `/admin/api-tokens` [C] | `Admin\*` | gate `admin` |
| `GET /v/{code}`, `POST /v/{code}/check` [C] | `VerificationController` | publik, 30 per menit per IP |
| `POST /api/internal/ai/callback` | `Api\AiCallbackController` | HMAC, 120 per menit |
| `GET /api/v1/meetings/{meeting}/minutes` | `Api\MeetingMinutesController` | Sanctum `abilities:minutes:read`, 60 per menit per token |

### 4.3 Integrasi layanan AI (`app/Domain/Notulensi/Ai/`)

| Kelas | Peran |
|---|---|
| `AiServiceClient` | Klien REST server → AI dengan Bearer `AI_API_KEY`: status dan hapus unggahan, buat job, status, hasil, retry |
| `AiTokenIssuer` | Menerbitkan JWT HS256 (`sub` = `meeting_id`, `scope`, `iat`, `exp` paling lama 15 menit) dengan `AI_JWT_SECRET`; ditulis dengan `hash_hmac` tanpa dependensi |
| `AiPublicUrl` | URL AI untuk peramban (`AI_PUBLIC_URL`, opsional per host lewat `AI_PUBLIC_URL_BY_HOST`) |
| `AiJobStarter` | `prepare()` membuat `ai_jobs` dari rekaman `ready`; `submit()` mengirim `POST /v1/jobs` dengan `Idempotency-Key` `sinora-ai-job-{meeting_id}-{ai_jobs.id}`, glosarium, meta rapat, dan `callback_url` |
| `AiJobSync` | Menerapkan status dari callback (`apply`) atau polling (`refresh`), mengabaikan `seq` yang tidak lebih besar dari `last_seq`, lalu mengimpor hasil (`importResult`) |
| `AiJobRetry` | `POST /v1/jobs/{job_id}/retry` untuk job gagal (KF-21) |
| `CallbackSignature` | Memeriksa `X-Sinora-Signature` atas `timestamp + "." + body` dan menolak selisih waktu lebih dari 5 menit |
| `PlaybackUrl` | URL pemutar job (`/v1/jobs/{id}/playback`) atau unggahan dengan token scope `playback` |
| `AiJobFailures`, `AiJobNotifier`, `AiErrorLabel`, `StageLabel`, `ProcessingEstimate` | Penandaan gagal, pemberitahuan, label galat dan tahap berbahasa Indonesia, perkiraan sisa waktu |
| `ServerUploader` | Unggah dari server untuk uji integrasi dan operator (`sinora:ai-unggah`); jalur produksi dari peramban |

Hasil AI divalidasi terhadap `ai_result.schema.json` lewat `Schema\ContractSchemas`, yang membaca salinan skema di `apps/web/resources/contracts/` (dijaga `tests/Unit/ContractCopiesTest.php`).

### 4.4 Kebijakan akses

`MeetingPolicy`: notulis hanya rapat yang ia catat atau buat, pimpinan hanya rapat yang ia pimpin, administrator semua (KNF-03). Daftar dasbor memakai aturan yang sama lewat `Meeting::visibleTo()`. Kemampuan lain: `editMinute` (versi kerja saja), `manageRecordings`, `deleteRecordings`, `submitForSignature`, `sign`, `requestRevision`, `withdrawSubmission`, `publish`, `revise`. Administrator ditentukan gate `admin` (peran admin dan akun aktif). `EnsureUserIsActive` mengakhiri sesi akun yang dinonaktifkan.

### 4.5 Antrean, perintah, dan jadwal

Tidak ada pekerja antrean yang terus hidup (ADR-003). Cron menjalankan `schedule:run` tiap menit, dan `routes/console.php` menjadwalkan:

| Jadwal | Perintah | Fungsi |
|---|---|---|
| Tiap menit | `sinora:ai-sinkron` | Polling job `queued`/`running` dan job `succeeded` yang belum diimpor (cadangan callback) |
| Tiap menit | `queue:work --stop-when-empty --max-time=50` | Mengosongkan antrean `database`: `ProcessRecording` (kirim job, coba ulang galat sementara) dan `PublishMinute` (penerbitan PDF, paling banyak tiga percobaan) |
| 02.00 WITA | `sinora:purge-recordings` [C] | Retensi audio (KNF-07); zona `Asia/Makassar` dipasang di jadwal, jadi tidak bergantung zona waktu server maupun `timezone` aplikasi (UTC di `config/app.php`) |

Perintah operator lain: `sinora:ai-unggah`, `sinora:ai-proses`, `sinora:impor-hasil-ai`. Event `MinuteSignaturesCompleted` didengar `QueueMinutePublication` yang mengantrekan `PublishMinute`.

### 4.6 Service domain

| Service | Fungsi | Kebutuhan |
|---|---|---|
| `AiResultImporter` | AiResult 2.0 → pembicara, segmen, topik, versi 1 dan 2. Memeriksa yang tidak bisa diungkapkan skema (id berurutan mulai 1, rujukan valid, rapat dan job cocok); pelanggaran menolak seluruh hasil | KF-07 s.d. KF-11 |
| `MinuteReview` | Konfirmasi bagian bertanda; Salin Teks dan pengajuan terkunci selama masih ada yang belum dikonfirmasi | KF-11, KF-24, KNF-21 |
| `MinuteEditing` | Ubah teks (dengan pemeriksaan teks yang diharapkan), tindak lanjut, tambah, hapus, urutkan | KF-12, KNF-17 |
| `MinuteVersions`, `VersionComparison` | Simpan, pulihkan, dan bandingkan versi | KF-12 |
| `SpeakerMapping` | Nama dan jabatan per label, gabung, pisah, pindah segmen | KF-09 |
| `TopicEditing` | Ubah nama, gabung, pisah topik | KF-23 |
| `MinuteSigning` | Ajukan, tanda tangan (PNG divalidasi `Signing\SignatureImage`), simpan ke profil, minta revisi, tarik | KF-14 |
| `MinutePublishing` | Nomor dokumen, kode verifikasi, `NotulaPdfData` tervalidasi kontrak, render DomPDF, SHA-256, status final | KF-15, KF-16, KNF-06 |
| `MinuteRevision` | Versi revisi dari notula final | KNF-06 |
| `QuickMeeting` | Rapat mendadak tanpa formulir ("Rekam Sekarang") | KNF-25 |

### 4.7 Formatter Salin Teks dan API

- `Formatters\SigapTextFormatter` (KF-24): teks polos tanpa Markdown atau HTML, satu paragraf per baris bernomor `1. ...`, label `SPK_n` diganti nama lewat `SpeakerNames`, spasi dirapikan (termasuk U+00A0). Bentuk tanpa nomor juga disediakan sampai IS-14 diputuskan.
- `Formatters\SigapMinutesPayload` (KF-17): `meeting_id`, `status`, `versi`, `nomor_dokumen`, `diterbitkan_pada`, `rapat` (field formulir SIGAP: `nama_acara`, `hari_tanggal`, `waktu_pelaksanaan`, `tempat`, `pimpinan_rapat`, `nama_notulis`, `keterangan_ringkas_peserta`), dan `jalannya_rapat` (`teks` sama persis dengan Salin Teks, `paragraf` sebagai larik). Dokumentasi OpenAPI dibuat Scribe di `docs/api/`.

### 4.8 Penerbitan PDF

`PublishMinute` memanggil `MinutePublishing::publish()`: data dari `Pdf\NotulaPdfDataFactory` (kop dan logo dari pengaturan, jalannya rapat dengan nama pembicara, tanda tangan sebagai data URI, QR dari `Pdf\QrCode` ke `APP_URL/v/{kode}` bila `SINORA_VERIFIKASI_QR` aktif), divalidasi terhadap `notula_pdf_data.schema.json`, dirender view `pdf.notula` [C] oleh `Support\Pdf\DomPdfRenderer`, lalu disimpan di `pdf/{meeting_id}/v{versi}.pdf` beserta SHA-256-nya. Penerbitan aman diulang: notula yang sudah terbit mengembalikan dokumennya.

## 5. Rancangan layanan AI [B]

Rincian operasional ada di `services/ai/README.md` dan `services/ai/docs/arsitektur.md`; bagian ini merangkumnya.

### 5.1 Proses

| Komponen | Proses | Fungsi |
|---|---|---|
| `ai-api` | `uvicorn sinora_ai.api.main:app` (`127.0.0.1:8100` pada deploy systemd) | REST unggahan, job, hasil, pemutar, WebSocket live (`sinora_ai/api/`) |
| `ai-worker` | `python -m sinora_ai.worker.run` | Satu worker (kunci Redis `sinora:worker:lock`), satu job sekaligus, memegang GPU |
| Redis | `redis:7-alpine` (`127.0.0.1:6390` pada deploy systemd) | Antrean RQ, kunci worker, penanda sesi live `sinora:live:active` |
| Ollama | layanan lokal | LLM, hanya dipanggil worker |

Mode diatur `SINORA_AI_MODE` (`mock` atau `real`) dan `SINORA_AI_JOBS_BACKEND` (`mock` atau `pipeline`). Mesin yang tidak disebut di `SINORA_AI_REAL_ENGINES` memakai stub dengan peringatan `Tahap <nama> masih stub`, sehingga CI dan mode mock tidak pernah memuat model. Mode mock (`sinora_ai/mock/`) berpindah tahap sesuai kontrak dan memakai fixture; judul berawalan `[fail]` menggagalkan percobaan pertama untuk menguji retry.

### 5.2 Pipeline

Orchestrator `sinora_ai/pipeline/orchestrator.py` menjalankan tahap berurutan dari `sinora_ai/pipeline/stages.py`. Model bawaan di `services/ai/configs/default.yaml` (ADR-002); penggantian lewat berkas konfigurasi kandidat di `configs/candidates/` atau variabel lingkungan tanpa mengubah kode (KNF-27).

| Tahap | Keluaran | Mesin bawaan | Kode galat |
|---|---|---|---|
| `normalize` | WAV 16 kHz mono, durasi, `playback.mp3` job; gabungan beberapa unggahan | ffmpeg | `AUDIO_NOT_FOUND`, `AUDIO_DECODE_FAILED`, `AUDIO_TOO_LONG` |
| `diarize` | giliran `SPK_1..n`, waktu bicara, sampel | pyannote `speaker-diarization-community-1` | `DIARIZATION_FAILED` |
| `transcribe` | `segments[]` bercap waktu, opsional `low_confidence` | faster-whisper `large-v3-turbo` `int8_float16`, VAD Silero; tanpa konteks antar-potongan | `STT_FAILED` |
| `clean` | `text_clean` (aturan `textproc`, logat, glosarium; perapian LLM mati bawaan) | aturan | peringatan |
| `segment` | `topics[]` dari agenda, atau deteksi otomatis bila agenda kosong | embedding `BAAI/bge-m3`, LLM | peringatan |
| `extract` | `items[]` berbukti kutipan persis (`extract_v2`) | Ollama `qwen3.5:9b` | `LLM_UNAVAILABLE` |
| `compose` | `narrative[]` per topik (`narrative_v2`), cek fakta baru, pemeriksa konsistensi `gemma4:12b` | Ollama | `LLM_UNAVAILABLE` |
| `validate` | AiResult tervalidasi skema, penandaan bukti, saran nama pembicara | - | `LLM_INVALID_OUTPUT` |

Prinsip yang dijaga kode (`sinora_ai/textproc/`): kutipan bukti disalin persis, butir atau paragraf tanpa bukti valid atau dengan fakta baru diberi `flagged: true`, `assignee` dan `due_date` hanya bila diucapkan, dan glosarium tidak dipakai sebagai prompt ASR.

### 5.3 Checkpoint, status, dan callback

- Setiap tahap menulis `jobs/{job_id}/stage_<tahap>.json` secara atomik. Retry (KF-21) melewati tahap yang checkpoint-nya valid, dengan `job_id` yang sama.
- Sebelum tahap berjalan, `job.json` diperbarui (`status`, `stage`, `progress` berbobot waktu dari `pipeline/progress.py`, `seq` naik termasuk lintas retry) dan callback `job.progress` diantrekan; akhir job mengirim `job.succeeded` atau `job.failed`.
- `sinora_ai/callback.py` menandatangani callback dengan HMAC (`AI_CALLBACK_SECRET`). Callback hanya best effort; web juga melakukan polling.
- Status job disimpan di berkas, bukan Redis; Redis hanya membawa pesan "jalankan job_id". `Idempotency-Key` disimpan di `idempotency/` agar tahan restart.

### 5.4 Manajemen VRAM (`sinora_ai/gpu.py`)

Urutan muat pyannote, lalu ASR, lalu LLM; model dilepas sebelum tahap GPU berikutnya. LLM tetap termuat selama tahap LLM berurutan dan dilepas dengan `keep_alive: 0` setelah `compose` dan saat job gagal. VRAM dicatat sebelum dan sesudah tiap tahap. Selama ada sesi live nyata, worker menunda mulai job baru.

### 5.5 Unggahan dan pemutar (`sinora_ai/uploads/`)

`POST /v1/uploads`, `PUT .../parts/{n}` (bagian 8 MiB, idempoten), `POST .../complete` (validasi ffprobe, batas total 4 jam, sha256, MP3 pemutar dibuat di latar). Status `receiving`, `ready`, `failed`, `deleted`; unggahan `receiving` yang basi dibersihkan (`uploads/cleanup.py`). Pemutar MP3 64 kbps mendukung Range, per unggahan dan per job. `DELETE /v1/uploads/{id}` menghapus audio dan turunannya, sedangkan hasil teks tetap.

### 5.6 Transkrip live (`sinora_ai/live/`, `api/routes_live.py`)

WebSocket `/v1/live` dengan JWT scope `live`. Peramban mengirim frame PCM16LE 16 kHz mono 250 ms. Mode real dengan ASR nyata memakai faster-whisper `small` `int8` (`live.segmenter.LiveSegmenter`): `partial` sekitar tiap `live.partial_interval_ms` (1000 ms) dan `final` setelah hening `live.final_silence_ms` (700 ms). Mode mock memakai naskah tetap. Transkrip live hanya pratinjau dan tidak disimpan.

### 5.7 Antarmuka web dan layanan AI

Sumber kebenaran: `contracts/openapi/ai-service.yaml` dan `contracts/schemas/` (kontrak 2.2.0).

| Endpoint | Pemanggil | Autentikasi |
|---|---|---|
| `GET /v1/health` | siapa saja | tanpa |
| `POST /v1/uploads`, `GET /v1/uploads/{id}`, `PUT .../parts/{n}`, `POST .../complete` | peramban | JWT scope `upload` (header Bearer); `GET` juga oleh server web dengan `AI_API_KEY` |
| `GET /v1/uploads/{id}/playback`, `GET /v1/jobs/{id}/playback` | peramban | JWT scope `playback` lewat `?token=` |
| `DELETE /v1/uploads/{id}` | server web (retensi) | Bearer `AI_API_KEY` |
| `POST /v1/jobs` (header `Idempotency-Key`), `GET /v1/jobs/{id}`, `GET /v1/jobs/{id}/result`, `POST /v1/jobs/{id}/retry` | server web | Bearer `AI_API_KEY` |
| `wss://.../v1/live` | peramban | JWT scope `live` lewat `?token=`, diperiksa saat koneksi dibuka |
| `POST {APP_URL}/api/internal/ai/callback` | worker AI | `X-Sinora-Timestamp` dan `X-Sinora-Signature` (HMAC-SHA256 dengan `AI_CALLBACK_SECRET`), toleransi 5 menit |

JWT berumur paling lama 15 menit untuk semua scope, diterbitkan web (`RecordingPanel::tokenUnggah()`, `tokenLive()`, `PlaybackUrl`) setelah memeriksa hak pengguna atas rapat. Galat token dibedakan `401 token_expired` (minta token baru lalu lanjutkan dari `received_parts`) dan `401 token_invalid`. CORS dan `Origin` WebSocket hanya menerima `APP_URL`.

## 6. Rancangan antarmuka pengguna [A]

UI memakai Livewire 4, Flux (tier gratis), dan Tailwind 4 (ADR-004); aset dibangun sebelum rilis. Semua teks berbahasa Indonesia (KNF-23).

| Layar | Komponen dan view | Isi utama |
|---|---|---|
| Masuk | Fortify, `livewire/auth/login` | Email dan kata sandi, dua faktor opsional |
| Dasbor | `Dashboard\MeetingList` | Daftar rapat sesuai peran dengan kolom mengikuti daftar dokumen SIGAP, lencana status (`components/meeting-status-badge`), tombol Rekam Sekarang |
| Formulir rapat | `Meetings\MeetingForm` | Label mengikuti formulir SIGAP bagian "A. Informasi Rapat"; wajib: acara, tanggal, waktu mulai, tempat, pimpinan |
| Halaman rapat | `Meetings\MeetingShow`, `Meetings\RecordingPanel` | Informasi rapat, modal pelengkap data Rekam Sekarang, panel Rekaman: pemberitahuan perekaman (KNF-10), rekam langsung dengan transkrip live, unggah berkas (`.mp3,.m4a,.wav,.ogg,.webm,.mp4`), tombol Proses dan Lanjutkan, progres tahap (`components/ai-stepper`) dengan `wire:poll.5s` dan perkiraan sisa waktu, dokumen yang pernah terbit, buat versi revisi |
| Editor Jalannya Rapat | `Editor\NarrativeEditor`, `TranscriptPanel`, `TopicManager` | Paragraf bernomor dan tab Rincian di kiri, transkrip di kanan (KA-03), pemutar audio; klik paragraf menyorot segmen buktinya; bagian bertanda dengan tombol konfirmasi; simpan otomatis; Simpan versi; Salin Teks; Ajukan tanda tangan |
| Pemetaan pembicara | `Editor\SpeakerMapping` | Label, waktu bicara, cuplikan audio, nama dan jabatan dari pengguna terdaftar, saran AI, atau ketikan; gabung dan pindah segmen |
| Bandingkan versi | `Editor\VersionCompare` | Perbedaan per kata (`VersionComparison` dengan `Formatters\WordDiff`), pulihkan versi |
| Tanda tangan | `Signing\SignMinute` | Pratinjau versi yang diajukan, daftar penanda tangan, kanvas `signature_pad` atau tanda tangan tersimpan, pimpinan menandatangani di perangkat notulis setelah memasukkan kata sandi, minta revisi, tarik pengajuan, status terbit (`wire:poll.5s`), terbitkan ulang |
| Pemberitahuan | `Notifications\NotificationIndex` | Pemrosesan AI selesai atau gagal |
| Admin [C] | `Admin\UserIndex`, `UserForm`, `SettingsForm`, `GlossaryIndex`, `ApiTokenIndex` | Pengguna (nonaktifkan, tautan aktivasi), kop dan logo, penanda tangan bawaan, retensi audio, glosarium dengan impor dan ekspor CSV, token API ditampilkan sekali dan dapat dicabut |
| Verifikasi [C] | `resources/views/verify/` | Publik, hanya metadata dokumen; unggah PDF untuk dicocokkan SHA-256-nya (berkas tidak disimpan) |

Perilaku peramban: unggahan dan perekaman dilanjutkan setelah gangguan (`resources/js/ai-upload/`, `resources/js/recording/antrean.js`), dan `penjaga-navigasi.js` meminta konfirmasi sebelum `wire:navigate` memutus perekaman atau unggahan yang sedang berjalan.

## 7. Templat PDF [C]

Meniru halaman notula SIGAP (catatan rapat mitra 2 bagian 5) dengan kop mandiri; DomPDF, tata letak tabel, gambar data URI. Data dari `NotulaPdfData` 2.0.

## 8. Infrastruktur dan deployment [C]

### 8.1 Lingkungan

| Lingkungan | Web | Layanan AI | Berkas |
|---|---|---|---|
| Pengembangan | Native di laptop (PHP, Node untuk build aset) | `ai-mock` (tanpa GPU) | `infra/docker-compose.yml` profil `dev` |
| Uji rilis | Container PHP ala shared hosting + cron | `ai-mock` | profil `shared-hosting-like` |
| Demo dan gladi | Shared hosting atau container uji | PC RTX 3060 tim lewat tunnel HTTPS | `infra/docker-compose.gpu.yml` |
| Produksi | Shared hosting Brida (IS-09) | Server GPU mitra atau sewa di Indonesia (IS-10) | panduan instalasi |

### 8.2 Batasan host web
PHP 8.3 dan MySQL saja. Tanpa Redis, Node, Chromium, ffmpeg, Docker, atau proses yang terus hidup. Antrean, cache, dan sesi driver `database`; cron `schedule:run` tiap menit; aset Vite dibangun sebelum rilis. Batas unggah PHP kecil tidak menjadi masalah karena audio tidak melewati web.

### 8.3 Konfigurasi dan rahasia
Variabel di `infra/env/.env.example` (B6.1). Sejak kontrak 2.1 ada tiga rahasia terpisah: `AI_API_KEY` (Bearer web → AI), `AI_JWT_SECRET` (JWT peramban → AI), dan `AI_CALLBACK_SECRET` (HMAC callback AI → web). `APP_URL` adalah satu-satunya origin CORS layanan AI. Rahasia dibuat `infra/scripts/gen-secrets.sh` dan tidak pernah di-commit.

### 8.4 Penyimpanan
| Data | Lokasi | Akses |
|---|---|---|
| Audio, MP3 pemutar, checkpoint, hasil | Layanan AI (`SINORA_AI_DATA_DIR`) | Token playback AI ≤ 15 menit; retensi lewat `DELETE /v1/uploads/{id}` |
| Tanda tangan, PDF | Web `storage/app/private` | Signed URL 15 menit |
| Data rapat, transkrip, narasi | MySQL | Policy per peran |

### 8.5 CI
`ci-web`, `ci-ai`, `ci-contracts` (`contracts/validate.sh`), `ci-infra` (compose, image ala hosting, gen-secrets), `ci-eval`. Tiga yang pertama menjadi status check wajib `main`.

### 8.6 Cadangan dan pemulihan (KNF-18)
Prosedur lengkap ada di `docs/manual/pemulihan.md`; skrip `infra/scripts/backup.sh` dan `infra/scripts/restore.sh`.

| Isi cadangan | Berkas | Keterangan |
|---|---|---|
| Basis data MySQL web | `db.sql.gz` | `mysqldump --single-transaction`; kredensial dari `.env` Laravel lewat berkas sementara ber-izin 600 |
| `storage/app/private` (tanda tangan, PDF, logo) | `storage.tar.gz` | |
| Teks layanan AI (`jobs/*/`, `idempotency/`) | `ai-data.tar.gz` | Opsional (`--ai-data`); audio (`uploads/`, `*.wav`, `*.mp3`, dan format audio lain) tidak ikut karena dihapus retensi (KNF-07) |
| Checksum | `SHA256SUMS` | Diperiksa `restore.sh` sebelum menimpa apa pun |

- **Jadwal:** cron harian pukul 02.00 WITA; jam cron mengikuti zona waktu server, jadi di server UTC tulis `0 18 * * *` (cPanel atau crontab di hosting; Task Scheduler atau cron untuk PC demo dengan `--compose`). Tidak dicadangkan: `.env` dan rahasia, kode, model AI.
- **Rotasi:** satu folder `sinora-YYYYMMDD-HHMMSS` per cadangan di `backups/daily/`, salinan hari Minggu di `backups/weekly/`; disimpan 7 harian dan 4 mingguan (`KEEP_DAILY`, `KEEP_WEEKLY`, `WEEKLY_DAY`). Salinan mingguan diunduh ke penyimpanan kantor Brida, bukan layanan cloud publik.
- **Pemulihan:** `php artisan down`, `restore.sh` (periksa checksum, konfirmasi `PULIHKAN` atau `--yes`, menimpa basis data dan storage), `php artisan migrate --force`, `php artisan optimize:clear`, `php artisan up`, lalu periksa satu notula final dan PDF-nya.
- **Uji:** `infra/tests/backup-restore.sh` dijalankan `ci-infra` (cadangkan, ubah, pulihkan, periksa kembali; cadangan rusak ditolak; rotasi; mode hosting; audio tidak ikut). Uji pemulihan manual dijadwalkan Pekan 12 (M5) dan dicatat di tabel `docs/manual/pemulihan.md`, yang saat ini masih kosong.

### 8.7 Risiko terbuka: skema kontrak di host web
Web memvalidasi hasil AI terhadap `contracts/schemas/ai_result.schema.json` (B6.4), dan tes web membaca skema serta fixture dari `contracts/` di root repo. Di shared hosting hanya isi `apps/web` yang diunggah, sehingga folder `contracts/` **tidak tersedia** saat produksi.

- **Arah solusi:** saat build rilis, skema yang dipakai saat runtime disalin ke dalam `apps/web` (misalnya `apps/web/resources/contracts/`), dan kode membaca path itu lewat satu konfigurasi, bukan path relatif ke root repo. Fixture tetap hanya untuk tes.
- **Keputusan:** diambil bersama A saat `ImportAiResult` (M1), lalu dicatat di ADR bila mengubah proses rilis.
- **Status (Desember 2026):** diselesaikan. Skema dan fixture runtime disalin ke `apps/web/resources/contracts/`, dibaca `App\Domain\Notulensi\Schema\ContractSchemas`, dan dijaga `tests/Unit/ContractCopiesTest.php`.
- **Deteksi:** profil `shared-hosting-like` hanya memasang `apps/web`, sehingga validasi skema yang masih merujuk `contracts/` di root gagal di sana sebelum rilis.

## 9. Keamanan dan privasi [A, B, C]
Autentikasi, peran, sesi 30 menit, JWT 15 menit, HMAC, signed URL, log audit, pemrosesan AI lokal (KNF-01), UU 27/2022.

## 10. Rancangan pengujian dan evaluasi [C]
Tes unit dan fitur per komponen, E2E Playwright terhadap profil `dev`, uji profil `shared-hosting-like`, evaluasi kualitas (`eval/`, KNF-19 s.d. KNF-22), gladi dan uji mitra.

## 11. Keterlacakan

Matriks kebutuhan dari `docs/srs/kebutuhan.md` ke bagian SDD, kode, dan tes, per 8 Desember 2026. Konvensi path: diawali `app/`, `resources/`, `routes/`, `config/`, `lang/`, atau `tests/Feature/`, `tests/Unit/` relatif ke `apps/web/`; diawali `sinora_ai/`, `configs/`, atau `tests/unit/`, `tests/integration/` relatif ke `services/ai/`; selain itu relatif ke root repo. Nama kelas tanpa path mengikuti tabel di bagian 4. "Belum ada tes" berarti tidak ada tes otomatis yang memeriksa kebutuhan itu.

### 11.1 Kebutuhan fungsional

| ID | Bagian | Kode utama | Tes |
|---|---|---|---|
| KF-01 | 4.2, 6 | Fortify (`app/Providers/FortifyServiceProvider.php`), `livewire/auth/login` | `tests/Feature/Auth/AuthenticationTest.php` |
| KF-02 | 4.4 | `app/Policies/MeetingPolicy.php`, `app/Http/Middleware/EnsureUserHasRole.php`, gate `admin` | `tests/Feature/Auth/RoleAccessTest.php`, `tests/Feature/Meetings/MeetingPolicyTest.php`, `tests/Feature/Layout/AdminMenuTest.php` |
| KF-03 | 3.2, 6 | `app/Livewire/Meetings/MeetingForm.php` | `tests/Feature/Meetings/MeetingFormTest.php` |
| KF-04 | 5.5, 6 | `resources/js/recording/perekam.js`, `resources/js/recording/pengirim.js`, `resources/js/ai-upload/uploader.js`, `sinora_ai/api/routes_uploads.py` | `resources/js/recording/pengirim.test.js`, `resources/js/ai-upload/uploader.test.js`, `tests/Feature/Meetings/RecordingPanelTest.php`, `tests/unit/test_uploads.py` |
| KF-05 | 5.6, 6 | `resources/js/recording/pcm.js`, `resources/js/recording/pcm-worklet.js`, `sinora_ai/api/routes_live.py`, `sinora_ai/live/` | `resources/js/recording/pcm.test.js`, `tests/unit/test_live.py`, `tests/unit/live/test_segmenter.py`, `tests/unit/live/test_live_real.py` |
| KF-06 | 5.5, 6 | `resources/views/livewire/meetings/recording-panel.blade.php`, `sinora_ai/uploads/media.py` | `tests/Feature/Meetings/RecordingPanelTest.php`, `tests/unit/test_media.py` |
| KF-07 | 5.2 | `sinora_ai/pipeline/transcribe.py`, `sinora_ai/engines/faster_whisper_engine.py` | `tests/unit/test_transcribe_stage.py`, `tests/unit/engines/test_faster_whisper_engine.py`, `tests/integration/test_engines_gpu.py` (GPU, tidak di CI) |
| KF-08 | 5.2 | `sinora_ai/engines/pyannote_diarizer.py`, `sinora_ai/textproc/speakers.py` | `tests/unit/textproc/test_speakers.py`, `tests/integration/test_engines_gpu.py` (GPU) |
| KF-09 | 4.6, 6 | `app/Domain/Notulensi/Services/SpeakerMapping.php`, `app/Livewire/Editor/SpeakerMapping.php` | `tests/Feature/Editor/SpeakerMappingTest.php` |
| KF-10 | 5.2 | `sinora_ai/pipeline/extract.py`, `sinora_ai/pipeline/compose.py`, `sinora_ai/textproc/narrative.py` | `tests/unit/test_extract_compose.py`, `tests/unit/textproc/test_narrative.py`, `tests/unit/test_regresi.py`, `tests/Feature/Domain/AiResultImporterTest.php` |
| KF-11 | 4.6, 5.2 | `sinora_ai/textproc/evidence.py`, `MinuteReview`, `app/Livewire/Editor/NarrativeEditor.php` | `tests/unit/textproc/test_evidence.py`, `tests/Feature/Domain/MinuteReviewTest.php`, `tests/Feature/Editor/NarrativeEditorTest.php` |
| KF-12 | 3.4, 4.6 | `MinuteEditing`, `MinuteVersions`, `VersionComparison`, `app/Livewire/Editor/VersionCompare.php` | `tests/Feature/Domain/MinuteEditingTest.php`, `tests/Feature/Domain/MinuteVersionsTest.php`, `tests/Feature/Editor/VersionCompareTest.php` |
| KF-13 | 5.2, 6 | `app/Livewire/Admin/GlossaryIndex.php`, `GlossaryTerm::forAiJob()`, `sinora_ai/textproc/glossary.py` | `tests/Feature/Admin/GlossaryTest.php`, `tests/Feature/Ai/AiJobStarterTest.php`, `tests/unit/textproc/test_glossary.py`, `tests/unit/test_clean_stage.py` |
| KF-14 | 4.6, 6 | `MinuteSigning`, `app/Livewire/Signing/SignMinute.php`, `resources/js/signing/pad.js` | `tests/Feature/Signing/SignMinuteTest.php`, `tests/Unit/Domain/Notulensi/Signing/SignatureImageTest.php`, `resources/js/signing/crop.test.js`, `e2e/tests/alur-utama.spec.js` |
| KF-15 | 4.8, 7 | `MinutePublishing`, `app/Jobs/PublishMinute.php`, `resources/views/pdf/notula.blade.php` | `tests/Feature/Publishing/PublishMinuteTest.php`, `tests/Feature/Pdf/NotulaTemplateTest.php`, `tests/Unit/Domain/Notulensi/Pdf/NotulaPdfDataTest.php`, `e2e/tests/alur-utama.spec.js` |
| KF-16 | 4.8, 6 | `app/Domain/Notulensi/Pdf/QrCode.php`, `app/Domain/Notulensi/Pdf/VerificationCode.php`, `app/Http/Controllers/VerificationController.php` | `tests/Feature/Publishing/PublishMinuteTest.php`, `tests/Feature/Verify/VerificationPageTest.php`, `e2e/tests/alur-utama.spec.js` |
| KF-17 | 4.2, 4.7 | `app/Http/Controllers/Api/MeetingMinutesController.php`, `app/Domain/Notulensi/Formatters/SigapMinutesPayload.php`, `docs/api/` | `tests/Feature/Api/MeetingMinutesApiTest.php`, `tests/Feature/Api/ApiDocsTest.php`, `tests/Feature/Admin/ApiTokenTest.php` |
| KF-18 | - | Dihapus dari rencana revisi 0.4 | - |
| KF-19 | 6 | `app/Livewire/Admin/UserIndex.php`, `app/Livewire/Admin/UserForm.php` | `tests/Feature/Admin/UserManagementTest.php`, `tests/Feature/Auth/InactiveUserTest.php` |
| KF-20 | 6, 7 | `app/Livewire/Admin/SettingsForm.php`, `app/Support/Settings.php` | `tests/Feature/Admin/SettingsFormTest.php`, `tests/Unit/Support/SettingsTest.php` |
| KF-21 | 4.3, 5.3 | `app/Domain/Notulensi/Ai/AiJobRetry.php`, `sinora_ai/pipeline/orchestrator.py` | `tests/Feature/Ai/AiJobRetryTest.php`, `tests/unit/test_jobs.py`, `tests/unit/test_pipeline.py` |
| KF-22 | 5.2 | `sinora_ai/pipeline/segment.py`, `sinora_ai/textproc/topics.py` | `tests/unit/test_segment_stage.py`, `tests/unit/textproc/test_topics.py` |
| KF-23 | 4.6 | `TopicEditing`, `app/Livewire/Editor/TopicManager.php` | `tests/Feature/Editor/TopicEditingTest.php` |
| KF-24 | 4.7 | `app/Domain/Notulensi/Formatters/SigapTextFormatter.php`, `MinuteReview::sigapText()` | `tests/Unit/Domain/Notulensi/Formatters/SigapTextFormatterTest.php`, `tests/Feature/Domain/MinuteReviewTest.php`, `tests/Feature/Editor/NarrativeEditorTest.php` |

### 11.2 Kebutuhan non-fungsional

| ID | Bagian | Kode atau konfigurasi | Tes |
|---|---|---|---|
| KNF-01 | 2.1, 5 | Semua model lokal (`configs/default.yaml`, Ollama lokal) | Belum ada tes otomatis; verifikasi inspeksi |
| KNF-02 | 3.2 | Cast `hashed` di `app/Models/User.php`, hasher bawaan Laravel (bcrypt, `BCRYPT_ROUNDS`) | Tidak langsung: `tests/Feature/Settings/SecurityTest.php` (memeriksa `Hash::check`) |
| KNF-03 | 4.4 | `MeetingPolicy`, `Meeting::visibleTo()` | `tests/Feature/Meetings/MeetingPolicyTest.php`, `tests/Feature/Meetings/MeetingListTest.php` |
| KNF-04 | 4.2, 8.4 | Middleware `signed` di `routes/web.php`, `PlaybackUrl`, `sinora_ai/api/auth.py` | `tests/Feature/Publishing/PublishMinuteTest.php`, `tests/Feature/Signing/SignMinuteTest.php`, `tests/unit/test_auth.py` |
| KNF-05 | 8.3 | `SESSION_LIFETIME=30` di `apps/web/.env.example` dan `infra/env/.env.example` | `tests/Feature/ShellCompatibilityTest.php` (hanya nilai di `.env.example`) |
| KNF-06 | 3.4 | `MeetingPolicy::editMinute`, `MinuteRevision`, `MinutePublishing` | `tests/Feature/Publishing/MinuteRevisionTest.php`, `tests/Feature/Domain/MinuteVersionsTest.php` |
| KNF-07 | 4.5, 5.5 | `app/Console/Commands/PurgeRecordings.php`, `SettingsForm` (`retensi.audio_hari`), `MeetingPolicy::deleteRecordings` | `tests/Feature/Console/PurgeRecordingsTest.php`, `tests/Feature/Meetings/RecordingDeleteTest.php`, `tests/Feature/Admin/SettingsFormTest.php` |
| KNF-08 | 3.2 | `activity()` di service domain, Livewire admin, dan `MeetingMinutesController` | `tests/Feature/Admin/AdminAuditLogTest.php`, `tests/Feature/Database/AuditAndTokenTablesTest.php`; aktivitas masuk, gagal masuk, dan keluar lewat `app/Listeners/RecordAuthActivity.php` (`tests/Feature/Auth/AuthAuditLogTest.php`) |
| KNF-09 | 4.2 | `app/Livewire/Admin/ApiTokenIndex.php`, limiter `api-minutes` di `app/Providers/AppServiceProvider.php` | `tests/Feature/Admin/ApiTokenTest.php`, `tests/Feature/Api/MeetingMinutesApiTest.php` |
| KNF-10 | 6 | `RecordingPanel::setujuiPerekaman()`, `resources/js/recording/perekam.js` | `tests/Feature/Meetings/RecordingPanelTest.php` (persetujuan tercatat di log audit) |
| KNF-11 | 4 | Pencegahan lazy loading di `app/Providers/AppServiceProvider.php` | Diukur: 131/131 halaman ≤ 2 detik (#117) dan p95 86 ms di bawah beban (`eval/results/20261208_kinerja.md`); belum ada uji otomatis di CI |
| KNF-12 | 5.6 | `sinora_ai/live/segmenter.py` (`partial_interval_ms`, `final_silence_ms`) | Belum ada uji jeda; `tests/unit/test_live.py` hanya alur pesan |
| KNF-13 | 5.2, 5.4 | `sinora_ai/pipeline/progress.py`, `app/Domain/Notulensi/Ai/ProcessingEstimate.php` | `eval/scripts/report.py`; ukuran 19,1 menit untuk audio 59,7 menit tercatat di `services/ai/CHANGELOG.md` dan diulang C: 19 menit 3 detik untuk 59 menit 44 detik (`eval/results/20261208_kinerja.md`); `tests/unit/test_progress.py`, `tests/Unit/Domain/Notulensi/Ai/ProcessingEstimateTest.php` |
| KNF-14 | 5.5 | `MAX_DURATION_MS` di `sinora_ai/config.py` | `tests/unit/test_uploads.py`, `tests/unit/test_kontrak_21.py` (`audio_too_long`) |
| KNF-15 | 4.5 | Antrean `database`, pemrosesan di mesin AI terpisah | `eval/scripts/uji_beban.py` (`eval/tests/test_uji_beban.py`); 10 pengguna saat pemrosesan berjalan: 0 gagal, p95 86 ms (`eval/results/20261208_kinerja.md`) |
| KNF-16 | 6 | `resources/js/recording/antrean.js`, `resources/js/recording/pengirim.js` | `resources/js/recording/pengirim.test.js` |
| KNF-17 | 3.4, 6 | `NarrativeEditor` (simpan otomatis paling lama tiap 30 detik), `MinuteEditing` (`edited_at`) | `tests/Feature/Domain/MinuteEditingTest.php`, `tests/Feature/Editor/NarrativeEditorTest.php` |
| KNF-18 | 8.6 | `infra/scripts/backup.sh`, `infra/scripts/restore.sh`, `docs/manual/pemulihan.md` | `infra/tests/backup-restore.sh` (`ci-infra`); uji pemulihan manual belum dicatat |
| KNF-19 | 10 | `eval/scripts/metrics/wer.py` | `eval/tests/test_metrics.py` (skrip metrik); pengukuran pada data uji Brida belum ada |
| KNF-20 | 10 | `eval/scripts/metrics/items.py` | `eval/tests/test_metrics.py`; pengukuran belum ada |
| KNF-21 | 4.6, 10 | `MinuteReview` (kunci bagian bertanda), `eval/scripts/metrics/quality.py` | `tests/Feature/Domain/MinuteReviewTest.php`, `tests/Feature/Domain/AiResultImporterTest.php` |
| KNF-22 | 10 | `eval/scripts/metrics/quality.py` | Penilaian manusia; belum dilaksanakan |
| KNF-23 | 6 | `lang/id.json`, `lang/id/`, teks view berbahasa Indonesia | `tests/Feature/TranslationKeysTest.php`, `tests/Feature/ErrorPagesTest.php`, `tests/Feature/ServerValidationMessagesTest.php` |
| KNF-24 | 10 | - | Uji kegunaan manual; belum dilaksanakan |
| KNF-25 | 6 | `app/Domain/Notulensi/Services/QuickMeeting.php`, tombol Rekam Sekarang di dasbor | `tests/Feature/Meetings/QuickMeetingTest.php` |
| KNF-26 | 8.1 | `infra/docker-compose.yml`, `infra/docker-compose.gpu.yml`, `infra/README.md` | `ci-infra` (validasi compose, profil `dev` dan `shared-hosting-like`) |
| KNF-27 | 5.2 | `configs/default.yaml`, `configs/candidates/`, `sinora_ai/engines/factory.py` | `tests/unit/test_pipeline_config.py`, `tests/unit/engines/test_factory.py` |
| KNF-28 | 8.5 | Pint preset `laravel` (`apps/web/pint.json`), PHPStan, Ruff (aturan `E`, `W`), mypy | `ci-web`, `ci-ai` |
| KNF-29 | - | `docs/api/` (OpenAPI dari Scribe), `docs/manual/`, `services/ai/docs/`, SDD ini | `tests/Feature/Api/ApiDocsTest.php`; panduan pengguna di `docs/manual/panduan-pengguna.md`; video tutorial belum ada |
