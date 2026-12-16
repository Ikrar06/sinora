# Panduan Orang A: Web Engineer (Laravel)

**Proyek:** SINORA, Sistem Notulensi Rapat Otomatis · Project 2 RPL · Mitra Brida Kota Makassar
**Peran:** Pemilik aplikasi web Laravel di `apps/web/` (kecuali bagian milik C di B2)
**Cara pakai:** simpan file ini sebagai `docs/roles/ROLE_A_WEB.md`. Bagian A1 sampai A12 khusus untuk kamu; Bagian Bersama (B1 sampai B8) di akhir file sama untuk seluruh tim.
**Revisi:** disesuaikan dengan rapat mitra 2 (25 September 2026), kontrak 2.0, ADR-002, dan ADR-003.

---

## A1. Ringkasan tanggung jawab

Kamu membangun semua yang dilihat dan disentuh pengguna, kecuali modul admin, templat PDF, dan halaman verifikasi (milik C), serta semua hal AI (milik B). Web harus berjalan di **shared hosting** (ADR-003): tanpa Node, Chromium, ffmpeg, Redis, Docker, atau GPU di host web. Audio tidak pernah melewati web; browser mengunggahnya langsung ke layanan AI.

| Area | Kebutuhan SRS |
|---|---|
| Autentikasi, peran, sesi | KF-01, KF-02, KNF-02, KNF-05 |
| Data rapat (termasuk keterangan ringkas peserta) | KF-03 (UC-02) |
| Penerbit token AI (JWT) dan unggah langsung ke AI | KF-06 (UC-04), B6.2 |
| Perekaman browser ke AI + transkrip live (UI) | KF-04, KF-05, KNF-10, KNF-12 (sisi UI), KNF-16 |
| Integrasi AI: dispatch, callback, polling, impor hasil, retry | KF-07, KF-08, KF-10, KF-21 (sisi web), UC-05 |
| Editor Jalannya Rapat + tab Rincian + grounding + versi + autosave | KF-10 (tampilan), KF-11 (tampilan), KF-12, KF-23, KNF-17, KNF-21 |
| Salin Teks siap tempel ke SIGAP | KF-24 |
| Pemetaan pembicara | KF-09 (UC-06) |
| Tanda tangan notulis (pimpinan opsional) + minta revisi | KF-14 (UC-08) |
| Penerbitan PDF DomPDF, hash, kode QR | KF-15 (render), KF-16, KNF-06 |
| API baca-saja untuk integrasi | KF-17, KA-10, KNF-09 |
| Keamanan akses berkas, audit log | KNF-03, KNF-04, KNF-08 |
| Kinerja halaman | KNF-11, KNF-15 |
| Kode siap pindah ke SIGAP | Rapat mitra 2 (keputusan g), `docs/integrasi-sigap.md` |

Yang **bukan** tugasmu: modul admin (pengguna, pengaturan, glosarium, token API), templat PDF, halaman verifikasi publik, perintah retensi audio, lingkungan compose dan CI, evaluasi. Semua itu milik C. Seluruh isi `services/ai/` milik B. **Tidak dibangun di SINORA:** undangan, daftar hadir, dan dokumentasi foto (tetap di SIGAP).

## A2. Path milikmu

- `apps/web/**` kecuali path milik C:
  - `resources/views/pdf/**`
  - `resources/views/verify/**`, `app/Http/Controllers/VerificationController.php`
  - `app/Livewire/Admin/**`, `resources/views/livewire/admin/**`
  - `app/Models/GlossaryTerm.php`, `app/Models/AppSetting.php`, `app/Support/Settings.php`
  - migrasi `*glossary*` dan `*app_settings*`
  - `app/Console/Commands/PurgeRecordings.php`
- `contracts/**` bersama B (setiap perubahan wajib disetujui kalian berdua).

Yang kamu **sediakan untuk C** (dependensi C terhadapmu, jangan sampai terlambat):

| Untuk C | Target | Titik tunggu |
|---|---|---|
| Layout dasar Livewire + komponen UI dasar + model `User` dengan kolom peran | Hari 3 M1 (Pekan 3) | T4 |
| Migrasi `published_documents` + model `PublishedDocument` | Akhir Pekan 3 | T5 |
| Kelas DTO `App\Domain\Notulensi\Pdf\NotulaPdfData` 2.0 (B6.5) | M0 | - |
| Klien AI untuk `DELETE /v1/uploads/{id}` yang dipakai perintah retensi C | Pekan 7 | - |
| Dokumentasi API dari Scribe | Pekan 13 | T11 |

## A3. Setup lingkungan lokal

Kamu **tidak butuh GPU**. Selama M0 sampai M1 kamu memakai AI mode mock.

1. Pasang PHP 8.3+, Composer, Node.js LTS (hanya untuk membangun aset di mesin pengembang dan CI, **bukan** di server), dan GitHub CLI (`gh`). Tidak perlu ffmpeg, Redis, atau Chromium.
2. Clone repo.
3. Jalankan layanan pendukung dari compose milik C: `docker compose -f infra/docker-compose.yml --profile dev up` (MySQL + mock AI). Profil `shared-hosting-like` dipakai untuk uji sebelum rilis (T13).
   - Sebelum compose C siap, jalankan MySQL sendiri, lalu mock AI dengan `uvicorn` dari `services/ai` (`SINORA_AI_MODE=mock`).
4. Di `apps/web`: `cp .env.example .env`, isi variabel B6.1 (`APP_URL`, `AI_SERVICE_URL`, `AI_PUBLIC_URL`, `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET`, `AI_CALLBACK_URL`; ketiga rahasia sama dengan `infra/.env` dari `gen-secrets.sh`), set `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`, lalu `composer install`, `npm install`, `php artisan key:generate`, `php artisan migrate --seed`, `composer run dev`.
5. Berkas lokal web (tanda tangan, PDF) disimpan di disk `local` (`storage/app/private`). Tidak ada volume bersama dan tidak ada `SINORA_DATA_DIR` di web.

## A4. Skema basis data (milikmu, kecuali tabel C)

Buat semua migrasi berikut di M0 sampai awal M1 agar B6.7 terpenuhi dan C tidak menunggu. Gunakan ULID untuk `meetings.id`. Tambahkan tabel bawaan Laravel untuk driver `database`: `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `sessions`.

| Tabel | Kolom penting |
|---|---|
| `users` | bawaan starter kit + `role` enum(`notulis`,`pimpinan`,`admin`), `nip` nullable, `jabatan` nullable, `is_active` bool default true, `signature_path` nullable |
| `meetings` | `id` ulid, `title` (nama acara), `date`, `start_time`, `time_label` nullable (mis. "08.30 WITA - Selesai"), `location`, `agenda` text nullable, `participants` json nullable, `participants_summary` string nullable (keterangan ringkas peserta), `chair_name` string nullable (pimpinan rapat, teks bebas seperti SIGAP), `chair_user_id` FK users nullable (jika pimpinan ikut menandatangani), `secretary_user_id` FK users (notulis), `require_chair_signature` bool default false, `status` enum B6.7, `current_minute_id` nullable, `created_by`, timestamps |
| `recordings` | `id`, `meeting_id`, `source` enum(`live`,`upload`), `ai_upload_id` unique, `filename`, `mime`, `size_bytes` nullable, `duration_ms` nullable, `sha256` nullable, `upload_status` enum(`receiving`,`ready`,`failed`,`deleted`), `playback_ready` bool, `purged_at` nullable (diisi perintah retensi milik C), timestamps. **Tidak ada** path berkas dan tidak ada tabel `recording_chunks` |
| `ai_jobs` | `id`, `meeting_id`, `recording_id`, `external_job_id`, `status`, `stage` (string, bukan enum, agar tahap baru tidak merusak), `progress` decimal, `error_code`, `error_message`, `started_at`, `finished_at`, `result_imported_at` nullable, timestamps |
| `speakers` | `id`, `meeting_id`, `label` (SPK_n), `name` nullable, `title` nullable, `user_id` nullable, `talk_time_ms`, `sample_start_ms`, `sample_end_ms`, `suggested_name` nullable |
| `transcript_segments` | `id`, `meeting_id`, `seq` (id segmen dari AI), `start_ms`, `end_ms`, `speaker_id` nullable, `text_raw`, `text_clean`; index(`meeting_id`,`seq`) |
| `topics` | `id`, `meeting_id`, `key` (T1), `title`, `start_ms`, `end_ms`, `source` enum, `position` |
| `minutes` | `id`, `meeting_id`, `version` int, `status` enum, `created_by` nullable (null = sistem), `revision_note` nullable, timestamps; unique(`meeting_id`,`version`) |
| `minute_items` | `id`, `minute_id`, `section` enum B6.7 (termasuk `jalannya_rapat`), `topic_id` nullable, `position`, `text`, `speaker_labels` json, `evidence` json (`[{segment_seq, quote}]`), `item_keys` json nullable (untuk paragraf: `item_ids` dari AI), `assignee` nullable, `due_date` nullable, `flagged` bool, `flag_reason` nullable, `confirmed_by` nullable, `confirmed_at` nullable, `origin_key` nullable (`I1` atau nomor paragraf dari AI) |
| `signatures` | `id`, `minute_id`, `user_id`, `role` enum(`notulis`,`pimpinan`), `image_path` (disk privat), `signed_at`, `ip`, `user_agent` |
| `published_documents` | `id`, `minute_id` unique, `meeting_id`, `document_no` unique (mis. `NTL-000123`), `pdf_path` (disk privat), `sha256`, `verification_code` unique nullable (10 karakter acak huruf besar + angka; null bila QR belum aktif), `published_at` |
| `activity_log` | dari `spatie/laravel-activitylog` |
| `personal_access_tokens` | dari Sanctum |

Model dan relasi: `Meeting hasMany Recording, Speaker, TranscriptSegment, Topic, Minute, AiJob`; `Minute hasMany MinuteItem, Signature; hasOne PublishedDocument`. Buat factory dan seeder demo (satu rapat berisi data dari `contracts/fixtures/ai_result.example.json`, termasuk `narrative`) supaya C dan dosen bisa melihat UI tanpa AI.

## A5. Rute dan komponen

**Rute web (autentikasi wajib kecuali dicatat):**

| Rute | Komponen | UC |
|---|---|---|
| `/login`, `/forgot-password` | starter kit | UC-01 |
| `/dashboard` | `Livewire\Dashboard\MeetingList` (filter status, cari) | - |
| `/meetings/create`, `/meetings/{id}/edit` | `Livewire\Meetings\MeetingForm` (field mengikuti SIGAP, A6.9) | UC-02 |
| `/meetings/{id}` | `Livewire\Meetings\MeetingShow` dengan tab: Unggah/Rekam, Proses, Jalannya Rapat, Rincian, Pembicara, Tanda Tangan, Dokumen | - |
| `/meetings/{id}/upload` | `Livewire\Recording\Uploader` + modul JS `resources/js/ai-upload/` | UC-04 |
| `/meetings/{id}/record` | `Livewire\Recording\Recorder` + modul JS `resources/js/recorder/` | UC-03 |
| `/meetings/{id}/editor` | `Livewire\Editor\NarrativeEditor` (tampilan utama) + tab `Livewire\Editor\ItemsTab` | UC-07 |
| `/meetings/{id}/speakers` | `Livewire\Editor\SpeakerMapping` | UC-06 |
| `/meetings/{id}/sign` | `Livewire\Signing\SignMinute` | UC-08 |
| `/meetings/{id}/document` | unduh PDF final lewat signed URL | UC-09 |

**Rute internal (web, sesi + CSRF kecuali dicatat):**

| Rute | Fungsi |
|---|---|
| `POST /meetings/{id}/ai-token` | Terbitkan JWT `{sub: meeting_id, scope, exp ≤ 15 menit}` setelah cek policy; respons `{token, expires_at, ai_url}` (B6.2) |
| `POST /api/internal/meetings/{id}/recordings` | Catat unggahan baru `{ai_upload_id, source, filename, mime, size_bytes}` |
| `POST /api/internal/meetings/{id}/recordings/{rec}/completed` | Browser melapor complete; web memeriksa `GET /v1/uploads/{id}` ke AI, menyimpan `duration_ms`, `sha256`, lalu dispatch `ProcessRecording` |
| `POST /api/internal/ai/callback` | Callback dari AI (tanpa sesi, verifikasi HMAC) |

Tidak ada rute web untuk menerima potongan audio atau menyajikan audio; pemutar mengambil `GET {AI_PUBLIC_URL}/v1/uploads/{id}/playback?token=` dengan token scope `playback`.

**API baca-saja (`/api/v1`, Sanctum, throttle 60/menit per token, KF-17):**

| Rute | Fungsi |
|---|---|
| `GET /api/v1/meetings/{id}/minutes` | Metadata rapat (nama field mengikuti SIGAP) + `jalannya_rapat` sebagai teks bernomor dan larik, status, versi, waktu terbit |

Webhook ke SIGAP (KF-18) **ditunda** sebagai pengembangan lanjutan.

## A6. Detail teknis per fitur

### A6.1 Unggah langsung ke AI (KF-06)

- Format yang diterima browser: MP3, M4A, WAV, OGG, WEBM, MP4. Validasi ekstensi dan MIME di browser; validasi isi (ffprobe, batas 4 jam, KNF-14) dilakukan AI saat `complete`.
- Modul `resources/js/ai-upload/`:
  1. Minta token `upload` ke `POST /meetings/{id}/ai-token`.
  2. `POST {ai_url}/v1/uploads`, lalu catat `upload_id` ke web (`/recordings`).
  3. Iris `File` per 8 MiB dan kirim `PUT .../parts/{n}` berurutan dengan progres. Ulang otomatis dengan jeda bertambah saat gagal jaringan.
  4. Saat `401 token_expired`: minta token baru, `GET /v1/uploads/{id}`, lanjutkan hanya bagian yang belum ada di `received_parts`. Unggahan juga bisa dilanjutkan setelah halaman dimuat ulang selama berkas dipilih ulang (UC-04 pengecualian).
  5. `POST .../complete {total_parts}`, lalu lapor ke web (`/completed`).
- Tampilkan galat AI (`audio_decode_failed`, `audio_too_long`, `payload_too_large`) dalam bahasa Indonesia.

### A6.2 Perekaman browser (KF-04, KF-05, KNF-10, KNF-16), prioritas Tinggi (M4)

- Tampilkan **modal pemberitahuan perekaman** sebelum `getUserMedia` (KNF-10). Simpan persetujuan ke audit log.
- `MediaRecorder` dengan `audio/webm;codecs=opus`, `timeslice` 10 detik. Buat unggahan dengan `size_bytes: null`; setiap potongan menjadi satu bagian (`PUT .../parts/{n}`, jauh di bawah 8 MiB).
- Setiap potongan disimpan dulu ke **IndexedDB** (antrean), baru dikirim. Hapus dari IndexedDB setelah AI membalas 200. Kirim ulang otomatis saat `online` kembali atau setelah token diperbarui (KNF-16).
- Jeda/lanjut memakai `pause()`/`resume()` (tetap satu unggahan).
- Jika halaman dimuat ulang saat merekam: selesaikan unggahan lama dengan bagian yang sudah ada, lalu mulai unggahan baru. Pemrosesan beberapa unggahan dalam satu rapat belum ada di kontrak 2.0; catat sebagai isu kontrak 2.1 bila dibutuhkan.
- Pakai **Screen Wake Lock API** dan peringatan `beforeunload` selama merekam. Indikator level suara dari `AnalyserNode`; durasi berjalan.
- **Transkrip live (KF-05, Sedang):** token scope `live`, `AudioWorklet` menurunkan sampel ke 16 kHz, konversi ke Int16, kirim frame 250 ms ke `wss://{AI_PUBLIC_URL}/v1/live` (B6.3). Tampilkan `partial` sebagai teks abu-abu, `final` sebagai teks hitam. Jika WebSocket gagal, perekaman tetap berjalan.
- Saat Hentikan: konfirmasi, tunggu antrean IndexedDB kosong, `complete`, lapor ke web.

