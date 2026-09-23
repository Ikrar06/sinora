# Panduan Orang A: Web Engineer (Laravel)

**Proyek:** SINORA, Sistem Notulensi Rapat Otomatis · Project 2 RPL · Mitra Brida Kota Makassar
**Peran:** Pemilik aplikasi web Laravel di `apps/web/` (kecuali bagian milik C di B2)
**Cara pakai:** simpan file ini sebagai `docs/roles/ROLE_A_WEB.md`. Bagian A1 sampai A12 khusus untuk kamu; Bagian Bersama (B1 sampai B8) di akhir file sama untuk seluruh tim.

---

## A1. Ringkasan tanggung jawab

Kamu membangun semua yang dilihat dan disentuh pengguna, kecuali modul admin, templat PDF, dan halaman verifikasi (milik C), serta semua hal AI (milik B).

| Area | Kebutuhan SRS |
|---|---|
| Autentikasi, peran, sesi | KF-01, KF-02, KNF-02, KNF-05 |
| Data rapat | KF-03 (UC-02) |
| Perekaman bertahap + transkrip live (UI) | KF-04, KF-05, KNF-10, KNF-12 (sisi UI), KNF-16 |
| Unggah rekaman | KF-06 (UC-04) |
| Integrasi AI: dispatch, callback, polling, impor hasil, retry | KF-07, KF-08, KF-10, KF-21 (sisi web), UC-05 |
| Editor notula + grounding + versi + autosave | KF-11 (tampilan), KF-12, KF-23, KNF-17, KNF-21 |
| Pemetaan pembicara | KF-09 (UC-06) |
| Tanda tangan + minta revisi | KF-14 (UC-08) |
| Penerbitan PDF, hash, kode QR | KF-15 (render), KF-16, KNF-06 |
| API publik + webhook SIGAP | KF-17, KF-18, KA-10, KNF-09 |
| Keamanan akses berkas, audit log | KNF-03, KNF-04, KNF-08 |
| Kinerja halaman | KNF-11, KNF-15 |

Yang **bukan** tugasmu: modul admin (pengguna, pengaturan, glosarium, token API), templat PDF, halaman verifikasi publik, perintah retensi audio, Docker/CI, evaluasi. Semua itu milik C. Seluruh isi `services/ai/` milik B.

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
| Kelas DTO `App\Pdf\NotulaPdfData` (B6.5) | M0 | - |
| Dokumentasi API dari Scribe | Pekan 13 | T11 |

## A3. Setup lingkungan lokal

Kamu **tidak butuh GPU**. Selama M0 sampai M1 kamu memakai AI mode mock.

1. Pasang PHP 8.3+, Composer, Node.js LTS, Docker Desktop, ffmpeg, dan GitHub CLI (`gh`).
2. Clone repo setelah C membuatnya (T1).
3. Jalankan layanan pendukung dari compose milik C: `docker compose -f infra/docker-compose.yml --profile dev up mysql redis ai-mock`.
   - Sebelum compose C siap, jalankan MySQL dan Redis sendiri, lalu mock AI dengan `uvicorn` dari `services/ai` (`SINORA_AI_MODE=mock`).
4. Di `apps/web`: `cp .env.example .env`, isi variabel B6.1, `composer install`, `npm install`, `php artisan key:generate`, `php artisan migrate --seed`, `composer run dev`.
5. Pastikan `/data` tersedia secara lokal (misalnya `SINORA_DATA_DIR=../../.data` untuk pengembangan tanpa Docker) dan dipakai semua path berkas lewat satu helper `App\Support\DataPath`.

## A4. Skema basis data (milikmu, kecuali tabel C)

Buat semua migrasi berikut di M0 sampai awal M1 agar B6.7 terpenuhi dan C tidak menunggu. Gunakan ULID untuk `meetings.id`.

| Tabel | Kolom penting |
|---|---|
| `users` | bawaan starter kit + `role` enum(`notulis`,`pimpinan`,`admin`), `nip` nullable, `jabatan` nullable, `is_active` bool default true, `signature_path` nullable |
| `meetings` | `id` ulid, `title`, `date`, `start_time`, `end_time` nullable, `location`, `agenda` text nullable, `participants` json nullable, `chair_user_id` FK users, `secretary_user_id` FK users (notulis), `status` enum B6.7, `current_minute_id` nullable, `created_by`, timestamps |
| `recordings` | `id`, `meeting_id`, `source` enum(`live`,`upload`), `path`, `mime`, `duration_ms` nullable, `status` enum(`receiving`,`complete`,`failed`), `sha256` nullable, `purged_at` nullable (diisi perintah retensi milik C), timestamps |
| `recording_chunks` | `id`, `recording_id`, `session` int, `seq` int, `path`, `bytes`, `received_at`; unique(`recording_id`,`session`,`seq`) |
| `ai_jobs` | `id`, `meeting_id`, `recording_id`, `external_job_id`, `status`, `stage`, `progress` decimal, `error_code`, `error_message`, `started_at`, `finished_at`, `result_path`, timestamps |
| `speakers` | `id`, `meeting_id`, `label` (SPK_n), `name` nullable, `title` nullable, `user_id` nullable, `talk_time_ms`, `sample_start_ms`, `sample_end_ms`, `suggested_name` nullable |
| `transcript_segments` | `id`, `meeting_id`, `seq` (id segmen dari AI), `start_ms`, `end_ms`, `speaker_id` nullable, `text_raw`, `text_clean`; index(`meeting_id`,`seq`) |
| `topics` | `id`, `meeting_id`, `key` (T1), `title`, `start_ms`, `end_ms`, `source` enum, `position` |
| `minutes` | `id`, `meeting_id`, `version` int, `status` enum, `created_by` nullable (null = sistem), `revision_note` nullable, timestamps; unique(`meeting_id`,`version`) |
| `minute_items` | `id`, `minute_id`, `section` enum, `topic_id` nullable, `position`, `text`, `speaker_labels` json, `evidence` json (`[{segment_seq, quote}]`), `assignee` nullable, `due_date` nullable, `flagged` bool, `flag_reason` nullable, `confirmed_by` nullable, `confirmed_at` nullable, `origin_item_key` nullable (I1 dari AI) |
| `signatures` | `id`, `minute_id`, `user_id`, `role` enum, `image_path`, `signed_at`, `ip`, `user_agent` |
| `published_documents` | `id`, `minute_id` unique, `meeting_id`, `pdf_path`, `sha256`, `verification_code` unique (10 karakter acak huruf besar + angka), `published_at` |
| `activity_log` | dari `spatie/laravel-activitylog` |
| `personal_access_tokens` | dari Sanctum |

Model dan relasi: `Meeting hasMany Recording, Speaker, TranscriptSegment, Topic, Minute, AiJob`; `Minute hasMany MinuteItem, Signature; hasOne PublishedDocument`. Buat factory dan seeder demo (satu rapat berisi data dari `contracts/fixtures/ai_result.example.json`) supaya C dan dosen bisa melihat UI tanpa AI.

## A5. Rute dan komponen

**Rute web (autentikasi wajib kecuali dicatat):**

