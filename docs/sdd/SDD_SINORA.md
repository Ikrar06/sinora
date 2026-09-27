# Dokumen Perancangan Perangkat Lunak (SDD) SINORA

- **Versi:** 0.1 (kerangka) · **Status:** draf, target selesai Pekan 4 (15 Oktober 2026)
- **Koordinator:** Orang C · **Kontributor:** A (web, basis data), B (layanan AI), C (infrastruktur, evaluasi)
- **Rujukan:** SRS revisi 0.4 (`docs/srs/`), kontrak 2.0 (`contracts/`), ADR-001 s.d. ADR-003 (`docs/adr/`), catatan rapat mitra 2 (`docs/mitra/`)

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
| Aplikasi web | Shared hosting | Laravel, Livewire 3, MySQL 8 | Autentikasi, rapat, editor narasi, tanda tangan, PDF, API baca-saja |
| Peramban | Perangkat pengguna | JS (unggah bertahap, IndexedDB, wavesurfer, signature_pad) | Unggah dan rekam audio **langsung ke layanan AI** |
| Layanan AI | Mesin GPU | FastAPI, RQ, Redis, faster-whisper, pyannote, Ollama | Unggahan, pemutar, pipeline batch, transkrip live |

Alur utama (UC-04 → UC-05 → UC-07 → UC-09):

1. Peramban meminta JWT `upload` (15 menit) ke web, lalu mengunggah audio bertahap ke `AI_PUBLIC_URL/v1/uploads`.
2. Web mengirim `POST /v1/jobs` (Bearer `AI_API_KEY`); AI memproses dan mengirim callback HMAC bertimestamp (`AI_CALLBACK_SECRET`). Scheduler web melakukan polling sebagai cadangan.
3. Web mengambil `AiResult` 2.0, menyimpannya di MySQL, dan menampilkan narasi beserta bukti.
4. Notulis menyunting, menyalin teks, menandatangani; web merender PDF dengan DomPDF.

### 2.2 Keputusan arsitektur
ADR-001 (stack awal), ADR-002 (model dan pola pipeline), ADR-003 (web di shared hosting, AI di mesin GPU lewat HTTPS, tanpa volume bersama).

## 3. Rancangan data [A]

- ERD dan pemetaan tabel ke ERD SRS (B6.7): `meetings`, `recordings` (`ai_upload_id`), `speakers`, `transcript_segments`, `topics`, `minutes`, `minute_items` (`section = jalannya_rapat` untuk narasi), `signatures`, `published_documents`, `glossary_terms` [C], `app_settings` [C], `activity_log`.
- Aturan versi notula dan penguncian status `final` (KNF-06).

## 4. Rancangan aplikasi web [A]

Rute, komponen Livewire, domain `app/Domain/Notulensi/`, klien AI dan penerbit token, antrean berbasis basis data, kebijakan akses, formatter Salin Teks, penerbitan PDF.

## 5. Rancangan layanan AI [B]

Tahap pipeline (`normalize`, `diarize`, `transcribe`, `clean`, `segment`, `extract`, `compose`, `validate`), checkpoint, manajemen VRAM, unggahan dan pemutar, transkrip live, mode mock.

## 6. Rancangan antarmuka pengguna [A]

Dasbor, formulir rapat, unggah, progres, editor Jalannya Rapat (narasi, transkrip, pemutar), tanda tangan. Modul admin dan halaman verifikasi [C].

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
_Diisi Pekan 7 (C5.5)._

### 8.7 Risiko terbuka: skema kontrak di host web
Web memvalidasi hasil AI terhadap `contracts/schemas/ai_result.schema.json` (B6.4), dan tes web membaca skema serta fixture dari `contracts/` di root repo. Di shared hosting hanya isi `apps/web` yang diunggah, sehingga folder `contracts/` **tidak tersedia** saat produksi.

- **Arah solusi:** saat build rilis, skema yang dipakai saat runtime disalin ke dalam `apps/web` (misalnya `apps/web/resources/contracts/`), dan kode membaca path itu lewat satu konfigurasi, bukan path relatif ke root repo. Fixture tetap hanya untuk tes.
- **Keputusan:** diambil bersama A saat `ImportAiResult` (M1), lalu dicatat di ADR bila mengubah proses rilis.
- **Deteksi:** profil `shared-hosting-like` hanya memasang `apps/web`, sehingga validasi skema yang masih merujuk `contracts/` di root gagal di sana sebelum rilis.

## 9. Keamanan dan privasi [A, B, C]
Autentikasi, peran, sesi 30 menit, JWT 15 menit, HMAC, signed URL, log audit, pemrosesan AI lokal (KNF-01), UU 27/2022.

## 10. Rancangan pengujian dan evaluasi [C]
Tes unit dan fitur per komponen, E2E Playwright terhadap profil `dev`, uji profil `shared-hosting-like`, evaluasi kualitas (`eval/`, KNF-19 s.d. KNF-22), gladi dan uji mitra.

## 11. Keterlacakan
Matriks KF/KNF → komponen → tes. _Diisi setelah bagian 3 s.d. 6 lengkap._