### A6.3 Integrasi AI (UC-05)

- Job `ProcessRecording` (antrean `database`, nama `ai`): kumpulkan metadata rapat, `participants_summary`, glosarium (`GlossaryTerm::all()` milik C; sebelum tersedia kirim `[]`), `upload_id`, lalu `POST /v1/jobs`. Simpan `ai_jobs`. Ubah status rapat ke `processing`.
- `AiCallbackController`: verifikasi `X-Sinora-Signature` dengan `hash_equals`. Perbarui `ai_jobs`. Tolak jika tanda tangan salah (401).
- Polling cadangan lewat scheduler (cron `schedule:run` tiap menit): periksa `ai_jobs` yang `running` lebih dari 2 menit tanpa pembaruan. Jika callback tidak dapat menjangkau web, polling menjadi jalur utama.
- `job.succeeded` → job `ImportAiResult`:
  1. `GET /v1/jobs/{id}/result`, validasi terhadap `contracts/schemas/ai_result.schema.json` 2.0 (pakai `opis/json-schema`). Jika tidak valid, tandai gagal dengan `LLM_INVALID_OUTPUT` di sisi web dan catat.
  2. Dalam satu transaksi: buat `speakers`, `transcript_segments`, `topics`, `minutes` versi 1 (`created_by = null`), `minute_items` dengan `section = jalannya_rapat` dari `narrative[]` (urutan `no` → `position`), dan `minute_items` section lain dari `items[]`.
  3. Status rapat `draft_ready`, kirim notifikasi database ke notulis.
- `job.failed` → status `failed`, tampilkan kode galat yang ramah pengguna dan tombol **Proses Ulang** yang memanggil `/retry` (KF-21).
- UI progres: `wire:poll.3s` di tab Proses. Label tahap dipetakan dari **nilai** `stage`, bukan urutan: `normalize` Menormalkan audio, `diarize` Mengenali pembicara, `transcribe` Mentranskripsi, `clean` Membersihkan transkrip, `segment` Membagi topik, `extract` Mengekstrak pokok bahasan, `compose` Menyusun jalannya rapat, `validate` Memvalidasi sumber. Nilai yang tidak dikenal ditampilkan sebagai "Memproses".
- Selama M0 sampai Pekan 5 gunakan **mock AI**. Tulis tes fitur yang memalsukan HTTP AI dengan `Http::fake()` memakai fixture 2.0.

### A6.4 Editor Jalannya Rapat (UC-07, KF-10, KF-11, KF-12, KF-23, KNF-17, KNF-21)

Tampilan utama adalah **Jalannya Rapat**: daftar paragraf bernomor di kiri, transkrip di kanan, pemutar audio di bawah. Tab **Rincian** menampilkan `items[]` per bagian dan topik (pokok pembahasan, keputusan, tindak lanjut, usulan).

- **Grounding per paragraf:** klik paragraf → sorot segmen dari `evidence`, gulir panel transkrip, `wavesurfer.seekTo()` ke `start_ms` segmen pertama, putar. Chip cap waktu di setiap paragraf bisa diklik. Paragraf juga menampilkan tautan ke butir Rincian (`item_keys`).
- Audio pemutar dari `playback` AI dengan token scope `playback`; perbarui token sebelum kedaluwarsa. Jika `playback_ready` masih false, tampilkan "Audio pemutar sedang disiapkan".
- Label `SPK_n` di teks ditampilkan dengan nama hasil pemetaan (fallback "Pembicara n"); teks tersimpan tetap memuat label sampai notulis menyunting.
- **Paragraf dan butir bertanda** (`flagged`): kartu kuning dengan alasan. Aksi: Konfirmasi (isi `confirmed_by`, `confirmed_at`), Sunting, Hapus, atau Tautkan sumber manual (pilih segmen).
- Sunting inline, tambah paragraf, hapus, urutkan ulang (SortableJS). Nomor paragraf dihitung ulang otomatis.
- **Autosave** paling lama setiap 60 detik ke versi kerja (KNF-17). **Simpan versi** eksplisit membuat `minutes` versi baru (salin paragraf dan butir). Bandingkan dua versi dan pulihkan.
- **Topik (KF-23):** ubah nama, gabungkan, pisahkan di tab Rincian.
- **Salin Teks, Ajukan Tanda Tangan, dan Ekspor PDF** dikunci selama ada paragraf atau butir `flagged` yang belum dikonfirmasi. Tampilkan pesan "N bagian belum dikonfirmasi" (KNF-21).
- Semua perubahan tercatat di activity log.

### A6.5 Salin Teks untuk SIGAP (KF-24)

- `App\Domain\Notulensi\Formatters\SigapTextFormatter` mengubah paragraf versi terakhir menjadi teks polos `1. ...\n2. ...` (label pembicara diganti nama, tanpa Markdown atau HTML, spasi rapi).
- Tombol **Salin Teks** memakai Clipboard API dengan cadangan `textarea` + seleksi untuk peramban lama. Tampilkan konfirmasi "Teks disalin".
- Format akhir (nomor + baris baru atau paragraf tanpa nomor) dikonfirmasi lewat uji tempel saat gladi M3 (IS-14); siapkan opsi formatter untuk kedua bentuk.
- Tes unit untuk formatter (nomor, baris baru, karakter khusus, penggantian label).

### A6.6 Pemetaan pembicara (UC-06, KF-09)

- Daftar label dengan total waktu bicara dan tombol putar cuplikan (`sample`, dari playback AI). Tampilkan `suggested_name` sebagai saran yang bisa diterima satu klik.
- Pilih pengguna terdaftar (autocomplete) atau ketik nama dan jabatan.
- **Gabungkan** dua label (pindahkan semua segmen), **pindahkan** satu segmen ke pembicara lain.
- Tidak mengubah teks transkrip.

### A6.7 Tanda tangan (UC-08, KF-14)