| Rute | Komponen | UC |
|---|---|---|
| `/login`, `/forgot-password` | starter kit | UC-01 |
| `/dashboard` | `Livewire\Dashboard\MeetingList` (filter status, cari) | - |
| `/meetings/create`, `/meetings/{id}/edit` | `Livewire\Meetings\MeetingForm` | UC-02 |
| `/meetings/{id}` | `Livewire\Meetings\MeetingShow` dengan tab: Rekam, Proses, Draf, Pembicara, Tanda Tangan, Dokumen | - |
| `/meetings/{id}/record` | `Livewire\Recording\Recorder` + modul JS `resources/js/recorder/` | UC-03 |
| `/meetings/{id}/upload` | `Livewire\Recording\Uploader` + modul JS unggah bertahap | UC-04 |
| `/meetings/{id}/editor` | `Livewire\Editor\MinuteEditor` | UC-07 |
| `/meetings/{id}/speakers` | `Livewire\Editor\SpeakerMapping` | UC-06 |
| `/meetings/{id}/sign` | `Livewire\Signing\SignMinute` | UC-08 |
| `/meetings/{id}/document` | unduh PDF final | UC-09 |

**Rute API internal (web):**

| Rute | Fungsi |
|---|---|
| `POST /api/internal/meetings/{id}/chunks` | terima potongan audio (multipart: `session`, `seq`, `blob`), idempoten |
| `POST /api/internal/meetings/{id}/recording/finish` | tutup perekaman, gabungkan potongan, dispatch pemrosesan |
| `POST /api/internal/meetings/{id}/uploads/{uploadId}/parts` | unggah bertahap berkas besar (bagian 5 MB) |
| `POST /api/internal/meetings/{id}/uploads/{uploadId}/complete` | gabungkan bagian, validasi, dispatch |
| `GET /api/internal/meetings/{id}/live-token` | JWT untuk WebSocket live (B6.3) |
| `POST /api/internal/ai/callback` | callback dari AI (tanpa sesi, verifikasi HMAC) |
| `GET /media/meetings/{id}/playback` | audio playback lewat signed URL 15 menit, mendukung `Range` (KNF-04) |

**API publik untuk SIGAP (`/api/v1`, Sanctum, throttle 60/menit per token):**

| Rute | Fungsi |
|---|---|
| `GET /api/v1/meetings?status=final&updated_since=` | daftar rapat |
| `POST /api/v1/meetings` | buat rapat dari SIGAP (alternatif UC-11) |
| `GET /api/v1/meetings/{id}` | detail rapat + status |
| `GET /api/v1/meetings/{id}/minutes` | JSON notula final terbaru (struktur sama dengan `NotulaPdfData` tanpa gambar) |
| `GET /api/v1/meetings/{id}/minutes/pdf` | redirect ke signed URL PDF |
| `GET /api/v1/meetings/{id}/processing-status` | status pemrosesan |

Webhook keluar `minutes.finalized` ke `webhook.sigap.url`: `{ "event": "minutes.finalized", "meeting_id", "minute_id", "version", "pdf_url", "sha256", "published_at" }`, ditandatangani `webhook.sigap.secret` (spatie/laravel-webhook-server).

## A6. Detail teknis per fitur

### A6.1 Perekaman (KF-04, KF-05, KNF-10, KNF-16)

- Tampilkan **modal pemberitahuan perekaman** sebelum `getUserMedia` (KNF-10). Simpan persetujuan ke audit log.
- `MediaRecorder` dengan `audio/webm;codecs=opus`, `timeslice` 10 detik (di bawah batas 30 detik KF-04).
- Setiap potongan: simpan dulu ke **IndexedDB** (antrean), baru kirim ke `/chunks` dengan `session` dan `seq`. Hapus dari IndexedDB setelah server membalas 200. Kirim ulang otomatis saat `online` kembali. Server menulis idempoten (seq yang sama ditimpa tanpa duplikasi).
- `session` bertambah jika perekam dibuat ulang (misalnya halaman dimuat ulang). Di server, potongan dalam satu sesi **cukup disambung byte per byte sesuai seq** karena hanya potongan pertama berisi header WebM. Antar sesi, gabungkan dengan `ffmpeg -f concat` menjadi `full.webm`.
- Jeda/lanjut memakai `pause()`/`resume()` (tetap satu sesi).
- Pakai **Screen Wake Lock API** dan peringatan `beforeunload` selama merekam.
- Indikator level suara dari `AnalyserNode`; durasi berjalan.
- **Transkrip live:** `AudioWorklet` menurunkan sampel ke 16 kHz, konversi ke Int16, kirim frame 250 ms ke WebSocket B (B6.3). Tampilkan `partial` sebagai teks abu-abu yang diganti, `final` sebagai teks hitam. Jika WebSocket gagal, perekaman tetap berjalan (live hanya pelengkap).
- Saat Hentikan: konfirmasi, tunggu antrean IndexedDB kosong, panggil `/recording/finish`.

### A6.2 Unggah (KF-06)

- Format yang diterima: MP3, M4A, WAV, OGG, WEBM, MP4. Validasi ekstensi, MIME, dan probe `ffprobe` di server. Batas durasi 4 jam (KNF-14), batas ukuran dicatat di SDD.
- Unggah bertahap 5 MB per bagian dengan `uploadId`, dapat dilanjutkan (UC-04 pengecualian).

### A6.3 Integrasi AI (UC-05)

- Job `ProcessRecording` (antrean `ai`): kumpulkan metadata rapat, glosarium (`GlossaryTerm::all()` milik C; sebelum tersedia kirim `[]`), `participants`, lalu `POST /v1/jobs`. Simpan `ai_jobs`. Ubah status rapat ke `processing`.
- `AiCallbackController`: verifikasi `X-Sinora-Signature` dengan `hash_equals`. Perbarui `ai_jobs`. Tolak jika tanda tangan salah (401).
- Polling cadangan: job terjadwal setiap menit memeriksa `ai_jobs` yang `running` lebih dari 2 menit tanpa update.
- `job.succeeded` → job `ImportAiResult`:
  1. `GET /v1/jobs/{id}/result`, validasi terhadap `contracts/schemas/ai_result.schema.json` (pakai `opis/json-schema`). Jika tidak valid, tandai gagal dengan `LLM_INVALID_OUTPUT` di sisi web dan catat.
  2. Dalam satu transaksi: buat `speakers`, `transcript_segments`, `topics`, `minutes` versi 1 (`created_by = null`), dan `minute_items`.
  3. Buat audio playback MP3 64 kbps dengan ffmpeg (job terpisah `MakePlaybackAudio`).
  4. Status rapat `draft_ready`, kirim notifikasi database ke notulis.
- `job.failed` → status `failed`, tampilkan kode galat yang ramah pengguna dan tombol **Proses Ulang** yang memanggil `/retry` (KF-21).
- UI progres: `wire:poll.3s` di tab Proses, tampilkan tahap dalam bahasa Indonesia: Menormalkan audio, Mentranskripsi, Mengenali pembicara, Membersihkan transkrip, Membagi topik, Menyusun draf, Memvalidasi sumber.
- Selama M0 sampai Pekan 5 gunakan **mock AI**. Tulis tes fitur yang memalsukan HTTP AI dengan `Http::fake()` memakai fixture.

### A6.4 Editor notula (UC-07, KF-11, KF-12, KF-23, KNF-17, KNF-21)

Tata letak mengikuti mockup presentasi: kiri draf notula per bagian dan topik, kanan transkrip, bawah pemutar audio dan tombol Ajukan Tanda Tangan.

- **Grounding:** klik butir → sorot segmen dari `evidence`, gulir panel transkrip, `wavesurfer.seekTo()` ke `start_ms` segmen pertama, putar. Chip cap waktu di setiap butir bisa diklik.
- **Butir bertanda** (`flagged`): kartu kuning dengan alasan. Aksi: Konfirmasi (isi `confirmed_by`, `confirmed_at`), Sunting, Hapus, atau Tautkan sumber manual (pilih segmen).
- Sunting inline, tambah butir, hapus, urutkan ulang (SortableJS) di dalam bagian dan topik.
- **Autosave** paling lama setiap 60 detik ke versi kerja (KNF-17). **Simpan versi** eksplisit membuat `minutes` versi baru (salin butir). Bandingkan dua versi (daftar butir berubah) dan pulihkan.
- **Topik (KF-23):** ubah nama, gabungkan dua topik, pisahkan topik pada segmen tertentu. Butir ikut dikelompokkan ulang tanpa mengubah isi.
- **Ajukan Tanda Tangan** dikunci selama ada butir `flagged` yang belum dikonfirmasi. Tampilkan pesan "N butir belum dikonfirmasi" (KNF-21).
- Semua perubahan tercatat di activity log.

### A6.5 Pemetaan pembicara (UC-06, KF-09)

- Daftar label dengan total waktu bicara dan tombol putar cuplikan (`sample`). Tampilkan `suggested_name` sebagai saran yang bisa diterima satu klik.
- Pilih pengguna terdaftar (autocomplete) atau ketik nama dan jabatan.
- **Gabungkan** dua label (pindahkan semua segmen), **pindahkan** satu segmen ke pembicara lain.
- Tidak mengubah teks transkrip.

### A6.6 Tanda tangan (UC-08, KF-14)

- Penanda tangan standar diambil dari `Settings::get('penandatangan.default')`, bisa diubah per rapat.
- Kanvas `signature_pad` → PNG data URL → simpan di `/data/signatures/` (bukan publik). Opsi pakai tanda tangan tersimpan di profil.
- Tanda tangan di perangkat notulis: minta kata sandi penanda tangan (re-auth) sebelum kanvas aktif.
- **Minta Revisi** (pimpinan): isi catatan → status kembali `draft_ready`, tanda tangan versi itu dibatalkan.
- Setelah semua lengkap → job `PublishMinute`.

### A6.7 Penerbitan PDF (KF-15, KF-16, KNF-06)

`PublishMinute`:
1. Buat `verification_code` unik lebih dulu.
2. Bangun `NotulaPdfData` lewat `NotulaPdfDataFactory::fromMinute($minute, $code)`; QR SVG dari URL `APP_URL/v/{code}` (chillerlan).
3. Render `pdf.notula` (templat milik C) dengan spatie/laravel-pdf, A4, ke `/data/pdf/{meeting}/v{n}.pdf`. Coba ulang maksimal 3 kali (UC-09).
4. Hitung SHA-256 berkas, simpan `published_documents`, status `final`, kirim webhook `minutes.finalized`.
5. Setelah `final`, semua endpoint perubahan menolak (KNF-06) lewat policy.

Sebelum templat C siap (T6), buat `resources/views/pdf/_placeholder.blade.php` **di folder milikmu** (`resources/views/pdf-placeholder/`) dan arahkan lewat konfigurasi `sinora.pdf_view`.

### A6.8 Keamanan

- Policy per model: notulis hanya rapat yang ia catat atau buat (KNF-03); pimpinan hanya rapat yang ia pimpin; admin semua.
- Berkas audio, tanda tangan, dan PDF hanya lewat **signed route** berlaku 15 menit (KNF-04).
- Throttle login 5 kali, kunci 15 menit (UC-01). Sesi 30 menit tidak aktif (KNF-05, `SESSION_LIFETIME=30`).
- Activity log: masuk, ubah notula, tanda tangan, terbit, akses API (KNF-08).
- Tidak ada panggilan ke layanan AI eksternal dari kode web.

## A7. Rencana kerja per pekan

### M0 · Pekan 2 (25 Sep s.d. 1 Okt)
- [ ] Setelah T1: scaffold Laravel di `apps/web` dengan starter kit Livewire, Tailwind, Pest.
- [ ] Ikut rapat kontrak (T2); bersama B menulis `contracts/openapi/ai-service.yaml` dan skema.
- [ ] Kelas DTO `App\Pdf\NotulaPdfData` (B6.5).
- [ ] Daftarkan `routes/admin.php` (middleware `auth` + gate `admin`) dan `routes/verify.php` (publik, throttle) milik C di `bootstrap/app.php`; buat file kosongnya agar C tinggal mengisi.
- [ ] Rute dev `/dev/pdf-preview` (hanya `APP_ENV=local`) yang me-render view `sinora.pdf_view` dengan data dari `resources/views/pdf/_preview_data.php` (file milik C) agar C bisa mendesain templat tanpa menunggu.
- [ ] Gate `admin` dan middleware peran.
- [ ] Pasang Pint, Larastan (level 6), Pest; pastikan `ci-web.yml` milik C hijau.
- **Selesai jika:** halaman login jalan, CI hijau, DTO ada di `main`.

### M1 · Pekan 3 (2 s.d. 8 Okt)
- [ ] **Hari 1 sampai 3 (prioritas untuk C, T4):** layout aplikasi, navigasi, komponen UI dasar (tombol, kartu, chip, modal, tabel), kolom peran di `users`, policy dasar.
- [ ] Semua migrasi A4 + factory + seeder demo dari fixture (T5 untuk C di akhir pekan).
- [ ] UC-02 formulir rapat + dasbor daftar rapat (KF-03).
- **Selesai jika:** C bisa membangun modul admin di atas layoutmu; data demo tampil di dasbor.

### M1 · Pekan 4 (9 s.d. 15 Okt)
- [ ] Recorder: MediaRecorder, potongan 10 detik, IndexedDB, unggah idempoten, finish + gabung (KF-04, KNF-16).
- [ ] Uji putus koneksi: matikan jaringan 2 menit saat merekam, pastikan tidak ada audio hilang.
- [ ] Unggah bertahap (KF-06).
- **Selesai jika:** rekaman 30 menit tersimpan utuh sebagai `full.webm` dan bisa diputar.

### M1 · Pekan 5 (16 s.d. 22 Okt)
- [ ] `ProcessRecording`, callback HMAC, polling cadangan, UI progres, terhadap **mock AI** (T3/T7).
- [ ] `ImportAiResult` + validasi skema + playback MP3.
- [ ] Editor v0: tampilkan draf dan transkrip dari hasil impor, grounding klik → sorot + putar audio.
- **Selesai jika:** alur unggah → mock → draf tampil di editor dengan grounding bekerja.

### M2 · Pekan 6 (23 s.d. 29 Okt)
- [ ] Editor: sunting, tambah, hapus, urutkan, autosave, simpan versi (KF-12, KNF-17).
- [ ] Butir bertanda + kunci Ajukan Tanda Tangan (KNF-21).
- [ ] Integrasi dengan **AI asli** B (T7) di Hari Integrasi.
- [ ] Integrasi templat PDF v0 dari C (T6).