- Penanda tangan bawaan dari `Settings::get('penandatangan.default')` = `["notulis"]`. Tanda tangan pimpinan **opsional** per rapat (`require_chair_signature`).
- Kanvas `signature_pad` → PNG → simpan di disk privat `storage/app/private/signatures/`. Opsi pakai tanda tangan tersimpan di profil.
- Tanda tangan di perangkat notulis oleh pimpinan: minta kata sandi penanda tangan (re-auth) sebelum kanvas aktif.
- **Minta Revisi** (pimpinan, jika diaktifkan): isi catatan → status kembali `draft_ready`, tanda tangan versi itu dibatalkan.
- Setelah tanda tangan yang diwajibkan lengkap → job `PublishMinute`.

### A6.8 Penerbitan PDF dengan DomPDF (KF-15, KF-16, KNF-06)

`PublishMinute`:
1. Buat `document_no` dan, bila verifikasi QR aktif (KF-16), `verification_code` unik.
2. Bangun `NotulaPdfData` 2.0 lewat `App\Domain\Notulensi\Pdf\NotulaPdfDataFactory::fromMinute($minute)`: logo dan tanda tangan sebagai data URI, `jalannya_rapat` tanpa nomor dan dengan nama pembicara, QR PNG dari `APP_URL/v/{code}` (`chillerlan/php-qrcode`) atau `verifikasi = null`.
3. Render `pdf.notula` (templat milik C) dengan `barryvdh/laravel-dompdf`, A4, ke disk privat `storage/app/private/pdf/{meeting}/v{n}.pdf`. Coba ulang maksimal 3 kali (UC-09).
4. Hitung SHA-256 berkas, simpan `published_documents`, status `final`.
5. Setelah `final`, semua endpoint perubahan menolak (KNF-06) lewat policy.

Sebelum templat C siap (T6), buat templat placeholder di folder milikmu (`resources/views/pdf-placeholder/`) yang sudah kompatibel DomPDF, dan arahkan lewat konfigurasi `sinora.pdf_view`.

### A6.9 Kode siap pindah ke SIGAP

Mitra ingin bisa mengintegrasikan sendiri ke SIGAP (Laravel). Susun kode supaya modul notulensi bisa dipindah:

- Logika domain di `app/Domain/Notulensi/`: `Services/` (impor hasil AI, versi notula, penerbitan), `Data/` (DTO rapat dan paragraf), `Pdf/` (`NotulaPdfData` 2.0 dan `NotulaPdfDataFactory`, B6.5), `Formatters/` (`SigapTextFormatter`), `Ai/` (klien AI dan penerbit token). Domain tidak bergantung pada Livewire atau view.
- Controller dan komponen Livewire **tipis**: validasi input, panggil service, tampilkan hasil.
- Nama field di formulir, DTO, dan API mengikuti SIGAP:

| SIGAP | Kolom SINORA | Kunci DTO/API |
|---|---|---|
| Nama Acara / Pembahasan Rapat | `meetings.title` | `nama_acara` (PDF: `rapat.judul`) |
| Hari & Tanggal Notulensi | `meetings.date` | `hari_tanggal` |
| Waktu Pelaksanaan Notulensi | `meetings.start_time`, `time_label` | `waktu_pelaksanaan` (PDF: `rapat.waktu`) |
| Tempat / Ruangan Notulensi | `meetings.location` | `tempat` |
| Pimpinan Rapat | `meetings.chair_name` | `pimpinan_rapat` (PDF: `rapat.pimpinan`) |
| Nama Notulis | notulis rapat | `nama_notulis` (PDF: `rapat.notulis`) |
| Keterangan Ringkas Peserta | `meetings.participants_summary` | `keterangan_ringkas_peserta` (PDF: `rapat.peserta`) |
| Catatan Notulensi / Jalannya Rapat | `minute_items` section `jalannya_rapat` | `jalannya_rapat` |

### A6.10 API baca-saja (KF-17, Sedang)

`GET /api/v1/meetings/{id}/minutes` (Sanctum, ability `minutes:read`, throttle 60/menit):

```json
{
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "status": "final",
  "versi": 2,
  "diterbitkan_pada": "2026-09-21T10:41:00+08:00",
  "rapat": {
    "nama_acara": "Rapat Koordinasi Verifikasi Berkas Inovasi",
    "hari_tanggal": "Senin, 21 September 2026",
    "waktu_pelaksanaan": "09.00 WITA - Selesai",
    "tempat": "Ruang Rapat Brida",
    "pimpinan_rapat": "Kepala Bidang",
    "nama_notulis": "Nama Notulis",
    "keterangan_ringkas_peserta": "Kepala Bidang dan staf verifikasi"
  },
  "jalannya_rapat": {
    "teks": "1. Rapat dibuka oleh ...\n2. ...",
    "paragraf": ["Rapat dibuka oleh ...", "..."]
  }
}
```

### A6.11 Keamanan

- Policy per model: notulis hanya rapat yang ia catat atau buat (KNF-03); pimpinan hanya rapat yang ia pimpin; admin semua.
- Endpoint token AI memeriksa policy sebelum menerbitkan JWT; `sub` selalu `meeting_id` rapat itu; masa berlaku paling lama 15 menit.
- Tanda tangan dan PDF hanya lewat **signed route** berlaku 15 menit (KNF-04). Audio tidak pernah disajikan web; token `playback` AI berlaku paling lama 15 menit.
- Throttle login 5 kali, kunci 15 menit (UC-01). Sesi 30 menit tidak aktif (KNF-05, `SESSION_LIFETIME=30`).
- Activity log: masuk, ubah notula, salin teks, tanda tangan, terbit, akses API (KNF-08).
- Tidak ada panggilan ke layanan AI eksternal dari kode web.

### A6.12 Kompatibel shared hosting

- Tidak memakai fitur yang butuh proses panjang, Redis, Node, Chromium, atau ffmpeg di server. Jangan menambah paket Composer yang membutuhkan ekstensi di luar daftar IS-09 tanpa diskusi.
- Aset Vite dibangun di CI atau mesin pengembang; `public/build` ikut dirilis.
- Semua job harus aman dijalankan lewat `queue:work --stop-when-empty` dari scheduler (idempoten, tanpa mengandalkan worker yang terus hidup).
- Jangan bergantung pada `storage:link`; berkas disajikan lewat signed route.
- Setiap fitur Wajib diuji di profil compose `shared-hosting-like` milik C sebelum dianggap selesai.

## A7. Rencana kerja per pekan