### M2 · Pekan 7 (30 Okt s.d. 5 Nov)
- [ ] Tanda tangan (UC-08) + minta revisi.
- [ ] `PublishMinute`: PDF, SHA-256, kode verifikasi, QR (KF-15, KF-16).
- [ ] Unduh PDF (UC-09). Kunci notula final (KNF-06).
- **Selesai jika:** rekaman nyata → notula PDF bertanda tangan end-to-end.

### M3 · Pekan 8 (6 s.d. 12 Nov): MVP
- [ ] Perbaiki bug dari Hari Integrasi. Uji skenario MVP: KF-01 s.d. KF-04, KF-06, KF-07, KF-10, KF-12, KF-14, KF-15, KF-19.
- [ ] Siapkan data demo dan rekaman cadangan untuk demo ke mitra.

### M4 · Pekan 9 s.d. 11 (13 Nov s.d. 3 Des)
- [ ] Pemetaan pembicara lengkap: saran nama, gabung label, pindah segmen (KF-09).
- [ ] Transkrip live di halaman rekam (KF-05) terhadap WebSocket B (mock dulu, lalu asli).
- [ ] Penyuntingan topik (KF-23), perbandingan versi dan pemulihan.
- [ ] Proses ulang (KF-21), notifikasi, pesan galat ramah.
- [ ] Pakai `Settings` milik C untuk kop dan penanda tangan (KF-20).
- [ ] Jadwalkan `sinora:purge-recordings` (perintah milik C) harian di scheduler dan pemeriksaan polling AI setiap menit.
- [ ] Kinerja: pastikan 95% halaman ≤ 2 detik di LAN (KNF-11), indeks DB, eager loading.

### M5 · Pekan 12 s.d. 13 (4 s.d. 17 Des)
- [ ] API publik `/api/v1` + Sanctum + throttle (KF-17, KNF-09) + webhook (KF-18).
- [ ] Dokumentasi API dengan Scribe → keluaran ke `docs/api/` lewat PR ke C (T11).
- [ ] Perbaiki temuan UAT dan uji kegunaan (C yang menjalankan).

### M6 · Pekan 14 (18 s.d. 24 Des)
- [ ] Bekukan fitur. Bantu C membuat video tutorial dan manual (tangkapan layar).
- [ ] Latihan demo Expo (mode offline).

## A8. Pengujian

- **Pest feature test** untuk setiap rute dan job: otorisasi, idempotensi potongan, verifikasi HMAC, impor fixture, kunci final, throttle API.
- **Unit test**: `NotulaPdfDataFactory`, penggabungan potongan, pembuatan kode verifikasi.
- `Http::fake()` untuk semua panggilan ke AI; tidak ada tes yang membutuhkan GPU.
- Larastan level 6 dan Pint wajib lulus.
- Uji manual lintas peramban (Chrome, Edge, Firefox) untuk perekam (KA-01) dan lebar 768 piksel (KA-02).

## A9. Deliverable untuk anggota lain

| Kepada | Apa | Kapan |
|---|---|---|
| C | Layout + komponen UI + model User berperan | Hari 3 Pekan 3 |
| C | Migrasi `published_documents` | Akhir Pekan 3 |
| C | Seeder demo untuk uji E2E dan dokumentasi | Pekan 4 |
| C | Keluaran Scribe | Pekan 13 |
| B | Umpan balik kontrak dari sisi konsumen; laporan bug hasil AI via issue | Berkelanjutan |

## A10. Titik tunggu khusus kamu

| Menunggu | Dari | Kapan | Yang dikerjakan sambil menunggu |
|---|---|---|---|
| Repo dan proteksi | C | Hari 1 M0 | Baca SRS, siapkan PHP/Node lokal |
| Mock AI | B | Akhir M0 (butuh Pekan 5) | Tidak menunggu: pakai `Http::fake()` + fixture |
| AI asli | B | Pekan 6 | Mock |
| Templat PDF | C | Pekan 6 | Templat placeholder milikmu |
| `Settings` dan `GlossaryTerm` | C | Pekan 4 s.d. 5 | `config('sinora.*')` dan glosarium kosong |

## A11. Prompt Claude Code yang disarankan

**Awal sesi:** tidak perlu memperkenalkan peran lagi karena `CLAUDE.local.md` (salinan `docs/roles/claude-local/CLAUDE.local.A.md`) sudah dimuat otomatis. Cukup mulai dengan skill:
```
/mulai-tugas <nomor issue atau kutip poin checklist dari ROLE_A_WEB.md>
```
Jika skill belum tersedia, tulis: "Baca bagian terkait di docs/roles/ROLE_A_WEB.md, buat branch, susun rencana, lalu tunggu persetujuan saya." 

**Contoh tugas Pekan 4:**
```
Implementasikan recorder sesuai A6.1: MediaRecorder webm/opus timeslice 10 detik,
antrean IndexedDB, unggah idempoten ke POST /api/internal/meetings/{id}/chunks
(multipart session, seq, blob), finish yang menggabungkan per sesi lalu ffmpeg concat.
Tambahkan Pest test untuk idempotensi dan penggabungan. Buat branch web/recorder-chunk-upload,
jalankan pint, larastan, dan pest, lalu buka PR dengan ID KF-04 dan KNF-16.
```

**Contoh tugas Pekan 5:**
```
Implementasikan ProcessRecording, AiCallbackController (verifikasi HMAC sesuai B6.2),
polling cadangan, dan ImportAiResult yang memvalidasi terhadap contracts/schemas/ai_result.schema.json
lalu menyimpan ke tabel A4 dalam satu transaksi. Tes dengan Http::fake memakai
contracts/fixtures/ai_result.example.json.
```

## A12. Definition of Done

- Fitur sesuai UC dan KF terkait, termasuk alur alternatif dan pengecualian.
- Tes ditulis dan lulus; Pint dan Larastan lulus; CI hijau.
- Tidak mengubah file milik orang lain dan tidak mengubah kontrak tanpa proses B6.8.
- Tangkapan layar di PR untuk perubahan UI.
- Teks antarmuka berbahasa Indonesia (KNF-23).
- Aksi penting tercatat di activity log.

---

## Bagian Bersama (sama persis di ketiga panduan)

> Bagian ini identik di panduan Orang A, B, dan C. Jika ada perubahan kontrak, ubah di `contracts/` lewat PR dan perbarui bagian ini di ketiga file.

### B1. Ringkasan proyek

SINORA (Sistem Notulensi Rapat Otomatis) adalah aplikasi web untuk Brida Kota Makassar yang mengubah rekaman rapat luring menjadi notula dinas bertanda tangan. Alurnya: notulis membuat rapat, merekam (atau mengunggah rekaman), AI lokal mentranskripsi, melakukan diarisasi, menyusun draf notula terstruktur yang setiap butirnya tertaut ke segmen transkrip sumber, lalu notulis meninjau, pimpinan rapat menandatangani, dan sistem menerbitkan PDF dengan kode QR verifikasi.

Acuan utama: `docs/srs/SRS_SINORA_v0.3_draf.docx` (kebutuhan KF-01 s.d. KF-23 dan KNF-01 s.d. KNF-29). Setiap tugas di panduan ini merujuk ID kebutuhan tersebut.

Prinsip yang tidak boleh dilanggar:

1. **Tidak ada layanan AI pihak ketiga.** Audio, transkrip, dan notula hanya diproses di server sendiri (BT-02, KNF-01). Termasuk: jangan pakai Web Speech API browser.
2. **Setiap butir notula wajib punya bukti** (segmen + kutipan) atau ditandai untuk dikonfirmasi notulis (KF-11, KNF-21).
3. **AI hanya menyusun draf; manusia memutuskan.** Notula tidak bisa diajukan tanda tangan selama ada butir bertanda yang belum dikonfirmasi.
4. **Data rapat asli Brida tidak boleh keluar dari perangkat tim** (tidak ke Colab, tidak ke Git, tidak ke cloud).

### B2. Tim dan kepemilikan

| Kode | Peran | Fokus | Nama (isi) |
|---|---|---|---|
| **A** | Web Engineer | Aplikasi Laravel: autentikasi, rapat, perekaman, editor, tanda tangan, PDF, API publik | ... |
| **B** | AI Engineer | Layanan AI Python: transkripsi, diarisasi, segmentasi topik, ekstraksi, validasi sumber, transkrip live | ... (disarankan pemilik PC RTX 3060) |
| **C** | Platform, Data, dan QA Engineer | Repo, Docker, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, UAT | ... |

Kepemilikan path (dipaksakan lewat `.github/CODEOWNERS`):

| Path | Pemilik | Catatan |
|---|---|---|
| `apps/web/**` | A | kecuali baris di bawah |
| `apps/web/resources/views/pdf/**` | C | Templat PDF notula |
| `apps/web/resources/views/verify/**`, `apps/web/app/Http/Controllers/VerificationController.php` | C | Halaman verifikasi publik (UC-10) |
| `apps/web/app/Livewire/Admin/**`, `apps/web/resources/views/livewire/admin/**` | C | Modul admin (UC-12, UC-13) |
| `apps/web/app/Models/GlossaryTerm.php`, `apps/web/app/Models/AppSetting.php`, `apps/web/app/Support/Settings.php` | C | Glosarium dan pengaturan |
| `apps/web/database/migrations/*glossary*`, `*app_settings*` | C | Migrasi milik C |
| `apps/web/app/Console/Commands/PurgeRecordings.php` | C | Retensi audio (KNF-07) |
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
│   ├── README.md, CHANGELOG.md
│   ├── openapi/ai-service.yaml
│   ├── schemas/               # ai_job_request, ai_job_status, ai_result, live_messages, notula_pdf_data
│   └── fixtures/              # contoh valid tiap skema (+ sample_meeting_30s.wav, dibuat B)
├── eval/                      # dataset, anotasi, skrip evaluasi (C)
├── e2e/                       # tes end-to-end Playwright (C)
├── infra/                     # docker compose, env contoh, backup (C)
│   ├── docker-compose.yml
│   ├── docker-compose.gpu.yml
│   ├── docker/web.Dockerfile
│   ├── env/.env.example
│   └── scripts/
└── docs/                      # SRS, SDD, ADR, panduan pengguna (C koordinator)
    ├── srs/                   # SRS .docx (resmi), SRS .md (untuk Claude Code), kebutuhan.md (indeks)
    ├── sdd/
    ├── adr/
    ├── roles/                 # tiga panduan ini + README cara kerja + templat CLAUDE.local.md
    └── manual/
```

### B4. Stack dan versi (keputusan awal, dicatat di `docs/adr/`)

| Area | Pilihan | Alasan singkat |
|---|---|---|
| Web | PHP 8.3+, Laravel versi stabil terbaru, Livewire 3 + Alpine.js, Tailwind | Selaras dengan SIGAP (Laravel) dan mudah dipelihara tim teknis Brida (BT-01) |
| Basis data | MySQL 8 | Umum dipakai aplikasi Laravel pemda; dapat diganti PostgreSQL bila SIGAP memakai PostgreSQL (IS-03) |
| Antrean | Redis (Laravel Queue di sisi web, RQ di sisi AI) | Sederhana, satu Redis untuk keduanya dengan nama antrean berbeda |
| PDF | `spatie/laravel-pdf` (driver Browsershot/Chromium) | Teks PDF dapat dicari (KA-08) |
| QR | `chillerlan/php-qrcode` (keluaran SVG) | Ringan, tanpa layanan eksternal |
| Tanda tangan | `signature_pad` (JS) | Kanvas tanda tangan (KF-14) |
| Pemutar audio | `wavesurfer.js` | Bentuk gelombang + seek presisi untuk grounding |
| API publik | Laravel Sanctum + `spatie/laravel-webhook-server` | Token + webhook bertanda tangan (KF-17, KF-18) |
| Audit | `spatie/laravel-activitylog` | KNF-08 |
| AI service | Python 3.11, FastAPI, RQ, `uv` untuk dependensi | |
| STT | `faster-whisper` (kandidat: large-v3, large-v3-turbo) | Lokal, cepat di GPU 12 GB |
| Diarisasi | `pyannote.audio` (pipeline speaker-diarization versi terbaru di Hugging Face) | Unduh sekali dengan token HF, lalu jalan offline |
| LLM | Ollama (kandidat: Qwen3.5-9B, Gemma 4 12B, SEA-LION v4 8B, kuantisasi Q4) | Structured output dengan JSON schema, bisa unload (`keep_alive: 0`) |
| Embedding | `sentence-transformers` (BGE-M3 atau multilingual-e5) di CPU | Segmentasi topik dan deduplikasi |
| Evaluasi | `jiwer` (WER), `pyannote.metrics` (DER), `nltk` (Pk, WindowDiff) | |
| Deploy | Docker Compose + NVIDIA Container Toolkit | KNF-26 |

### B5. Konvensi Git dan PR

- **Alur:** GitHub Flow. `main` selalu bisa dijalankan. Branch dilindungi: wajib PR, minimal 1 review dari pemilik path, CI hijau.
- **Nama branch:** `web/<topik>`, `ai/<topik>`, `plat/<topik>`, `eval/<topik>`, `contract/<topik>`. Contoh: `web/recorder-chunk-upload`.
- **Commit:** Conventional Commits. `feat(web): ...`, `fix(ai): ...`, `chore(infra): ...`, `docs: ...`, `test(eval): ...`. Cantumkan ID kebutuhan jika relevan: `feat(web): editor autosave (KNF-17)`.
- **PR kecil:** target di bawah 400 baris perubahan. Satu PR satu tujuan.
- **Template PR** berisi: ringkasan, ID KF/KNF, cara uji, tangkapan layar (untuk UI), dampak ke kontrak (ya/tidak).
- **Issue dan board:** semua tugas jadi issue di GitHub Projects dengan label `peran:A|B|C`, `kf:KF-xx`, `milestone:M0..M5`. Kolom: Backlog, Pekan Ini, Dikerjakan, Review, Selesai.
- **Rahasia:** `.env`, token Hugging Face, kunci, audio, dan model **tidak pernah** masuk Git.
- **Review:** PR di-review dalam 24 jam. Jika pemilik path berhalangan, reviewer cadangan boleh menyetujui untuk file non-kontrak.

### B6. Kontrak antarkomponen (versi 1.0)

Kontrak ini yang membuat tiga orang bisa bekerja paralel. **Semua pihak membangun terhadap kontrak dan fixture, bukan terhadap implementasi orang lain.** Berkas resminya sudah ada di `contracts/` (skema, OpenAPI, fixture tervalidasi); bagian ini hanya ringkasan. Jika berbeda, `contracts/` yang berlaku.

#### B6.1 Layanan, port, dan volume bersama

| Layanan (compose) | Port lokal | Pemilik | Keterangan |
|---|---|---|---|
| `web` (nginx + php-fpm) | 8000 | A (kode), C (image) | Aplikasi Laravel |
| `web-queue` | - | A | `php artisan queue:work --queue=default,ai,pdf` |
| `web-scheduler` | - | A, C | `php artisan schedule:work` |
| `mysql` | 3306 | C | |
| `redis` | 6379 | C | Dipakai web dan AI |
| `ai-api` | 8100 | B | FastAPI: REST + WebSocket live |
| `ai-worker` | - | B | Worker RQ, satu proses, memegang GPU |
| `ollama` | 11434 | B, C | Hanya diakses `ai-worker` |

Volume bersama `sinora_data` dipasang di `/data` pada `web`, `web-queue`, `ai-api`, dan `ai-worker`:

```
/data/recordings/{meeting_id}/chunks/{session}_{seq}.webm   # ditulis web
/data/recordings/{meeting_id}/full.webm atau upload.{ext}  # ditulis web
/data/results/{job_id}/stage_*.json                         # ditulis AI (checkpoint)
/data/results/{job_id}/result.json                          # ditulis AI
/data/playback/{meeting_id}.mp3                             # ditulis web
/data/pdf/{meeting_id}/v{version}.pdf                       # ditulis web
```

Variabel lingkungan bersama (di `infra/env/.env.example`):

| Variabel | Dipakai | Contoh |
|---|---|---|
| `AI_SERVICE_URL` | web | `http://ai-api:8100` |
| `AI_PUBLIC_WS_URL` | web (dikirim ke browser) | `ws://localhost:8100/v1/live` |
| `AI_SHARED_SECRET` | web, AI | string acak 64 karakter |
| `AI_CALLBACK_URL` | web (dikirim ke AI) | `http://web/api/internal/ai/callback` |
| `SINORA_AI_MODE` | AI | `real` atau `mock` |
| `SINORA_DATA_DIR` | web, AI | `/data` |