### M0 · Pekan 2 (25 Sep s.d. 1 Okt)
- [x] Scaffold Laravel di `apps/web` dengan starter kit Livewire, Tailwind, Pest; driver `database` untuk antrean, cache, dan sesi. *(#11; driver `database` untuk antrean, cache, dan sesi)*
- [x] Review dan setujui kontrak 2.0 bersama B (T2). *(2.0 di #3, 2.1 di #26; tercatat di ADR-001)*
- [x] Kerangka `app/Domain/Notulensi/` dan DTO `NotulaPdfData` 2.0 (B6.5). *(#33; invarian skema di #47)*
- [x] Daftarkan `routes/admin.php` (middleware `auth` + gate `admin`) dan `routes/verify.php` (publik, throttle) milik C di `bootstrap/app.php`; buat file kosongnya agar C tinggal mengisi. *(#39)*
- [x] Rute dev `/dev/pdf-preview` (hanya `APP_ENV=local`) yang me-render view `sinora.pdf_view` dengan DomPDF memakai data dari `resources/views/pdf/_preview_data.php` (file milik C). *(#47)*
- [x] Gate `admin` dan middleware peran. *(#39; `EnsureUserHasRole`, `EnsureUserIsActive`)*
- [x] Pasang Pint, Larastan (level 6), Pest; pastikan `ci-web.yml` milik C hijau. *(#11; ci-web hijau)*
- **Selesai jika:** halaman login jalan, CI hijau, DTO ada di `main`.

### M1 · Pekan 3 (2 s.d. 8 Okt)
- [x] **Hari 1 sampai 3 (prioritas untuk C, T4):** layout aplikasi, navigasi, komponen UI dasar (tombol, kartu, chip, modal, tabel), kolom peran di `users`, policy dasar. *(#11, #48, #53; komponen UI memakai Flux)*
- [x] Semua migrasi A4 + factory + seeder demo dari fixture 2.0 (T5 untuk C di akhir pekan). *(migrasi dan factory #46, seeder demo #52)*
- [x] UC-02 formulir rapat dengan field SIGAP termasuk keterangan ringkas peserta + dasbor daftar rapat (KF-03). *(#53)*
- **Selesai jika:** C bisa membangun modul admin di atas layoutmu; data demo tampil di dasbor.

### M1 · Pekan 4 (9 s.d. 15 Okt)
- [x] Penerbit token AI (`POST /meetings/{id}/ai-token`) dengan tes scope, `sub`, dan masa berlaku. *(#64, #71; `AiTokenIssuer`, diterbitkan lewat aksi Livewire `RecordingPanel`, bukan rute `POST /meetings/{id}/ai-token`)*
- [x] Unggah langsung ke mock AI (KF-06): modul `ai-upload`, lanjut setelah `token_expired`, lapor complete. *(#71, #76; `resources/js/ai-upload/uploader.js`)*
- [x] `ProcessRecording`, callback HMAC, polling cadangan lewat scheduler, UI progres berdasarkan nilai `stage` (T3). *(`ProcessRecording` dan polling #63/#65, UI progres #71, callback HMAC #90 (teruji dengan AI asli))*
- **Selesai jika:** berkas 100 MB terunggah ke mock AI, dapat dilanjutkan setelah token diperbarui, dan job berjalan.

### M1 · Pekan 5 (16 s.d. 22 Okt)
- [x] `ImportAiResult` 2.0 + validasi skema; narasi disimpan sebagai `jalannya_rapat`. *(#52; validasi skema runtime #62)*
- [x] Editor Jalannya Rapat v0 dari hasil impor + tab Rincian; grounding klik → sorot segmen. *(#54; grounding klik → sorot segmen #74)*
- [x] Salin Teks (KF-24) dengan `SigapTextFormatter`. *(#54)*
- [x] Templat placeholder PDF DomPDF. *(templat C #44, render DomPDF #47)*
- **Selesai jika:** alur unggah → mock → narasi tampil di editor → teks tersalin.

### M2 · Pekan 6 (23 s.d. 29 Okt)
- [x] Editor: sunting, tambah, hapus, urutkan, autosave, simpan versi (KF-12, KNF-17). *(#61, #66)*
- [x] Paragraf/butir bertanda + kunci salin, tanda tangan, dan ekspor (KNF-21). *(#54, #73, #78)*
- [x] Integrasi dengan **AI asli** B (T7) di Hari Integrasi; pemutar audio dari playback AI. *(#63, #64, #65, #71, #76; pemutar playback #74; Hari Integrasi lihat ROLE_B_AI.md R8)*
- [x] Integrasi templat PDF v0 dari C (T6). *(#47, #79)*

### M2 · Pekan 7 (30 Okt s.d. 5 Nov)
- [x] Tanda tangan notulis (UC-08, KF-14); pimpinan opsional disiapkan tetapi boleh selesai di M4. *(#78; pimpinan juga selesai)*
- [x] `PublishMinute` dengan DomPDF, SHA-256, `document_no` (KF-15). Unduh PDF (UC-09). Kunci notula final (KNF-06). *(#79; versi revisi setelah final #85)*
- [x] Klien `DELETE /v1/uploads/{id}` untuk perintah retensi C. *(#90 `AiServiceClient::deleteUpload`; perintah retensi `PurgeRecordings` milik C belum)*
- [ ] Uji semua alur Wajib di profil `shared-hosting-like` (T13). *(Sebagian: ci-web memakai ekstensi setara shared hosting, `ShellCompatibilityTest`, demo gabungan #68; uji manual semua alur Wajib belum tercatat)*
- **Selesai jika:** rekaman nyata → narasi → salin → PDF bertanda tangan notulis end-to-end, termasuk di profil mirip shared hosting.

### M3 · Pekan 8 (6 s.d. 12 Nov): MVP + gladi uji mitra
- [ ] Perbaiki bug dari Hari Integrasi. Uji skenario MVP: KF-01, 02, 03, 06, 07, 10, 12, 14, 15, 19, 24. *(Sebagian: perbaikan pascaintegrasi #65, #75, #76; uji skenario MVP belum tercatat)*
- [ ] Gladi uji mitra bersama B dan C: unggah rekaman 60 menit lewat jaringan setara kantor, selesai ≤ 20 menit, sunting, salin, PDF. *(Belum: gladi dengan mitra belum dilakukan)*
- [ ] Siapkan contoh teks hasil salin untuk uji tempel mitra ke SIGAP (IS-14); sesuaikan formatter dari hasilnya. *(Sebagian: formatter bernomor/tanpa nomor #54; contoh teks di `docs/mitra/contoh-uji-tempel-is14.md`, dijaga tes `ContohUjiTempelTest`; penyesuaian menunggu hasil uji tempel mitra)*

### M4 · Pekan 9 s.d. 11 (13 Nov s.d. 3 Des)
- [x] Perekaman browser ke AI (KF-04, KNF-16): MediaRecorder, IndexedDB, uji putus koneksi 10 menit tanpa audio hilang. *(#103, #108, #114. Uji 8 Des: rekam 12 menit dengan 10 menit offline di tengah, 72/72 potongan diterima AI, durasi 719,44 detik sama dengan penghitung 11:59; 60 potongan tertunda terkirim < 30 detik setelah online)*
- [x] Grounding lengkap dengan audio, pemetaan pembicara (KF-09), penyuntingan topik (KF-23), perbandingan versi dan pemulihan. *(grounding dengan audio #74, pemetaan pembicara #77, kelola topik #110, bandingkan dan pulihkan versi #111)*
- [x] Proses ulang (KF-21), notifikasi, pesan galat ramah. *(proses ulang dan pesan galat ramah #84, perkiraan sisa waktu proses, pemberitahuan AI selesai atau gagal #116)*
- [x] Tanda tangan pimpinan opsional + minta revisi. *(#78; `requestRevision` di `SignMinute`)*
- [x] Transkrip live di halaman rekam (KF-05) terhadap WebSocket B. *(#103; sambung ulang otomatis #114)*
- [x] QR verifikasi (KF-16) bila halaman verifikasi C siap. *(QR di PDF #79, halaman `/v/{code}` #91; `SINORA_VERIFIKASI_QR` kini bawaan true)*
- [x] Pakai `Settings` milik C untuk kop, logo, dan penanda tangan (KF-20). *(#78, #79)*
- [x] Kinerja: pastikan 95% halaman ≤ 2 detik (KNF-11), indeks DB, eager loading. *(indeks #46; `preventLazyLoading` dan perbaikan N+1 di PR KNF-11. Ukur 8 Des di demo: 131/131 halaman ≤ 2 detik, p95 260 ms, maks 1,19 detik)*

### M5 · Pekan 12 s.d. 13 (4 s.d. 17 Des)
- [x] API baca-saja `/api/v1/meetings/{id}/minutes` + Sanctum + throttle (KF-17, KNF-09). *(#112: ability `minutes:read`, 60/menit per token, versi terbit terakhir, 409 bila masih ada tanda)*
- [x] Dokumentasi API dengan Scribe → keluaran ke `docs/api/` lewat PR ke C (T11). *(`composer docs:api`; HTML, OpenAPI, dan koleksi Postman di `docs/api/`)*
- [ ] Perbaiki temuan UAT, uji kegunaan, dan uji mitra dengan rekaman contoh.

### M6 · Pekan 14 (18 s.d. 24 Des)
- [ ] Bekukan fitur. Bantu C membuat video tutorial dan manual (tangkapan layar).
- [ ] Latihan demo Expo (mode offline dengan AI lokal).

## A8. Pengujian

- **Pest feature test** untuk setiap rute dan job: otorisasi, penerbitan token (scope, `sub`, `exp`), pencatatan unggahan, verifikasi HMAC, impor fixture 2.0 (narasi + rincian), kunci bertanda, kunci final, throttle API.
- **Unit test**: `NotulaPdfDataFactory` (cocok dengan `notula_pdf_data.schema.json`), `SigapTextFormatter`, pemetaan label tahap, pembuatan kode dokumen.
- **Render PDF:** tes asap DomPDF dengan kedua fixture `notula_pdf_data` (lengkap dan minimal); pastikan teks dapat diekstrak (KA-08).
- `Http::fake()` untuk semua panggilan ke AI; tidak ada tes yang membutuhkan GPU.
- Larastan level 6 dan Pint wajib lulus.
- Uji manual lintas peramban (Chrome, Edge, Firefox) untuk unggah, perekam, dan Salin Teks (KA-01), serta lebar 768 piksel (KA-02).
- Uji di profil compose `shared-hosting-like` sebelum menandai fitur Wajib selesai.

## A9. Deliverable untuk anggota lain

| Kepada | Apa | Kapan |
|---|---|---|
| C | Layout + komponen UI + model User berperan | Hari 3 Pekan 3 |
| C | Migrasi `published_documents` | Akhir Pekan 3 |
| C | Seeder demo 2.0 untuk uji E2E dan dokumentasi | Pekan 4 |
| C | Klien AI untuk retensi (`DELETE /v1/uploads/{id}`) | Pekan 7 |
| C | Keluaran Scribe | Pekan 13 |
| B | Umpan balik kontrak dari sisi konsumen; laporan bug hasil AI via issue | Berkelanjutan |

## A10. Titik tunggu khusus kamu

| Menunggu | Dari | Kapan | Yang dikerjakan sambil menunggu |
|---|---|---|---|
| Pengesahan kontrak 2.0 | A, B | M0 (T2) | Bangun terhadap fixture 2.0 |
| Mock AI dengan `/v1/uploads` dan JWT | B | Akhir M0 (T3) | `Http::fake()` + fixture; stub unggah lokal di tes |
| AI asli | B | Pekan 6 (T7) | Mock |
| Templat PDF DomPDF | C | Pekan 5 (T6) | Templat placeholder milikmu |
| Profil `shared-hosting-like` dan `.env.example` 2.0 | C | Akhir M0 (T13) | Jalankan native dengan driver `database` |
| `Settings` dan `GlossaryTerm` | C | Pekan 4 s.d. 5 | `config('sinora.*')` dan glosarium kosong |

## A11. Prompt Claude Code yang disarankan

**Awal sesi:** tidak perlu memperkenalkan peran lagi karena `CLAUDE.local.md` (salinan `docs/roles/claude-local/CLAUDE.local.A.md`) sudah dimuat otomatis. Cukup mulai dengan skill:
```
/mulai-tugas <nomor issue atau kutip poin checklist dari ROLE_A_WEB.md>
```
Jika skill belum tersedia, tulis: "Baca bagian terkait di docs/roles/ROLE_A_WEB.md, buat branch, susun rencana, lalu tunggu persetujuan saya."

**Contoh tugas Pekan 4:**
```
Implementasikan unggah langsung ke AI sesuai A6.1 dan B6.2: endpoint POST /meetings/{id}/ai-token
(JWT HS256, scope upload, exp 15 menit, cek policy), modul resources/js/ai-upload/ yang membuat unggahan,
mengirim bagian 8 MiB berurutan, melanjutkan dari received_parts setelah 401 token_expired, lalu complete
dan lapor ke web. Tambahkan Pest test untuk token dan pencatatan unggahan. Branch web/ai-upload,
jalankan pint, larastan, dan pest, lalu buka PR dengan ID KF-06.
```

**Contoh tugas Pekan 5:**
```
Implementasikan ImportAiResult untuk AiResult 2.0 (validasi contracts/schemas/ai_result.schema.json),
simpan narrative sebagai minute_items section jalannya_rapat dan items sebagai rincian, lalu tombol
Salin Teks dengan App\Domain\Notulensi\Formatters\SigapTextFormatter (KF-24). Tes dengan Http::fake
memakai contracts/fixtures/ai_result.example.json dan unit test formatter.
```

## A12. Definition of Done

- Fitur sesuai UC dan KF terkait, termasuk alur alternatif dan pengecualian.
- Tes ditulis dan lulus; Pint dan Larastan lulus; CI hijau.
- Berjalan di profil `shared-hosting-like` (tanpa Redis, Node, Chromium, ffmpeg di server).
- Logika domain berada di `app/Domain/Notulensi/`; controller dan komponen tipis.
- Tidak mengubah file milik orang lain dan tidak mengubah kontrak tanpa proses B6.8.
- Tangkapan layar di PR untuk perubahan UI.
- Teks antarmuka berbahasa Indonesia (KNF-23).
- Aksi penting tercatat di activity log.

---

## Bagian Bersama (sama persis di ketiga panduan)

> Bagian ini identik di panduan Orang A, B, dan C. Jika ada perubahan kontrak, ubah di `contracts/` lewat PR dan perbarui bagian ini di ketiga file.

### B1. Ringkasan proyek

SINORA (Sistem Notulensi Rapat Otomatis) adalah aplikasi web untuk Brida Kota Makassar yang mengubah rekaman rapat luring menjadi notula dinas bertanda tangan. Alurnya: notulis membuat rapat, mengunggah (atau merekam) audio langsung ke layanan AI, AI lokal melakukan diarisasi lalu transkripsi, dan menyusun **narasi Jalannya Rapat** bernomor kronologis yang setiap paragrafnya tertaut ke segmen transkrip sumber, beserta rincian terstruktur. Notulis meninjau dan menyunting, lalu **menyalin teks** ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP atau **mengekspor PDF mandiri** bertanda tangan notulis (pimpinan opsional).

Lingkup (rapat mitra 2, 25 September 2026): SIGAP sudah menangani info rapat, undangan, daftar hadir, dokumentasi, dan PDF gabungan. **SINORA hanya mengisi kolom jalannya rapat**; undangan, daftar hadir, dan dokumentasi tidak dibangun di SINORA. Web berjalan di shared hosting (ADR-003) dan layanan AI di mesin GPU terpisah lewat HTTPS. Lihat `docs/mitra/2026-09-25_rapat-mitra-2.md`.

Acuan utama: `docs/srs/SRS_SINORA_v0.4_draf.docx` (revisi 0.4; versi Markdown `docs/srs/SRS_SINORA_v0.4.md`) dan `docs/srs/kebutuhan.md` (kebutuhan KF-01 s.d. KF-24 dan KNF-01 s.d. KNF-29; KF-18 ditunda). Setiap tugas di panduan ini merujuk ID kebutuhan tersebut.

Prinsip yang tidak boleh dilanggar:

1. **Tidak ada layanan AI pihak ketiga.** Audio, transkrip, dan notula hanya diproses di server sendiri (BT-02, KNF-01). Termasuk: jangan pakai Web Speech API browser.
2. **Setiap paragraf narasi dan butir notula wajib punya bukti** (segmen + kutipan persis) atau ditandai untuk dikonfirmasi notulis (KF-11, KNF-21). Tidak ada fakta baru di luar transkrip.
3. **AI hanya menyusun draf; manusia memutuskan.** Notula tidak bisa disalin sebagai final, ditandatangani, atau diekspor selama ada paragraf atau butir bertanda yang belum dikonfirmasi.
4. **Data rapat asli Brida tidak boleh keluar dari perangkat tim** (tidak ke Colab, tidak ke Git, tidak ke cloud).

### B2. Tim dan kepemilikan

| Kode | Peran | Fokus | GitHub |
|---|---|---|---|
| **A** | Web Engineer | Aplikasi Laravel: autentikasi, rapat, unggah dan perekaman ke AI, editor Jalannya Rapat, salin teks, tanda tangan, PDF DomPDF, API baca-saja | @Deryl7 |
| **B** | AI Engineer | Layanan AI Python: unggah dan playback audio, diarisasi, transkripsi, segmentasi topik, ekstraksi, narasi, validasi sumber, transkrip live | @Ikrar06 |
| **C** | Platform, Data, dan QA Engineer | Repo, lingkungan dev dan mirip shared hosting, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, gladi dan UAT | @Yanxe01 |

Kepemilikan path (dipaksakan lewat `.github/CODEOWNERS`):

| Path | Pemilik | Catatan |
|---|---|---|
| `apps/web/**` | A | kecuali baris di bawah |
| `apps/web/resources/views/pdf/**` | C | Templat PDF notula |
| `apps/web/resources/views/verify/**`, `apps/web/app/Http/Controllers/VerificationController.php` | C | Halaman verifikasi publik (UC-10) |
| `apps/web/app/Livewire/Admin/**`, `apps/web/resources/views/livewire/admin/**` | C | Modul admin (UC-12, UC-13) |
| `apps/web/app/Models/GlossaryTerm.php`, `apps/web/app/Models/AppSetting.php`, `apps/web/app/Support/Settings.php` | C | Glosarium dan pengaturan |
| `apps/web/database/migrations/*glossary*`, `*app_settings*` | C | Migrasi milik C |
| `apps/web/app/Console/Commands/PurgeRecordings.php` | C | Retensi audio (KNF-07) lewat `DELETE /v1/uploads/{id}` |
| `apps/web/routes/admin.php`, `apps/web/routes/verify.php` | C | Didaftarkan sekali oleh A di `bootstrap/app.php` |
| `e2e/**` | C | Tes end-to-end Playwright |
| `services/ai/**` | B | Termasuk `services/ai/Dockerfile` |
| `contracts/**` | A **dan** B | Wajib disetujui A dan B |
| `eval/**`, `infra/**`, `docs/**`, `.github/**`, file root | C | |

Aturan: **jangan mengubah file milik orang lain.** Jika perlu, buka issue atau minta lewat PR kecil yang di-review pemiliknya.

### B3. Struktur repo

```
sinora/
├── CLAUDE.md                  # aturan bersama untuk Claude Code (selalu dimuat)
├── CLAUDE.local.md            # PRIBADI, tidak di-commit: peran kamu (salin dari docs/roles/claude-local/)
├── README.md
├── .claude/
│   ├── rules/                 # aturan per folder, dimuat otomatis saat Claude membuka file terkait
│   └── skills/                # alur kerja: /mulai-tugas, /siap-pr
├── .github/
│   ├── CODEOWNERS
│   ├── pull_request_template.md
│   ├── ISSUE_TEMPLATE/
│   └── workflows/             # ci-web.yml, ci-ai.yml, ci-contracts.yml
├── apps/
│   └── web/                   # Laravel (A, sebagian C)
├── services/
│   └── ai/                    # Python FastAPI + worker (B)
├── contracts/                 # kontrak antarkomponen (A + B), sumber kebenaran
│   ├── README.md, CHANGELOG.md, validate.sh
│   ├── openapi/ai-service.yaml
│   ├── schemas/               # ai_job_request, ai_job_status, ai_result, ai_token_claims, upload_*, live_messages, notula_pdf_data
│   └── fixtures/              # contoh valid tiap skema (+ sample_meeting_30s.wav, dibuat B)
├── eval/                      # dataset, anotasi, skrip evaluasi (C)
├── e2e/                       # tes end-to-end Playwright (C)
├── infra/                     # compose dev, lingkungan mirip shared hosting, env contoh, backup (C)
│   ├── docker-compose.yml     # profil dev dan shared-hosting-like (tanpa volume bersama)
│   ├── docker-compose.gpu.yml # layanan AI di mesin GPU
│   ├── docker/                # web.Dockerfile (PHP + ekstensi, tanpa Chromium/Node/ffmpeg)
│   ├── env/.env.example
│   └── scripts/
└── docs/                      # SRS, SDD, ADR, panduan pengguna (C koordinator)
    ├── srs/                   # SRS .docx (resmi), SRS .md (untuk Claude Code), kebutuhan.md (indeks)
    ├── sdd/
    ├── adr/                   # ADR-001 stack, ADR-002 model, ADR-003 shared hosting
    ├── mitra/                 # catatan rapat mitra (tanpa tangkapan layar dan transkrip)
    ├── integrasi-sigap.md     # opsi integrasi ke SIGAP
    ├── roles/                 # tiga panduan ini + README cara kerja + templat CLAUDE.local.md
    └── manual/
```

### B4. Stack dan versi (ADR-001, diperbarui ADR-002, ADR-003, dan ADR-004)

| Area | Pilihan | Alasan singkat |
|---|---|---|
| Web | PHP 8.3+ (platform dikunci 8.3), Laravel 13, Livewire 4 + Flux 2 (tier gratis) + Alpine.js, Tailwind 4, Fortify (registrasi mandiri, verifikasi email, dan passkey dimatikan); starter kit resmi Livewire; aset Vite dibangun sebelum rilis | Selaras dengan SIGAP (Laravel) dan bisa dipasang di shared hosting (BT-01, ADR-003, ADR-004) |
| Target deploy web | Shared hosting: PHP + MySQL, cron `schedule:run` tiap menit. **Tanpa** Node, Chromium, ffmpeg, Redis, Docker, atau GPU di host web | Infrastruktur mitra (rapat mitra 2, IS-09) |
| Basis data | MySQL 8 | Umum dipakai aplikasi Laravel pemda; dapat diganti PostgreSQL bila SIGAP memakai PostgreSQL (IS-03) |
| Antrean, cache, sesi web | Driver `database` Laravel | Tidak ada Redis di shared hosting |
| Antrean AI | Redis + RQ di mesin GPU (hanya layanan AI) | Worker GPU satu proses |
| Audio | Browser mengunggah bertahap langsung ke layanan AI (kontrak 2.0); AI membuat MP3 pemutar | Tidak ada ffmpeg dan volume bersama di web |
| PDF | `barryvdh/laravel-dompdf` | Tanpa Chromium; teks PDF dapat dicari (KA-08); templat memakai tabel |
| QR | `chillerlan/php-qrcode` (keluaran PNG untuk DomPDF) | Ringan, tanpa layanan eksternal |
| Tanda tangan | `signature_pad` (JS) | Kanvas tanda tangan notulis (KF-14) |
| Pemutar audio | `wavesurfer.js` dengan sumber playback AI | Bentuk gelombang + seek presisi untuk grounding |
| Auth browser → AI | JWT HS256 dari web (`firebase/php-jwt`), 15 menit | Browser memanggil AI langsung (B6.2) |
| API | Laravel Sanctum, satu endpoint baca-saja (KF-17) | Webhook (KF-18) ditunda |
| Audit | `spatie/laravel-activitylog` | KNF-08 |
| AI service | Python 3.11+, FastAPI, RQ, `uv` untuk dependensi | |
| Pola pipeline | Diarize-then-transcribe (ADR-002) | Batas pembicara bersih untuk narasi |
| ASR batch | `faster-whisper` + Whisper large-v3-turbo `int8_float16`; penantang Qwen3-ASR-1.7B | ADR-002, antarmuka `AsrEngine` |
| Diarisasi | `pyannote.audio` + `speaker-diarization-community-1` | Unduh sekali dengan token HF, lalu offline |
| VAD | Silero VAD | Gerbang hening/derau sebelum ASR, juga untuk live |
| LLM | Ollama, Qwen3.5-9B Q4 (`think=false`, `num_ctx` 16k); penantang Gemma 4 12B, SEA-LION v4 8B | Structured output JSON schema, `keep_alive: 0` |
| ASR live | faster-whisper `small` + Silero VAD; penantang Qwen3-ASR-0.6B | Pratinjau ringan (KF-05) |
| Embedding | `sentence-transformers` (BGE-M3 atau multilingual-e5) di CPU | Segmentasi topik dan deduplikasi |
| Evaluasi | `jiwer` (WER), `pyannote.metrics` (DER), `nltk` (Pk, WindowDiff) + penilaian narasi | |
| Deploy AI | Docker Compose + NVIDIA Container Toolkit di mesin GPU; demo lewat tunnel HTTPS | ADR-003, KNF-26 |

### B5. Konvensi Git dan PR

- **Alur:** GitHub Flow. `main` selalu bisa dijalankan. Branch dilindungi: wajib PR, minimal 1 review dari pemilik path, CI hijau.
- **Nama branch:** `web/<topik>`, `ai/<topik>`, `plat/<topik>`, `eval/<topik>`, `contract/<topik>`. Contoh: `web/recorder-chunk-upload`.
- **Commit:** Conventional Commits. `feat(web): ...`, `fix(ai): ...`, `chore(infra): ...`, `docs: ...`, `test(eval): ...`. Cantumkan ID kebutuhan jika relevan: `feat(web): editor autosave (KNF-17)`.
- **PR kecil:** target di bawah 400 baris perubahan. Satu PR satu tujuan.
- **Template PR** berisi: ringkasan, ID KF/KNF, cara uji, tangkapan layar (untuk UI), dampak ke kontrak (ya/tidak).
- **Issue dan board:** semua tugas jadi issue di GitHub Projects dengan label `peran:A|B|C`, `kf:KF-xx`, `milestone:M0..M5`. Kolom: Backlog, Pekan Ini, Dikerjakan, Review, Selesai.
- **Rahasia:** `.env`, token Hugging Face, kunci, audio, dan model **tidak pernah** masuk Git.
- **Review:** PR di-review dalam 24 jam. Jika pemilik path berhalangan, reviewer cadangan boleh menyetujui untuk file non-kontrak.

### B6. Kontrak antarkomponen (versi 2.2)

Sumber kebenaran: folder `contracts/` (versi 2.2.0, lihat `contracts/CHANGELOG.md`). Bagian ini ringkasannya; jika berbeda, file di `contracts/` yang berlaku. Validasi semua fixture dengan `contracts/validate.sh`.

#### B6.1 Layanan, lokasi, dan penyimpanan (tanpa volume bersama)

Web dan layanan AI berjalan di mesin berbeda dan **tidak berbagi volume**. Web ditargetkan ke shared hosting pemerintah (ADR-003): PHP + MySQL saja, tanpa ffmpeg, Redis, Node, Chromium, Docker, atau GPU. Layanan AI berjalan di mesin GPU dan diakses lewat HTTPS.

| Layanan | Lokasi | Pemilik | Keterangan |
|---|---|---|---|
| `web` | shared hosting (dev: compose) | A (kode), C (lingkungan) | Laravel; queue dan cache/session memakai driver `database` |
| `web-queue` | cron shared hosting | A, C | `php artisan schedule:run` tiap menit; scheduler menjalankan `queue:work --stop-when-empty` |
| `mysql` | shared hosting | C | |
| `ai-api` | mesin GPU | B | FastAPI: REST, unggah bertahap, playback, WebSocket live |
| `ai-worker` | mesin GPU | B | Worker pemrosesan, satu proses, memegang GPU |
| `redis` | mesin GPU | B | Hanya untuk antrean AI; web tidak memakai Redis |
| `ollama` | mesin GPU | B, C | Hanya diakses `ai-worker` |

Penyimpanan:
- **Audio** (asli, hasil normalisasi, MP3 pemutar) hanya ada di sisi AI, di `SINORA_AI_DATA_DIR`. Web menyimpan `recordings.ai_upload_id`, bukan berkas.
- **Checkpoint dan hasil** pekerjaan ada di sisi AI; web mengambil hasil lewat `GET /v1/jobs/{id}/result` dan menyimpannya di MySQL.
- **Tanda tangan dan PDF** disimpan web di disk lokal `storage/app/private` dan hanya diakses lewat signed URL 15 menit.

Variabel lingkungan:

| Variabel | Dipakai | Contoh |
|---|---|---|
| `APP_URL` | web, AI (satu-satunya origin CORS) | `https://sinora.example.go.id` |
| `AI_SERVICE_URL` | web (server ke AI) | `https://ai.example.go.id` |
| `AI_PUBLIC_URL` | web (dikirim ke browser untuk unggah, playback, dan `wss://.../v1/live`) | `https://ai.example.go.id` |
| `AI_API_KEY` | web, AI | Bearer server web → AI; string acak 64 karakter |
| `AI_JWT_SECRET` | web (menerbitkan), AI (memeriksa) | Kunci HS256 token browser; string acak 64 karakter |
| `AI_CALLBACK_SECRET` | AI (menandatangani), web (memeriksa) | Kunci HMAC callback; string acak 64 karakter |
| `AI_CALLBACK_URL` | web (dikirim ke AI) | `https://sinora.example.go.id/api/internal/ai/callback` |
| `SINORA_AI_MODE` | AI | `real` atau `mock` |
| `SINORA_AI_DATA_DIR` | AI saja | `/var/lib/sinora-ai` |

#### B6.2 REST API layanan AI (pemilik B, klien A)

Spesifikasi lengkap: `contracts/openapi/ai-service.yaml`.

**Autentikasi**
- Tiga rahasia terpisah sejak 2.1 (`AI_SHARED_SECRET` dihapus): satu rahasia yang bocor tidak membuka fungsi lain.
- Server web → AI: `Authorization: Bearer <AI_API_KEY>`.
- Browser → AI: JWT HS256 dengan kunci `AI_JWT_SECRET`, klaim `{ "sub": meeting_id, "scope": "upload" | "live" | "playback", "exp": ... }` (`contracts/schemas/ai_token_claims.schema.json`). Masa berlaku **paling lama 15 menit** untuk semua scope.
- Web menerbitkan token lewat endpoint internal miliknya, `POST /meetings/{meeting}/ai-token` (sesi + CSRF, cek hak atas rapat), isi `{ "scope": "upload" }`, respons `{ "token": "...", "expires_at": "...", "ai_url": "<AI_PUBLIC_URL>" }`.
- Token kedaluwarsa dijawab `401` dengan `error.code = "token_expired"`. Klien meminta token baru lalu mengulang permintaan terakhir. Unggahan dilanjutkan tanpa mengulang bagian yang sudah diterima.
- Token dikirim di header `Authorization: Bearer <jwt>`, kecuali playback (unggahan dan job) dan WebSocket live yang memakai `?token=<jwt>`.
- Galat token dibedakan: `401 token_expired` berarti minta token baru lalu ulangi otomatis; `401 token_invalid` (rusak, tanda tangan salah, lebih dari 15 menit, atau Bearer server salah) tidak diulang otomatis. `403 token_scope` dan `403 forbidden_meeting` untuk scope atau rapat yang salah.
- CORS layanan AI hanya mengizinkan origin `APP_URL`.

| Metode | Path | Auth | Fungsi |
|---|---|---|---|
| `GET` | `/v1/health` | - | `{ "status": "ok", "mode": "real|mock", "device": "cuda|cpu", "version": "..." }` |
| `POST` | `/v1/uploads` | JWT `upload` | Mulai unggahan `{meeting_id, filename, mime, size_bytes|null}` → `UploadStatus` (`part_size_bytes: 8388608`) |
| `GET` | `/v1/uploads/{id}` | JWT `upload` atau `AI_API_KEY` | `UploadStatus`, termasuk `received_parts` untuk melanjutkan. Unggahan terhapus: 200 `status: deleted`, `received_parts: []`, `received_bytes: 0`, `duration_ms` dan `sha256` tetap |
| `PUT` | `/v1/uploads/{id}/parts/{n}` | JWT `upload` | Bagian biner ke-n (mulai 1, maks 8 MiB), idempoten |
| `POST` | `/v1/uploads/{id}/complete` | JWT `upload` | `{total_parts}` → gabung, ffprobe, tolak lebih dari 4 jam, `status: ready`, `duration_ms`, `sha256`. Byte tidak sama dengan `size_bytes`: `422 size_mismatch` |
| `GET` | `/v1/uploads/{id}/playback?token=` | JWT `playback` | MP3 64 kbps hasil konversi AI, mendukung `Range`; `409 playback_not_ready` sebelum `playback_ready` |
| `DELETE` | `/v1/uploads/{id}` | `AI_API_KEY` | Hapus audio dan turunannya (retensi). Hasil teks tetap. `409 upload_in_use` selama dipakai job `queued`/`running` |
| `POST` | `/v1/jobs` | `AI_API_KEY` | Membuat pekerjaan dari satu (`upload_id`) atau beberapa (`upload_ids[]`) unggahan `ready`. Respons `202 { "job_id": "...", "status": "queued" }`. Header opsional `Idempotency-Key` (24 jam): kunci sama dan isi sama → `200` dengan job yang sama; isi berbeda → `409 idempotency_conflict` |
| `GET` | `/v1/jobs/{job_id}` | `AI_API_KEY` | Status pekerjaan |
| `GET` | `/v1/jobs/{job_id}/result` | `AI_API_KEY` | `AiResult` 2.0 (hanya jika `status = succeeded`) |
| `GET` | `/v1/jobs/{job_id}/playback?token=` | JWT `playback` | MP3 gabungan semua unggahan job, mendukung `Range`; dipakai editor karena `segments[].start_ms` dihitung dari audio gabungan |
| `POST` | `/v1/jobs/{job_id}/retry` | `AI_API_KEY` | Lanjutkan dari tahap terakhir yang berhasil (KF-21), **dengan `job_id` yang sama**. Respons `202` |

Alur unggah berkas (KF-06) dan perekaman (KF-04) memakai mekanisme yang sama:
1. Browser minta token `upload` ke web, lalu `POST /v1/uploads`. Web mencatat `upload_id` di tabel `recordings`.
2. Browser mengirim bagian berurutan `PUT .../parts/1..n`. Perekaman browser mengirim bagian saat perekaman berjalan dengan `size_bytes: null`; antrean bagian disimpan di IndexedDB agar tahan putus jaringan.
3. Jika token kedaluwarsa atau koneksi putus: minta token baru, `GET /v1/uploads/{id}`, kirim ulang hanya bagian yang belum ada di `received_parts`.
4. `POST .../complete`, lalu browser memberi tahu web (`upload_id`, `duration_ms`, `sha256`). Web memeriksa status unggahan dari server (`GET /v1/uploads/{id}` dengan `AI_API_KEY`), lalu mengirim `POST /v1/jobs` dengan `Idempotency-Key`.
5. Jika perekaman terputus (misalnya halaman dimuat ulang) dan menghasilkan beberapa unggahan, web mengirim semuanya berurutan di `upload_ids[]` (total paling lama 4 jam). Audio digabung dengan dekode di AI.

Isi `POST /v1/jobs`:

```json
{
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "upload_id": "upl_01J8Z6R2M4QWERTY",
  "language": "id",
  "meeting": {
    "title": "Rapat Koordinasi Verifikasi Berkas Inovasi",
    "date": "2026-09-21",
    "agenda": "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD",
    "participants": ["Kepala Bidang", "Sekretaris", "Staf Verifikasi"],
    "participants_summary": "Kepala Bidang dan staf verifikasi"
  },
  "glossary": [{ "term": "Brida", "note": "Badan Riset dan Inovasi Daerah" }],
  "options": { "min_speakers": null, "max_speakers": null },
  "callback_url": "https://sinora.example.go.id/api/internal/ai/callback"
}
```

`agenda`, `participants`, dan `participants_summary` boleh `null`. Jika `agenda` null, AI menyusun kerangka topik sendiri (KF-22). Glosarium dipakai di tahap `clean` untuk koreksi istilah, bukan sebagai prompt ASR.

Status pekerjaan (`GET /v1/jobs/{job_id}` dan isi callback):

```json
{
  "job_id": "job_7f3c2a",
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "status": "running",
  "stage": "transcribe",
  "progress": 0.35,
  "error": null,
  "started_at": "2026-10-20T08:01:02Z",
  "finished_at": null,
  "updated_at": "2026-10-20T08:03:40Z",
  "seq": 3
}
```

- `status`: `queued` | `running` | `succeeded` | `failed`
- `seq` naik per job, termasuk lintas retry; `updated_at` = waktu perubahan terakhir. Web **mengabaikan status dengan `seq` lebih kecil atau sama** dengan yang terakhir diproses (callback basi atau tertukar urutan).
- `stage` (urutan saat ini): `normalize` → `diarize` → `transcribe` → `clean` → `segment` → `extract` → `compose` → `validate` → `done`. **Web menampilkan tahap berdasarkan nilai `stage` yang diterima, bukan posisi tetap**, sehingga tahap baru tidak merusak tampilan.
- `error`: `null` atau `{ "code": "...", "message": "...", "stage": "..." }`. Kode pekerjaan: `AUDIO_NOT_FOUND`, `AUDIO_DECODE_FAILED`, `AUDIO_TOO_LONG`, `STT_FAILED`, `DIARIZATION_FAILED`, `LLM_UNAVAILABLE`, `LLM_INVALID_OUTPUT`, `OUT_OF_MEMORY`, `INTERNAL`. Kode galat HTTP memakai huruf kecil (`token_expired`, `upload_not_ready`, dan seterusnya; daftar di OpenAPI).

**Callback AI ke web:** `POST {callback_url}` setiap pergantian tahap dan saat selesai atau gagal. Isi = objek status + `"event": "job.progress" | "job.succeeded" | "job.failed"`. Header `X-Sinora-Timestamp: <detik Unix>` dan `X-Sinora-Signature: sha256=<HMAC-SHA256(timestamp + "." + body_mentah, AI_CALLBACK_SECRET)>`, wajib diverifikasi web dengan `hash_equals` pada body mentah; tolak (401) bila selisih waktu lebih dari 5 menit. Vektor uji: `contracts/fixtures/ai_callback_signed.example.json`. Callback bersifat best effort; web juga melakukan polling `GET /v1/jobs/{id}` lewat scheduler sebagai cadangan. **Hasil tidak dikirim lewat callback**; web mengambilnya dari `/result`.

#### B6.3 WebSocket transkrip live (pemilik B, klien A)

- Token: JWT scope `live` dari endpoint token web (masa berlaku paling lama 15 menit). Token hanya diperiksa saat koneksi dibuka.
- Browser membuka `wss://<AI_PUBLIC_URL>/v1/live?token=<jwt>`. Layanan AI menolak `Origin` selain `APP_URL`.
- Browser → server: frame **biner** PCM 16-bit little-endian, 16 kHz, mono, 250 ms per frame (8000 byte). Pesan teks kontrol: `{"type":"stop"}`.
- Server → browser (JSON): `{"type":"ready"}`, `{"type":"partial",...}`, `{"type":"final",...}`, `{"type":"error","code":"...","message":"..."}`.
- Rekaman resmi tetap dikirim lewat `/v1/uploads` secara paralel. Transkrip live hanya pratinjau dan **tidak disimpan** sebagai transkrip resmi; transkrip resmi dihasilkan pekerjaan batch.
- Skema pesan: `contracts/schemas/live_messages.schema.json`.

#### B6.4 Skema `AiResult` 2.0 (pemilik B, klien A dan C)

File: `contracts/schemas/ai_result.schema.json`. Contoh lengkap: `contracts/fixtures/ai_result.example.json` (28 segmen, 11 butir, 8 paragraf narasi).

| Field | Isi |
|---|---|
| `schema_version` | `"2.0"` |
| `job_id`, `meeting_id` | string |
| `audio.duration_ms` | integer |
| `models` | `{stt, diarization, llm, embedding?}` nama model yang dipakai |
| `speakers[]` | `{label: "SPK_n", talk_time_ms, sample: {start_ms, end_ms}, suggested_name}` |
| `segments[]` | `{id, start_ms, end_ms, speaker, text_raw, text_clean, low_confidence?}`; `low_confidence` (2.2, opsional) = `[{start, end, score}]` kata kurang yakin dari ASR |
| `topics[]` | `{id: "Tn", title, start_ms, end_ms, source: agenda|detected}` |
| `items[]` | Rincian terstruktur: `{id: "In", section, topic_id, text, speakers[], evidence[], assignee, due_date, flagged, flag_reason}` |
| `narrative[]` | **Keluaran utama** untuk kolom Jalannya Rapat: `{no, text, evidence[], item_ids[], flagged, flag_reason}` |
| `timings_ms` | durasi per tahap, termasuk `compose` |
| `warnings[]` | string |

`evidence[]` = `{segment_id, quote}`. `flag_reason` = `null` | `evidence_not_found` | `evidence_empty` | `new_fact_in_text`.

Aturan semantik yang wajib dipatuhi B dan dipercaya A:

- `segments[].id` unik dan berurutan mulai 1; `start_ms` naik.
- Setiap `evidence[].segment_id` merujuk segmen yang ada dan `quote` disalin persis dari segmen itu.
- `flagged = true` jika tidak ada bukti valid atau teks memuat fakta di luar bukti. `flag_reason` menjelaskan sebabnya.
- `narrative[]` bernomor mulai 1, urut kronologis, bahasa baku orang ketiga, tanpa fakta baru. Paragraf pertama pembukaan ("Rapat dibuka oleh ..."), paragraf terakhir penutupan ("Rapat ditutup ...") jika terekam. Pola isi: pembukaan oleh pimpinan, pemaparan dan pembahasan, tanya jawab, kesepakatan tindak lanjut, penutupan.
- Teks narasi boleh memuat label `SPK_n`; web menggantinya dengan nama hasil pemetaan pembicara (fallback "Pembicara n").
- `narrative[].item_ids` merujuk `items[].id` yang ada; boleh kosong.
- `assignee` dan `due_date` hanya diisi jika diucapkan; selain itu `null`.
- `section = "usulan"` untuk usulan yang tidak disepakati; `keputusan` hanya untuk yang disepakati secara eksplisit.
- `segments[].low_confidence` (2.2, opsional): rentang karakter pada `text_raw` (code point, `end` eksklusif, urut, tidak bertumpuk) dengan `score` probabilitas kata ASR 0 sampai 1. Array kosong = sudah diperiksa tanpa temuan; field tidak ada = tidak dihitung. Editor boleh menyorotnya; teks dan bukti tidak berubah.

Contoh satu paragraf narasi:

```json
{
  "no": 4,
  "text": "SPK_1 menyampaikan bahwa berkas yang masuk berjumlah 174 dan harus diverifikasi seluruhnya. SPK_2 mengusulkan perpanjangan tenggat selama satu minggu, tetapi rapat menyepakati verifikasi tetap diselesaikan paling lambat Jumat, 2 Oktober. SPK_2 akan menyiapkan daftar berkas.",
  "evidence": [
    { "segment_id": 13, "quote": "berkas yang masuk sudah seratus tujuh puluh empat" },
    { "segment_id": 14, "quote": "tenggatnya diperpanjang seminggu" },
    { "segment_id": 15, "quote": "kita tetap Jumat tanggal dua Oktober" }
  ],
  "item_ids": ["I2", "I6", "I5", "I9"],
  "flagged": false,
  "flag_reason": null
}
```

#### B6.5 Kontrak data templat PDF (pemilik: A menyiapkan data, C membuat templat)

PDF mandiri meniru halaman notula SIGAP dan dirender **DomPDF** (`barryvdh/laravel-dompdf`). View: `resources/views/pdf/notula.blade.php`. Data dikirim sebagai satu variabel `$doc` bertipe `App\Domain\Notulensi\Pdf\NotulaPdfData`. Bentuk JSON-nya: `contracts/schemas/notula_pdf_data.schema.json`, contoh: `fixtures/notula_pdf_data.example.json` dan `fixtures/notula_pdf_data.minimal.example.json`.

```php
final class NotulaPdfData {
    public function __construct(
        public array $instansi,          // ['nama', 'alamat', 'kop_baris' => string[], 'logo_kiri_data_uri' => ?string, 'logo_kanan_data_uri' => ?string]
        public array $rapat,             // ['judul', 'hari_tanggal', 'waktu', 'tempat', 'pimpinan' => ?string, 'peserta' => ?string, 'notulis']
        public array $jalannya_rapat,    // string[], tanpa nomor, label SPK_n sudah diganti nama
        public ?array $tindak_lanjut,    // [['teks', 'penanggung_jawab' => ?string, 'tenggat' => ?string]] atau null
        public array $tanda_tangan,      // [['peran' => 'notulis'|'pimpinan', 'label', 'nama', 'jabatan' => ?string, 'nip' => ?string,
                                         //   'gambar_data_uri', 'waktu']], notulis wajib, pimpinan opsional
        public string $tempat_tanggal_ttd, // 'Makassar, 25 September 2026'
        public ?array $verifikasi,       // ['kode', 'url', 'qr_png_data_uri'] atau null
        public array $meta,              // ['id_dokumen', 'versi' => int, 'dicetak_pada', 'halaman_total' => ?int]
    ) {}
}
```

Invarian (skema 2.2, sama dengan DTO): `rapat.judul` dan setiap paragraf `jalannya_rapat` minimal memuat satu karakter bukan spasi; `tanda_tangan` memuat tepat satu `notulis` dan paling banyak satu `pimpinan`. Contoh yang harus ditolak: `fixtures/invalid/`.

Susunan halaman: kop (logo kiri, baris kop, logo kanan) → `NOTULA RAPAT` + nama acara → **A. KEGIATAN RAPAT** (Hari/Tanggal, Waktu, Tempat, Acara/Pembahasan, Pimpinan Rapat, Peserta Rapat, Notulis) → **B. PELAKSANAAN KEGIATAN** (daftar bernomor dari `jalannya_rapat`, lalu `tindak_lanjut` jika ada) → blok "Makassar, <tanggal> / Notulis Kegiatan," dengan tanda tangan, nama, jabatan (dan pimpinan jika ada) → footer QR (jika `verifikasi` tidak null) dan ID dokumen. Semua gambar berupa data URI; templat memakai tabel, tanpa flex/grid.

#### B6.6 Kunci pengaturan (pemilik C, dibaca A)

Dibaca lewat `App\Support\Settings::get(string $key, mixed $default = null)`. Sebelum C selesai (target M1), A memakai `config('sinora.*')` sebagai cadangan dengan kunci yang sama.

| Kunci | Tipe | Default |
|---|---|---|
| `instansi.nama` | string | `Badan Riset dan Inovasi Daerah Kota Makassar` |
| `instansi.alamat` | string | `""` |
| `instansi.kop_baris` | string[] | `["PEMERINTAH KOTA MAKASSAR", "BADAN RISET DAN INOVASI DAERAH"]` |
| `instansi.logo_kiri_path` | string\|null | `null` (logo pemerintah kota) |
| `instansi.logo_kanan_path` | string\|null | `null` (logo instansi) |
| `penandatangan.default` | string[] | `["notulis"]` (pimpinan opsional per rapat) |
| `retensi.audio_hari` | int\|null | `null` (tidak dihapus); jika diisi, web memanggil `DELETE /v1/uploads/{id}` |

#### B6.7 Status dan enum bersama

| Enum | Nilai |
|---|---|
| `meetings.status` | `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final` |
| `minutes.status` | `draft`, `awaiting_signature`, `final` |
| `minute_items.section` | `jalannya_rapat`, `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `users.role` | `notulis`, `pimpinan`, `admin` |
| `signatures.role` | `notulis` (wajib), `pimpinan` (opsional) |
| `topics.source` | `agenda`, `detected`, `manual` |
| `recordings.upload_status` | `receiving`, `ready`, `failed`, `deleted` (cermin `UploadStatus.status`) |

`minute_items.section = jalannya_rapat` menyimpan `narrative[]` (urutan di kolom `position`, bukti di `evidence`); section lain menyimpan `items[]` sebagai tab Rincian. Enum `items[].section` di AiResult tidak memuat `jalannya_rapat`.

Pemetaan nama tabel ke ERD SRS: `meetings` = rapat (termasuk `participants_summary` = keterangan ringkas peserta), `recordings` = rekaman (menyimpan `ai_upload_id`, bukan berkas), `speakers` = pembicara, `transcript_segments` = segmen_transkrip, `minutes` = notula, `minute_items` = butir_notula (narasi dengan `section = jalannya_rapat`; tindak lanjut dengan `section = tindak_lanjut` beserta `assignee` dan `due_date`), `signatures` = tanda_tangan, `published_documents` = dokumen_final, `glossary_terms` = glosarium, `activity_log` = log_audit. Perbedaan ini dicatat di SDD.

#### B6.8 Proses perubahan kontrak

1. Buka PR ke `contracts/` dengan label `contract-change`, jelaskan alasan.
2. Perubahan **aditif** (field opsional baru, tahap baru) menaikkan versi minor (`2.0` → `2.1`) dan boleh langsung dipakai.
3. Perubahan **merusak** (hapus/ganti nama field, ubah makna) menaikkan versi mayor dan wajib disepakati di rapat mingguan.
4. Catat di `contracts/CHANGELOG.md`. Jalankan `contracts/validate.sh`; CI `ci-contracts.yml` menjalankan skrip yang sama.
5. Perbarui bagian B6 di ketiga panduan.

### B7. Jadwal, milestone, dan titik tunggu

Pekan mengikuti jadwal SRS (Pekan 1 dimulai 18 September 2026). Prioritas mengikuti revisi 0.4: **Wajib** = KF-01, 02, 03, 06, 07, 10, 12, 14, 15, 19, 24; **Tinggi** = KF-04, 08, 09, 11, 21, 22, 23; **Sedang** = KF-05, 13, 16, 17, 20. KF-18 ditunda. Jalur kritis penilaian mitra: **unggah → proses cepat → kualitas narasi → sunting → salin → PDF**.

| Milestone | Pekan (tanggal) | Isi | Tanda selesai |
|---|---|---|---|
| **M0 Fondasi** | Pekan 2 (25 Sep s.d. 1 Okt) | Repo, CODEOWNERS, CI dasar, kontrak 2.0 + fixture, compose dev tanpa volume bersama, skeleton web dan AI, mock AI (termasuk `/v1/uploads`) | Web lokal memanggil mock AI (unggah → job → hasil); CI hijau |
| **M1 Jalur masing-masing** | Pekan 3 s.d. 5 (2 s.d. 22 Okt) | Web: auth, rapat (KF-03), token AI, unggah langsung ke AI (KF-06), progres, editor Jalannya Rapat dari fixture, Salin Teks (KF-24). AI: modul uploads + playback, pipeline batch diarize-then-transcribe, narasi (`compose`). Platform: profil mirip shared hosting, benchmark STT/diarisasi, templat PDF DomPDF v0, admin pengguna | Tiap jalur didemokan terpisah |
| **M2 Integrasi** | Pekan 6 s.d. 7 (23 Okt s.d. 5 Nov) | Web memakai AI asli; PDF DomPDF end-to-end; tanda tangan notulis; uji di lingkungan mirip shared hosting | Rekaman nyata → narasi → salin → PDF bertanda tangan notulis |
| **M3 MVP + gladi** | Pekan 8 (6 s.d. 12 Nov) | Stabilisasi, demo MVP ke mitra, dan **gladi uji mitra**: unggah rekaman 60 menit, selesai ≤ 20 menit, sunting, salin, PDF. **Uji tempel:** kirim contoh teks hasil salin ke mitra, mitra menempelkannya ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP dan mengirim balik PDF ekspornya untuk memastikan format nomor dan baris baru (IS-14) | Gladi lulus: 60 menit selesai ≤ 20 menit; teks tempel tampil benar di PDF SIGAP |
| **M4 Fitur lengkap** | Pekan 9 s.d. 11 (13 Nov s.d. 3 Des) | Perekaman browser (KF-04), grounding, pemetaan pembicara, topik, retry, tanda tangan pimpinan opsional, transkrip live (KF-05), QR (KF-16), admin lengkap | Semua KF Tinggi selesai |
| **M5 Evaluasi dan UAT** | Pekan 12 s.d. 13 (4 s.d. 17 Des) | API baca-saja (KF-17), evaluasi KNF-19 s.d. 22 dan kualitas narasi, UAT, uji kegunaan, **uji mitra dengan rekaman contoh**; skenario demo berakhir dengan mitra menempelkan hasil ke SIGAP di perangkatnya sendiri (tim tidak butuh akses SIGAP) | Laporan evaluasi + UAT + uji mitra |
| **M6 Serah terima** | Pekan 14 (18 s.d. 24 Des) | Dokumentasi, manual, video, Expo | Paket serah terima |

**Titik tunggu (dependensi) dan cara menghindarinya.** Tidak ada lagi ketergantungan volume bersama: web dan AI hanya terhubung lewat kontrak 2.0 (HTTP), sehingga keduanya dapat dikembangkan terhadap mock atau fixture.

| # | Siapa menunggu | Menunggu apa | Kapan | Selama menunggu, kerjakan |
|---|---|---|---|---|
| T1 | A, B | C membuat repo, CODEOWNERS, proteksi branch | Hari 1 M0 (selesai) | - |
| T2 | A, B, C | Pengesahan kontrak 2.0 (PR `contract-change`) | M0 | Skeleton di folder sendiri, bangun terhadap fixture 2.0 |
| T3 | A | Mock AI dari B, termasuk `/v1/uploads`, playback, dan JWT | Akhir M0 | `Http::fake()` + fixture; unggah ke stub lokal |
| T4 | C | Layout dasar Livewire dan model `User` dari A | Hari 3 M1 | Infra, CI, dataset |
| T5 | C | Migrasi `published_documents` dari A (untuk halaman verifikasi) | Akhir Pekan 3 | Templat PDF dengan fixture DTO |
| T6 | A | Templat PDF DomPDF v0 dari C | Pekan 5 | Templat placeholder milik A |
| T7 | A | Pipeline AI asli dari B | Pekan 6 | Mock mode dengan fixture |
| T8 | C | Modul ekstraksi dan narasi v0 dari B (untuk benchmark LLM) | Akhir Pekan 5 | Benchmark STT dan diarisasi, anotasi data |
| T9 | B | Laporan benchmark model dari C (finalisasi ADR-002) | Akhir Pekan 6 | Default ADR-002 di `configs/default.yaml` |
| T10 | Semua | UAT dan uji mitra butuh semua fitur Wajib | Pekan 12 | Siapkan skenario UAT dan gladi lebih awal |
| T11 | C | Dokumentasi API (Scribe) dari A | Pekan 13 | Manual pengguna |
| T12 | C | Akses GPU untuk benchmark | Pekan 3 s.d. 6 | Data publik: Kaggle/Colab GPU. Data Brida: PC RTX 3060 sesuai jadwal pakai dengan B |
| T13 | A, B | Profil compose mirip shared hosting dan `.env.example` 2.0 dari C | Akhir M0 | Jalankan web native dengan driver `database` |
| T14 | Semua | Kesediaan mitra untuk uji tempel (IS-14) dan rekaman contoh (IS-12) | Pekan 8 | Uji tempel internal ke `textarea` biasa |

**Jadwal pakai GPU (PC RTX 3060):** B memakai siang hari untuk pengembangan. C menjalankan benchmark data lokal pada malam hari lewat `tailscale ssh` atau langsung, dengan antrean skrip. Catat pemakaian di issue `gpu-schedule`.

**Ritme koordinasi:**
- Rapat mingguan 45 menit (hari disepakati): demo singkat per orang, status milestone, keputusan kontrak.
- Update harian singkat di grup: kemarin, hari ini, hambatan.
- **Hari Integrasi** di akhir M1, M2, M3: ketiganya menjalankan `main` terbaru bersama-sama.

### B8. Cara kerja dengan Claude Code

Semua orang menyimpan **ketiga** panduan di `docs/roles/` (supaya semua tahu pekerjaan orang lain), tetapi setiap orang hanya **menjalankan** panduannya sendiri. Claude Code mengetahui peranmu dari berkas pribadi `CLAUDE.local.md`.

**Yang dimuat otomatis oleh Claude Code:**

| Berkas | Kapan dimuat | Isi |
|---|---|---|
| `CLAUDE.md` (di-commit) | Setiap sesi | Aturan bersama, kepemilikan path, perintah |
| `CLAUDE.local.md` (pribadi, di-`.gitignore`) | Setiap sesi, milik kamu saja | Peranmu, path milikmu, milestone saat ini |
| `.claude/rules/*.md` (di-commit) | Saat Claude membuka file di folder terkait | Konvensi web, AI, kontrak, platform |
| `.claude/skills/*` (di-commit) | Saat dipanggil (`/mulai-tugas`, `/siap-pr`) | Alur kerja standar |

Panduan peran (±850 baris) **tidak** diimpor ke setiap sesi karena terlalu besar; Claude membacanya sesuai kebutuhan tugas. Panduan ini ditulis untuk engineer sekaligus menjadi spesifikasi yang bisa dirujuk Claude.

**Setup sekali per orang (setelah clone):**

```bash
cp docs/roles/claude-local/CLAUDE.local.<A|B|C>.md CLAUDE.local.md
claude            # buka Claude Code di root repo
/context          # pastikan CLAUDE.md dan CLAUDE.local.md tercantum di Memory files
```

**Alur harian:**

1. Pilih issue dari board (pekan berjalan, label peranmu).
2. Di Claude Code: `/mulai-tugas <nomor issue atau ID checklist>`. Claude membaca bagian panduan yang relevan, membuat branch, dan menyusun rencana untuk kamu setujui.
3. Kerjakan bersama Claude; periksa perubahan sebelum diterima.
4. `/siap-pr`: Claude menjalankan linter dan tes, commit, lalu membuka PR dengan template.
5. Minta review dari pemilik path terkait; merge setelah CI hijau.

Aturan yang harus dipatuhi Claude Code (juga tertulis di `CLAUDE.md`):

1. Hanya mengubah path milik peran di `CLAUDE.local.md`.
2. Tidak mengubah `contracts/` tanpa instruksi eksplisit berlabel `contract-change`.
3. Selalu kerja di branch; satu tugas satu branch.
4. Menulis tes; menjalankan linter dan tes terkait sebelum commit.
5. Tidak meng-commit `.env`, token, audio, model, atau data rapat.
6. Tidak memanggil layanan AI eksternal dari kode aplikasi, kecuali opsi LLM eksternal ADR-006 di layanan AI (mati secara bawaan, tidak untuk Brida).
7. Menanyakan dulu sebelum menambah dependensi besar atau mengubah arsitektur; mencatat keputusan di `docs/adr/`.