#### B6.2 REST API layanan AI (pemilik B, klien A)

Semua permintaan dari web ke AI memakai header `Authorization: Bearer <AI_SHARED_SECRET>`. Spesifikasi lengkap ada di `contracts/openapi/ai-service.yaml`.

| Metode | Path | Fungsi |
|---|---|---|
| `GET` | `/v1/health` | `{ "status": "ok", "mode": "real|mock", "device": "cuda|cpu", "version": "0.1.0" }` |
| `POST` | `/v1/jobs` | Membuat pekerjaan pemrosesan. Respons `202 { "job_id": "...", "status": "queued" }` |
| `GET` | `/v1/jobs/{job_id}` | Status pekerjaan |
| `GET` | `/v1/jobs/{job_id}/result` | `AiResult` (hanya jika `status = succeeded`) |
| `POST` | `/v1/jobs/{job_id}/retry` | Lanjutkan dari tahap terakhir yang berhasil (KF-21). Respons `202` |

Isi `POST /v1/jobs`:

```json
{
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "audio_path": "/data/recordings/01J8Z6Q4X1ABCDEF1234567890/full.webm",
  "language": "id",
  "meeting": {
    "title": "Rapat Koordinasi Verifikasi Berkas Inovasi",
    "date": "2026-09-21",
    "agenda": "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator",
    "participants": ["Kepala Bidang", "Sekretaris", "Staf Verifikasi"]
  },
  "glossary": [{ "term": "Brida", "note": "Badan Riset dan Inovasi Daerah" }],
  "options": { "min_speakers": null, "max_speakers": null },
  "callback_url": "http://web/api/internal/ai/callback"
}
```

`agenda` dan `participants` boleh `null`. Jika `agenda` null, AI menyusun kerangka topik sendiri (KF-22).

Status pekerjaan (`GET /v1/jobs/{job_id}` dan isi callback):

```json
{
  "job_id": "job_7f3c2a",
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "status": "running",
  "stage": "diarize",
  "progress": 0.35,
  "error": null,
  "started_at": "2026-10-20T08:01:02Z",
  "finished_at": null
}
```

- `status`: `queued` | `running` | `succeeded` | `failed`
- `stage` (urutan tetap): `normalize` → `transcribe` → `diarize` → `clean` → `segment` → `extract` → `validate` → `done`
- `error`: `null` atau `{ "code": "...", "message": "...", "stage": "..." }`. Kode: `AUDIO_NOT_FOUND`, `AUDIO_DECODE_FAILED`, `AUDIO_TOO_LONG`, `STT_FAILED`, `DIARIZATION_FAILED`, `LLM_UNAVAILABLE`, `LLM_INVALID_OUTPUT`, `OUT_OF_MEMORY`, `INTERNAL`.

**Callback AI ke web:** `POST {callback_url}` setiap pergantian tahap dan saat selesai atau gagal. Isi = objek status di atas + `"event": "job.progress" | "job.succeeded" | "job.failed"`. Header `X-Sinora-Signature: sha256=<HMAC-SHA256(body, AI_SHARED_SECRET)>`. Web wajib memverifikasi tanda tangan. Callback bersifat best effort; web juga melakukan polling `GET /v1/jobs/{id}` setiap 15 detik sebagai cadangan. **Hasil tidak dikirim lewat callback**; web mengambilnya dari `/result`.

#### B6.3 WebSocket transkrip live (pemilik B, klien A)

- Token: web membuat JWT HS256 dengan `AI_SHARED_SECRET`, klaim `{ "sub": meeting_id, "scope": "live", "exp": now + 3 jam }`.
- Browser membuka `wss?://.../v1/live?token=<jwt>`.
- Browser → server: frame **biner** PCM 16-bit little-endian, 16 kHz, mono, 250 ms per frame (8000 byte). Pesan teks kontrol: `{"type":"stop"}`.
- Server → browser (JSON):
  - `{"type":"ready"}`
  - `{"type":"partial","text":"...","start_ms":723000,"end_ms":725400}`: teks sementara, boleh berubah
  - `{"type":"final","text":"...","start_ms":723000,"end_ms":726100}`: teks final untuk rentang itu
  - `{"type":"error","code":"...","message":"..."}`
- Transkrip live hanya pratinjau dan **tidak disimpan** sebagai transkrip resmi. Transkrip resmi dihasilkan ulang oleh pekerjaan batch.
- Skema pesan: `contracts/schemas/live_messages.schema.json`.

#### B6.4 Skema `AiResult` v1.0 (pemilik B, klien A dan C)

File: `contracts/schemas/ai_result.schema.json`. Contoh lengkap: `contracts/fixtures/ai_result.example.json`.

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "https://sinora.local/schemas/ai_result.schema.json",
  "title": "AiResult",
  "type": "object",
  "required": ["schema_version", "job_id", "meeting_id", "audio", "models", "speakers", "segments", "topics", "items", "timings_ms", "warnings"],
  "properties": {
    "schema_version": { "const": "1.0" },
    "job_id": { "type": "string" },
    "meeting_id": { "type": "string" },
    "audio": {
      "type": "object",
      "required": ["duration_ms"],
      "properties": { "duration_ms": { "type": "integer", "minimum": 0 } }
    },
    "models": {
      "type": "object",
      "required": ["stt", "diarization", "llm"],
      "properties": {
        "stt": { "type": "string" },
        "diarization": { "type": "string" },
        "llm": { "type": "string" },
        "embedding": { "type": "string" }
      }
    },
    "speakers": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["label", "talk_time_ms", "sample"],
        "properties": {
          "label": { "type": "string", "pattern": "^SPK_[0-9]+$" },
          "talk_time_ms": { "type": "integer" },
          "sample": {
            "type": "object",
            "required": ["start_ms", "end_ms"],
            "properties": { "start_ms": { "type": "integer" }, "end_ms": { "type": "integer" } }
          },
          "suggested_name": { "type": ["string", "null"] }
        }
      }
    },
    "segments": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "start_ms", "end_ms", "speaker", "text_raw", "text_clean"],
        "properties": {
          "id": { "type": "integer", "minimum": 1 },
          "start_ms": { "type": "integer" },
          "end_ms": { "type": "integer" },
          "speaker": { "type": ["string", "null"] },
          "text_raw": { "type": "string" },
          "text_clean": { "type": "string" }
        }
      }
    },
    "topics": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "title", "start_ms", "end_ms", "source"],
        "properties": {
          "id": { "type": "string", "pattern": "^T[0-9]+$" },
          "title": { "type": "string" },
          "start_ms": { "type": "integer" },
          "end_ms": { "type": "integer" },
          "source": { "enum": ["agenda", "detected"] }
        }
      }
    },
    "items": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "section", "topic_id", "text", "speakers", "evidence", "assignee", "due_date", "flagged", "flag_reason"],
        "properties": {
          "id": { "type": "string", "pattern": "^I[0-9]+$" },
          "section": { "enum": ["pembukaan", "pokok_pembahasan", "keputusan", "tindak_lanjut", "usulan", "penutup"] },
          "topic_id": { "type": ["string", "null"] },
          "text": { "type": "string" },
          "speakers": { "type": "array", "items": { "type": "string" } },
          "evidence": {
            "type": "array",
            "items": {
              "type": "object",
              "required": ["segment_id", "quote"],
              "properties": { "segment_id": { "type": "integer" }, "quote": { "type": "string" } }
            }
          },
          "assignee": { "type": ["string", "null"] },
          "due_date": { "type": ["string", "null"], "format": "date" },
          "flagged": { "type": "boolean" },
          "flag_reason": { "enum": [null, "evidence_not_found", "evidence_empty", "new_fact_in_text"] }
        }
      }
    },
    "timings_ms": { "type": "object", "additionalProperties": { "type": "integer" } },
    "warnings": { "type": "array", "items": { "type": "string" } }
  }
}
```

Aturan semantik yang wajib dipatuhi B dan dipercaya A:

- `segments[].id` unik dan berurutan mulai 1; `start_ms` naik.
- Setiap `items[].evidence[].segment_id` merujuk segmen yang ada.
- `flagged = true` jika tidak ada bukti valid. `flag_reason` menjelaskan sebabnya.
- `assignee` dan `due_date` hanya diisi jika diucapkan; selain itu `null`.
- `section = "usulan"` untuk usulan yang tidak disepakati; `keputusan` hanya untuk yang disepakati secara eksplisit.

Potongan contoh fixture (versi lengkap di `contracts/fixtures/ai_result.example.json`, dibuat B pada M0):

```json
{
  "schema_version": "1.0",
  "job_id": "job_demo_001",
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "audio": { "duration_ms": 3858000 },
  "models": { "stt": "faster-whisper/large-v3-turbo", "diarization": "pyannote/speaker-diarization", "llm": "ollama/qwen3.5:9b-q4_K_M", "embedding": "BAAI/bge-m3" },
  "speakers": [
    { "label": "SPK_1", "talk_time_ms": 912000, "sample": { "start_ms": 738000, "end_ms": 742000 }, "suggested_name": "Kepala Bidang" },
    { "label": "SPK_2", "talk_time_ms": 401000, "sample": { "start_ms": 751000, "end_ms": 755000 }, "suggested_name": null },
    { "label": "SPK_3", "talk_time_ms": 288000, "sample": { "start_ms": 725000, "end_ms": 728000 }, "suggested_name": null }
  ],
  "segments": [
    { "id": 140, "start_ms": 725000, "end_ms": 729000, "speaker": "SPK_2", "text_raw": "Bagaimana kalau tenggatnya diperpanjang seminggu, Pak?", "text_clean": "Bagaimana kalau tenggatnya diperpanjang seminggu, Pak?" },
    { "id": 141, "start_ms": 738000, "end_ms": 741000, "speaker": "SPK_1", "text_raw": "Tidak usah, kita tetap Jumat saja ji.", "text_clean": "Tidak usah, kita tetap Jumat saja." },
    { "id": 142, "start_ms": 751000, "end_ms": 753000, "speaker": "SPK_3", "text_raw": "Oke, sepakat Jumat.", "text_clean": "Oke, sepakat Jumat." }
  ],
  "topics": [
    { "id": "T1", "title": "Verifikasi berkas inovasi", "start_ms": 600000, "end_ms": 840000, "source": "agenda" }
  ],
  "items": [
    {
      "id": "I1", "section": "keputusan", "topic_id": "T1",
      "text": "Verifikasi berkas inovasi diselesaikan paling lambat Jumat, 2 Oktober 2026.",
      "speakers": ["SPK_1", "SPK_3"],
      "evidence": [{ "segment_id": 142, "quote": "Oke, sepakat Jumat" }],
      "assignee": null, "due_date": "2026-10-02", "flagged": false, "flag_reason": null
    },
    {
      "id": "I2", "section": "usulan", "topic_id": "T1",
      "text": "Perpanjangan tenggat verifikasi selama satu minggu.",
      "speakers": ["SPK_2"],
      "evidence": [{ "segment_id": 140, "quote": "diperpanjang seminggu" }],
      "assignee": null, "due_date": null, "flagged": false, "flag_reason": null
    }
  ],
  "timings_ms": { "normalize": 4200, "transcribe": 310000, "diarize": 140000, "clean": 21000, "segment": 18000, "extract": 260000, "validate": 900 },
  "warnings": []
}
```

#### B6.5 Kontrak data templat PDF (pemilik: A menyiapkan data, C membuat templat)

View: `resources/views/pdf/notula.blade.php`. Data dikirim sebagai satu variabel `$doc` bertipe `App\Pdf\NotulaPdfData` (kelas DTO dibuat A pada M0, fixture contoh dibuat C):

```php
final class NotulaPdfData {
    public function __construct(
        public array $instansi,     // ['nama' => string, 'alamat' => string, 'logo_path' => ?string, 'kop_baris' => string[]]
        public array $rapat,        // ['judul' => string, 'hari_tanggal' => string, 'waktu' => string, 'tempat' => string,
                                    //  'pimpinan' => string, 'notulis' => string, 'peserta' => ?string, 'agenda' => ?string]
        public array $bagian,       // [['key' => 'keputusan', 'label' => 'Keputusan',
                                    //   'topik' => [['judul' => ?string, 'butir' => [['teks' => string, 'penanggung_jawab' => ?string, 'tenggat' => ?string]]]]]]
        public array $tanda_tangan, // [['peran' => 'Notulis'|'Pimpinan Rapat', 'nama' => string, 'jabatan' => ?string,
                                    //   'nip' => ?string, 'gambar_data_uri' => string, 'waktu' => string]]
        public array $verifikasi,   // ['kode' => string, 'url' => string, 'qr_svg' => string]
        public array $meta,         // ['versi' => int, 'diterbitkan_pada' => string, 'halaman_total' => ?int]
    ) {}
}
```

Urutan bagian di PDF: pembukaan, pokok pembahasan, keputusan, tindak lanjut, usulan (opsional ditampilkan), penutup.

#### B6.6 Kunci pengaturan (pemilik C, dibaca A)

Dibaca lewat `App\Support\Settings::get(string $key, mixed $default = null)`. Sebelum C selesai (target M1), A memakai `config('sinora.*')` sebagai cadangan dengan kunci yang sama.

| Kunci | Tipe | Default |
|---|---|---|
| `instansi.nama` | string | `Badan Riset dan Inovasi Daerah Kota Makassar` |
| `instansi.alamat` | string | `""` |
| `instansi.logo_path` | string\|null | `null` |
| `instansi.kop_baris` | string[] | `["PEMERINTAH KOTA MAKASSAR", "BADAN RISET DAN INOVASI DAERAH"]` |
| `penandatangan.default` | string[] | `["notulis", "pimpinan"]` |
| `retensi.audio_hari` | int\|null | `null` (tidak dihapus) |
| `webhook.sigap.url` | string\|null | `null` |
| `webhook.sigap.secret` | string\|null | `null` |

#### B6.7 Status dan enum bersama

| Enum | Nilai |
|---|---|
| `meetings.status` | `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final` |
| `minutes.status` | `draft`, `awaiting_signature`, `final` |
| `minute_items.section` | `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `users.role` | `notulis`, `pimpinan`, `admin` |
| `signatures.role` | `notulis`, `pimpinan` |
| `topics.source` | `agenda`, `detected`, `manual` |

Pemetaan nama tabel ke ERD SRS: `meetings` = rapat, `recordings` = rekaman, `speakers` = pembicara, `transcript_segments` = segmen_transkrip, `minutes` = notula, `minute_items` = butir_notula (tindak lanjut disimpan sebagai butir dengan `section = tindak_lanjut` beserta `assignee` dan `due_date`), `signatures` = tanda_tangan, `published_documents` = dokumen_final, `glossary_terms` = glosarium, `activity_log` = log_audit. Perbedaan ini dicatat di SDD.

#### B6.8 Proses perubahan kontrak

1. Buka PR ke `contracts/` dengan label `contract-change`, jelaskan alasan.
2. Perubahan **aditif** (field opsional baru) menaikkan versi minor (`1.0` → `1.1`) dan boleh langsung dipakai.
3. Perubahan **merusak** (hapus/ganti nama field, ubah makna) menaikkan versi mayor dan wajib disepakati di rapat mingguan.
4. Catat di `contracts/CHANGELOG.md`. CI `ci-contracts.yml` memvalidasi fixture terhadap skema.
5. Perbarui bagian B6 di ketiga panduan.

### B7. Jadwal, milestone, dan titik tunggu

Pekan mengikuti jadwal SRS (Pekan 1 dimulai 18 September 2026).

| Milestone | Pekan (tanggal) | Isi | Tanda selesai |
|---|---|---|---|
| **M0 Fondasi** | Pekan 2 (25 Sep s.d. 1 Okt) | Repo, CODEOWNERS, CI dasar, compose dasar, kontrak v1.0 + fixture, skeleton web dan AI, mock AI | `docker compose up` menjalankan web + mock AI; CI hijau |
| **M1 Jalur masing-masing** | Pekan 3 s.d. 5 (2 s.d. 22 Okt) | Web: auth, rapat, rekam, unggah, dispatch ke mock, editor dari fixture. AI: CLI STT + diarisasi + ekstraksi v0. Platform: dataset, benchmark STT/diarisasi, templat PDF v0, admin | Tiap jalur didemokan terpisah |
| **M2 Integrasi** | Pekan 6 s.d. 7 (23 Okt s.d. 5 Nov) | Web memakai AI asli; PDF end-to-end; tanda tangan | Rekaman nyata → notula PDF bertanda tangan |
| **M3 MVP** | Pekan 8 (6 s.d. 12 Nov) | Stabilisasi + demo MVP ke mitra | Demo lulus skenario MVP |
| **M4 Fitur lengkap** | Pekan 9 s.d. 11 (13 Nov s.d. 3 Des) | Grounding UI, pemetaan pembicara, topik, QR, live, retry, admin lengkap | Semua KF Tinggi selesai |
| **M5 Evaluasi dan UAT** | Pekan 12 s.d. 13 (4 s.d. 17 Des) | API publik + webhook, evaluasi KNF-19 s.d. 22, UAT mitra, uji kegunaan | Laporan evaluasi + UAT |
| **M6 Serah terima** | Pekan 14 (18 s.d. 24 Des) | Dokumentasi, manual, video, Expo | Paket serah terima |

**Titik tunggu (dependensi) dan cara menghindarinya:**

| # | Siapa menunggu | Menunggu apa | Kapan | Selama menunggu, kerjakan |
|---|---|---|---|---|
| T1 | A, B | C membuat repo, CODEOWNERS, proteksi branch | Hari 1 M0 (± 2 jam) | Pelajari kontrak, siapkan lingkungan lokal |
| T2 | A, B, C | Rapat kesepakatan kontrak v1.0 (1 sampai 2 jam) | Hari 2 M0 | Skeleton di folder sendiri |
| T3 | A | Mock AI dari B | Akhir M0 | Tidak perlu menunggu: A baru butuh di Pekan 4; sementara pakai fixture langsung |
| T4 | C | Layout dasar Livewire dan model `User` dari A | Hari 3 M1 | Infra, CI, dataset |
| T5 | C | Migrasi `published_documents` dari A (untuk halaman verifikasi) | Akhir Pekan 3 | Templat PDF dengan fixture DTO |
| T6 | A | Templat PDF v0 dari C | Pekan 6 | Pakai templat sementara polos |
| T7 | A | Pipeline AI asli dari B | Pekan 6 | Mock mode dengan fixture |
| T8 | C | Modul ekstraksi v0 dari B (untuk benchmark LLM) | Akhir Pekan 5 | Benchmark STT dan diarisasi, anotasi data |
| T9 | B | Laporan benchmark model dari C (ADR-002) | Akhir Pekan 6 | Pakai kandidat default di `configs/default.yaml` |
| T10 | Semua | UAT butuh semua fitur | Pekan 12 | Tidak dapat dihindari; siapkan skenario UAT lebih awal |
| T11 | C | Dokumentasi API (Scribe) dari A | Pekan 13 | Manual pengguna |
| T12 | C | Akses GPU untuk benchmark | Pekan 3 s.d. 6 | Data publik: Kaggle/Colab GPU. Data Brida: PC RTX 3060 sesuai jadwal pakai dengan B |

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
6. Tidak memanggil layanan AI eksternal dari kode aplikasi.
7. Menanyakan dulu sebelum menambah dependensi besar atau mengubah arsitektur; mencatat keputusan di `docs/adr/`.
