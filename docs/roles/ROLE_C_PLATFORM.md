# Panduan Orang C: Platform, Data, dan QA Engineer

**Proyek:** SINORA, Sistem Notulensi Rapat Otomatis · Project 2 RPL · Mitra Brida Kota Makassar
**Peran:** Pemilik repo, lingkungan pengembangan dan uji, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, dan QA
**Cara pakai:** simpan file ini sebagai `docs/roles/ROLE_C_PLATFORM.md`. Bagian C1 sampai C14 khusus untuk kamu; Bagian Bersama (B1 sampai B8) di akhir file sama untuk seluruh tim.
**Revisi:** disesuaikan dengan rapat mitra 2 (25 September 2026), kontrak 2.0, ADR-002, dan ADR-003.

---

## C1. Ringkasan tanggung jawab

Kamu adalah orang yang membuat dua orang lain bisa bekerja tanpa saling menunggu, dan orang yang membuktikan dengan angka bahwa SINORA bekerja. Target deploy berubah (ADR-003): web di **shared hosting** (PHP + MySQL, tanpa Node, Chromium, ffmpeg, Redis, atau Docker), layanan AI di mesin GPU lewat HTTPS. Lingkunganmu harus bisa meniru keduanya.

| Area | Kebutuhan SRS |
|---|---|
| Repo GitHub, proteksi, CODEOWNERS, template, board | Fondasi M0 |
| Compose profil `dev` dan `shared-hosting-like`, compose GPU untuk AI, env, NVIDIA toolkit | KNF-26, BT-03, BT-04, ADR-003 |
| CI (web, AI, kontrak) | KNF-28 |
| Cadangan dan pemulihan | KNF-18 |
| Retensi audio (lewat API AI) | KNF-07 |
| Modul admin: pengguna, pengaturan, glosarium, token API | KF-19, KF-20, KF-13 (data), KNF-09 (pengelolaan token) |
| Templat PDF notula meniru halaman notula SIGAP, kompatibel DomPDF | KF-15 (desain), BT-05 |
| Halaman verifikasi publik | KF-16 (halaman, prioritas Sedang), UC-10 |
| Dataset, anotasi, benchmark model (finalisasi ADR-002) | ADR-002, T8, T9 |
| Evaluasi kualitas AI, termasuk kualitas narasi | KNF-19, KNF-20, KNF-21, KNF-22, DER |
| Uji kinerja | KNF-11, KNF-13, KNF-15 |
| Gladi uji mitra (M3), uji mitra (M5), uji kegunaan, UAT | KNF-24, KNF-25, rapat mitra 2 (keputusan e) |
| Tes end-to-end | Semua UC |
| Dokumentasi: SDD, ADR, SRS 0.4 (.docx), panduan pengguna, video, dokumentasi API | KNF-29 |
| Koordinasi mitra (templat, isu terbuka IS-01 s.d. IS-14) | Lampiran B SRS, `docs/srs/kebutuhan.md` |

## C2. Path milikmu

- File root, `.github/**`, `infra/**`, `eval/**`, `e2e/**`, `docs/**`
- Di dalam `apps/web/` (lihat B2): `resources/views/pdf/**`, `resources/views/verify/**`, `VerificationController.php`, `app/Livewire/Admin/**`, `resources/views/livewire/admin/**`, `GlossaryTerm.php`, `AppSetting.php`, `Support/Settings.php`, migrasi glosarium dan pengaturan, `PurgeRecordings.php`, `routes/admin.php`, `routes/verify.php`

Yang kamu **sediakan untuk anggota lain**:

| Untuk | Apa | Target | Titik tunggu |
|---|---|---|---|
| A, B | Repo + proteksi + CODEOWNERS + template | Hari 1 M0 (selesai) | T1 |
| A, B | `.env.example` 2.0, compose profil `dev` dan `shared-hosting-like`, CI sesuai kontrak 2.0 | Akhir M0 | T13 |
| A | `Settings` + `GlossaryTerm` | Pekan 4 | A memakai cadangan config |
| A | Templat PDF DomPDF v0 | Pekan 5 | T6 |
| B | Laporan benchmark model (finalisasi ADR-002) | Akhir Pekan 6 | T9 |
| B | Rekaman simulasi berlabel | Pekan 4 s.d. 5 | - |
| A, B | Skenario gladi uji mitra dan daftar cek | Pekan 7 | - |
| A, B | Laporan evaluasi + temuan UAT dan uji mitra | Pekan 12 s.d. 13 | - |

## C3. Hari 1 M0: membuat repo (lakukan paling awal, T1)

> **Status (24 Sep 2026):** repo `Ikrar06/sinora`, CODEOWNERS (sudah berisi handle tim), template PR dan issue, label, dan milestone M0 s.d. M6 **sudah dibuat oleh @Ikrar06**. Orang C tidak perlu mengulang langkah di bagian ini dan mulai dari compose dan CI (C5.1, C5.4). Proteksi `main` dan board GitHub Projects diatur manual oleh pemilik repo.

> **Starter kit sudah tersedia** (`sinora-starter.zip`): `CLAUDE.md`, `.claude/rules/`, `.claude/skills/`, `.github/` (CODEOWNERS, template PR, template issue, workflow CI), `.gitignore`, `.editorconfig`, `README.md`, `contracts/` lengkap, `docs/` (SRS .docx dan .md, indeks kebutuhan, ADR, panduan), dan `infra/scripts/setup-github.sh`. Tugasmu di hari 1: ekstrak ke repo baru, ganti handle GitHub di CODEOWNERS, push, lalu jalankan skrip setup. Contoh isi di bawah tetap dipertahankan sebagai rujukan.

```bash
gh repo create <org-atau-akun>/sinora --public --description "SINORA: Sistem Notulensi Rapat Otomatis" --clone
cd sinora
mkdir -p apps/web services/ai contracts/{openapi,schemas,fixtures} eval e2e infra/{docker,env,scripts} docs/{srs,sdd,adr,roles,manual,api} .github/{workflows,ISSUE_TEMPLATE}
# salin ketiga panduan ke docs/roles/, SRS v0.3 dan gambar ke docs/srs/
git add . && git commit -m "chore: struktur awal repo" && git push -u origin main
gh repo edit --enable-auto-merge --delete-branch-on-merge
```

Lalu, di pengaturan GitHub:

1. **Undang A dan B** sebagai kolaborator dengan akses Write.
2. **Proteksi `main`** (Settings → Branches atau Rulesets): wajib PR, minimal 1 approval, wajib review dari Code Owners, status check CI wajib lulus, larang force push.
3. **Labels:** `peran:A`, `peran:B`, `peran:C`, `contract-change`, `bug`, `mitra`, `gpu-schedule`, `kf:KF-01` s.d. `kf:KF-24` (skrip `gh label create`).
4. **Milestones** M0 s.d. M6 dengan tanggal dari B7.
5. **GitHub Projects** board: Backlog, Pekan Ini, Dikerjakan, Review, Selesai. Impor checklist dari ketiga panduan sebagai issue.

`.github/CODEOWNERS` (ganti handle):

```
*                                   @handle-C
/apps/web/                          @handle-A
/apps/web/resources/views/pdf/      @handle-C
/apps/web/resources/views/verify/   @handle-C
/apps/web/app/Http/Controllers/VerificationController.php @handle-C
/apps/web/app/Livewire/Admin/       @handle-C
/apps/web/resources/views/livewire/admin/ @handle-C
/apps/web/app/Models/GlossaryTerm.php @handle-C
/apps/web/app/Models/AppSetting.php   @handle-C
/apps/web/app/Support/Settings.php    @handle-C
/apps/web/app/Console/Commands/PurgeRecordings.php @handle-C
/apps/web/routes/admin.php          @handle-C
/apps/web/routes/verify.php         @handle-C
/services/ai/                       @handle-B
/contracts/                         @handle-A @handle-B
/eval/ /e2e/ /infra/ /docs/ /.github/ @handle-C
```

Catatan: migrasi milikmu diberi nama mengandung `glossary` atau `app_settings`; tambahkan pola spesifiknya ke CODEOWNERS setelah file dibuat.

`.github/pull_request_template.md`:

```markdown
## Ringkasan
## Kebutuhan terkait (KF/KNF/UC)
## Cara menguji
## Tangkapan layar (jika UI)
## Dampak ke kontrak
- [ ] Tidak ada
- [ ] Ada (label contract-change, CHANGELOG diperbarui, panduan B6 diperbarui)
## Checklist
- [ ] Tes ditulis dan lulus
- [ ] Linter lulus
- [ ] Tidak ada rahasia, audio, atau model yang ikut ter-commit
```

Template issue: `tugas.md` (deskripsi, KF, kriteria selesai, peran) dan `bug.md` (langkah, harapan, kenyataan, log).

## C4. `CLAUDE.md` di root (buat di M0)

> **Catatan:** `CLAUDE.md` di root repo adalah versi yang berlaku. Contoh di bawah hanya rujukan awal; jika berbeda, ikuti file di root (termasuk aturan 11 dan 12 tentang atribusi Claude dan pengaturan GitHub).

```markdown
# SINORA · aturan untuk Claude Code

Proyek: aplikasi notulensi rapat otomatis untuk Brida Kota Makassar. Acuan: docs/srs/, kontrak: contracts/.
Setiap anggota punya panduan di docs/roles/: ROLE_A_WEB.md (Laravel), ROLE_B_AI.md (Python AI), ROLE_C_PLATFORM.md (platform, data, QA).

## Aturan wajib
1. Tanyakan dulu: "Saya Orang A, B, atau C?" jika belum disebutkan, lalu baca panduan peran itu.
2. Hanya ubah path milik peran tersebut (lihat tabel kepemilikan di panduan, bagian B2, dan .github/CODEOWNERS).
3. Jangan ubah contracts/ tanpa instruksi eksplisit berlabel contract-change.
4. Kerja di branch baru, bukan main. Nama branch: web/, ai/, plat/, eval/, contract/.
5. Tulis tes untuk setiap perubahan. Jalankan linter dan tes sebelum commit.
6. Commit memakai Conventional Commits dan menyebut ID kebutuhan (KF-xx/KNF-xx) bila relevan.
7. Dilarang memakai layanan AI eksternal (OpenAI, Gemini, dan sejenisnya) di kode aplikasi, termasuk Web Speech API. Pengecualian: opsi LLM eksternal di layanan AI untuk instalasi di luar Brida (ADR-006), mati secara bawaan.
8. Dilarang commit .env, token, audio, model, atau data rapat.
9. Teks antarmuka memakai bahasa Indonesia.
10. Keputusan arsitektur baru dicatat di docs/adr/ dan ditanyakan ke manusia sebelum dikerjakan.

## Perintah umum
- Web: cd apps/web && composer test && ./vendor/bin/pint --test && ./vendor/bin/phpstan
- AI: cd services/ai && uv run ruff check . && uv run mypy sinora_ai && uv run pytest -m "not gpu"
- Kontrak: contracts/validate.sh
- Semua layanan: docker compose -f infra/docker-compose.yml --profile dev up
```

Juga buat `README.md` (gambaran proyek, cara menjalankan, tautan panduan), `.editorconfig`, dan `.gitignore` root yang mengabaikan: `.env*` kecuali `.env.example`, `*.wav`, `*.mp3`, `*.m4a`, `*.webm`, `*.mp4` (kecuali `contracts/fixtures/sample_meeting_30s.wav`), tangkapan layar mitra, `.data/`, `eval/data/`, `models/`, `node_modules/`, `vendor/`, `__pycache__/`, `.venv/`.

## C5. Infrastruktur

Tidak ada lagi volume bersama antara web dan AI (B6.1). Web dan AI hanya terhubung lewat HTTP sesuai kontrak 2.0.

### C5.1 Docker Compose

`infra/docker-compose.yml` (pengembangan dan uji) dengan profil:

- **`dev`**: `mysql` dan `ai-mock` (image AI dengan `SINORA_AI_MODE=mock`, tanpa GPU, JWT dan CORS aktif). Web dijalankan native di laptop A atau lewat layanan `web`. **Tanpa Redis** untuk web dan tanpa volume bersama.
- **`shared-hosting-like`**: meniru shared hosting untuk uji sebelum rilis. `web` (PHP-FPM + nginx atau Apache) hanya dengan ekstensi yang dikonfirmasi di IS-09, `mysql`, dan `cron` yang menjalankan `php artisan schedule:run` tiap menit. Tanpa Redis, Node, Chromium, ffmpeg, dan tanpa worker antrean yang terus hidup. Aset `public/build` sudah dibangun sebelumnya. Batas unggah PHP disetel kecil (misalnya 8 MB) untuk membuktikan audio tidak pernah melewati web.

`infra/docker-compose.gpu.yml` (mesin GPU, milik B untuk image, milikmu untuk compose): `ai-api`, `ai-worker`, `redis` (hanya AI), `ollama`, dengan GPU lewat `deploy.resources.reservations.devices` driver nvidia. Volume: `ai_data` (unggahan dan checkpoint, hanya AI), `models` (cache Whisper, pyannote, embedding), `ollama` (model LLM).

Volume web: `mysql_data`, `web_storage` (`storage/app/private`: tanda tangan dan PDF), `backups`.

Publikasi port: `web` (8000) dan `ai-api` (8100). Untuk demo, `ai-api` dijangkau browser lewat tunnel HTTPS; `APP_URL` web menjadi origin CORS AI.

### C5.2 Dockerfile web (`infra/docker/web.Dockerfile`)

- Base PHP 8.3 FPM + nginx (atau image serbaguna).
- Ekstensi: `pdo_mysql`, `gd`, `intl`, `zip`, `bcmath`, `exif`, `mbstring`, `dom`, `fileinfo` (DomPDF butuh `dom`, `mbstring`, `gd`). **Tidak ada** `redis`, `pcntl` wajib, ffmpeg, Chromium, atau Node di image akhir.
- Tahap build aset terpisah (multi-stage): `npm ci && npm run build` di tahap Node, lalu hanya `public/build` yang disalin ke image akhir.
- Font untuk PDF: font yang didukung DomPDF (misalnya DejaVu atau font yang di-embed sesuai templat).
- Uji: `php artisan about`, render PDF contoh di dalam container dengan kedua fixture `notula_pdf_data`.

`services/ai/Dockerfile` milik B; kamu hanya memakainya di compose.

### C5.3 `.env.example` (`infra/env/.env.example`)

Variabel B6.1 + variabel Laravel + variabel AI, masing-masing berkomentar:
- Web: `APP_URL`, `AI_SERVICE_URL`, `AI_PUBLIC_URL`, `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET` (kontrak 2.1, menggantikan `AI_SHARED_SECRET`), `AI_CALLBACK_URL`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`, `SESSION_LIFETIME=30`. **Hapus** `SINORA_DATA_DIR` bersama, `AI_PUBLIC_WS_URL` (diganti `AI_PUBLIC_URL`), dan `REDIS_*` untuk web.
- AI: `SINORA_AI_MODE`, `SINORA_AI_JOBS_BACKEND` (`mock` atau `pipeline`), `SINORA_AI_DATA_DIR`, `SINORA_MODEL_DIR`, `HF_HOME`, `HF_HUB_OFFLINE=1`, `OLLAMA_HOST`, `APP_URL` (origin CORS), `REDIS_URL` (hanya AI).
- `infra/scripts/gen-secrets.sh` mengisi `APP_KEY`, `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET`, `DB_PASSWORD`, dan `DB_ROOT_PASSWORD`.

### C5.4 CI (`.github/workflows/`)

| Workflow | Pemicu | Langkah |
|---|---|---|
| `ci-web.yml` | perubahan `apps/web/**`, `contracts/**` | setup PHP (tanpa ekstensi redis) + Node untuk build aset, `composer install`, `npm ci && npm run build`, `pint --test`, `phpstan`, `pest` dengan MySQL service dan driver `database`, render PDF DomPDF dari fixture |
| `ci-ai.yml` | perubahan `services/ai/**`, `contracts/**` | setup uv, `ruff check`, `mypy`, `pytest -m "not gpu"` |
| `ci-contracts.yml` | perubahan `contracts/**` | **`contracts/validate.sh`** (semua fixture 2.0, live per baris, OpenAPI) menggantikan daftar perintah lama |
| `ci-infra.yml` | perubahan `infra/**` | shellcheck, validasi compose (`dev`, `shared-hosting-like`, GPU), uji `gen-secrets` |
| `ci-e2e.yml` | nightly + manual + PR `e2e/**` dan `apps/web/resources/**` | compose profil `shared-hosting-like` (web, cron, AI mock), jalankan Playwright |

Jadikan `ci-web`, `ci-ai`, dan `ci-contracts` sebagai status check wajib di proteksi `main`.

### C5.5 Cadangan dan pemulihan (KNF-18)

- Web: setiap hari 02.00 WITA `mysqldump` + arsip `storage/app/private` (tanda tangan, PDF) ke `backups`, simpan 7 harian + 4 mingguan. Di shared hosting, gunakan fitur cadangan hosting atau cron `mysqldump` sesuai IS-09.
- AI: checkpoint teks di `ai_data` ikut dicadangkan; audio tidak dicadangkan (dihapus oleh retensi).
- `infra/scripts/restore.sh` + dokumen `docs/manual/pemulihan.md`. **Uji pemulihan** di Pekan 12 dan catat hasilnya.

### C5.6 Retensi audio (KNF-07)

- `php artisan sinora:purge-recordings` (dijadwalkan harian oleh A di scheduler; kamu yang menulis perintahnya).
- Membaca `retensi.audio_hari`. Jika bukan null: untuk rapat `final` yang terbit lebih lama dari N hari, panggil `DELETE /v1/uploads/{ai_upload_id}` lewat klien AI dari A, isi `recordings.purged_at` dan `upload_status = deleted`, catat di activity log. Transkrip dan PDF tetap disimpan. Tidak ada berkas audio di sisi web.
- Opsi `--dry-run`. Tes dengan Pest dan `Http::fake()`.

## C6. Modul admin di Laravel (KF-19, KF-20, KNF-09)

Dibangun di atas layout dan komponen UI dari A (T4, Hari 3 Pekan 3). Rute di `routes/admin.php` dengan prefix `/admin`, middleware `auth` + gate `admin`.

| Halaman | Komponen | Isi |
|---|---|---|
| `/admin/users` | `Admin\UserIndex`, `Admin\UserForm` | Daftar, tambah (nama, NIP, jabatan, email, peran), kirim tautan aktivasi, ubah, **nonaktifkan** (bukan hapus), tolak email ganda (UC-12) |
| `/admin/settings` | `Admin\SettingsForm` | Kunci B6.6: identitas instansi, logo kiri (pemerintah kota) dan logo kanan (instansi) (PNG/JPEG maks 1 MB), baris kop, penanda tangan default (`notulis`), retensi audio; pratinjau templat (UC-13). Tidak ada pengaturan webhook |
| `/admin/glossary` | `Admin\GlossaryIndex` | CRUD istilah + impor CSV (`istilah,keterangan`) + ekspor. Glosarium dipakai AI untuk koreksi istilah di tahap `clean` |
| `/admin/api-tokens` | `Admin\ApiTokenIndex` | Buat token Sanctum dengan ability `minutes:read` untuk endpoint baca-saja (KF-17); token hanya ditampilkan sekali; cabut token |

Tabel milikmu:
- `glossary_terms`: `id`, `term` unique, `note` nullable, timestamps.
- `app_settings`: `key` primary, `value` json, timestamps.

`App\Support\Settings::get($key, $default)`: baca dari cache (driver `database`, invalidasi saat disimpan), jatuh ke `config('sinora.'.$key)` lalu `$default`. `Settings::set($key, $value)` untuk halaman pengaturan. Seed nilai default B6.6.

Semua aksi admin dicatat di activity log (KNF-08). Tes Pest untuk otorisasi (non-admin ditolak), validasi, dan nonaktifkan akun.

## C7. Templat PDF notula (KF-15, BT-05)

Acuan tata letak: **halaman notula SIGAP** yang dideskripsikan di `docs/mitra/2026-09-25_rapat-mitra-2.md` (bagian 5, termasuk sketsa ASCII). Tangkapan layar asli ada di Google Drive tim, tidak di-commit.

- **Susunan:** kop (logo pemerintah kota kiri, baris kop, logo instansi kanan, garis) → `NOTULA RAPAT` (tebal, bergaris bawah) + nama acara (huruf besar) → **A. KEGIATAN RAPAT** (Hari / Tanggal, Waktu, Tempat, Acara / Pembahasan, Pimpinan Rapat, Peserta Rapat, Notulis; label, titik dua, isi) → **B. PELAKSANAAN KEGIATAN** (paragraf bernomor, rata kiri-kanan, indentasi gantung; lalu tindak lanjut bila ada) → blok tanda tangan kanan ("Makassar, <tanggal>", "Notulis Kegiatan,", gambar, nama tebal bergaris bawah, jabatan; pimpinan di kiri bila ada) → footer (identitas SINORA, ID dokumen, waktu cetak, QR di kanan bila `verifikasi` tidak null) dan nomor halaman.
- Halaman notula SIGAP tidak memakai kop; PDF mandiri SINORA **memakai kop** karena berdiri sendiri. Judul "PELAKSANA" (SIGAP) vs "PELAKSANAAN" menunggu IS-11; buat mudah diganti.
- Jangan meniru lencana "SIGAP NOTULENSI — DOKUMEN RESMI"; SINORA tidak mengklaim sebagai dokumen SIGAP.
- **Kompatibel DomPDF:** tata letak dengan tabel, tanpa flex/grid dan tanpa CSS modern yang tidak didukung; semua gambar data URI PNG/JPEG (logo, tanda tangan, QR PNG); header/footer dengan elemen `position: fixed` DomPDF dan skrip halaman untuk nomor halaman; font yang didukung DomPDF.
- **Data:** `NotulaPdfData` 2.0 (B6.5, `contracts/schemas/notula_pdf_data.schema.json`). Buat `resources/views/pdf/_preview_data.php` dari `contracts/fixtures/notula_pdf_data.example.json`; pratinjau di `/dev/pdf-preview`.
- **Uji:** narasi panjang (10 halaman), nama panjang, tanpa pimpinan, tanpa tindak lanjut, `verifikasi` null (fixture minimal), dua penanda tangan. Pastikan teks bisa dicari dan disalin (KA-08). Bandingkan visual dengan sketsa dan tangkapan layar SIGAP.

## C8. Halaman verifikasi publik (UC-10, KF-16), prioritas Sedang (M4)

Rute di `routes/verify.php` (publik, throttle 30 permintaan per menit per IP):

- `GET /v/{code}`: tampilkan acara, tanggal rapat, nama penanda tangan, dan waktu terbit dari `published_documents` (tabel milik A, T5). Kode tidak ditemukan → pesan "dokumen tidak terdaftar". **Tidak menampilkan isi notula atau transkrip.**
- `POST /v/{code}/check`: unggah PDF (maks 20 MB, hanya `application/pdf`; sesuaikan dengan batas unggah shared hosting IS-09), hitung SHA-256 di server, bandingkan, tampilkan "Asli dan belum diubah" atau "Tidak cocok dengan dokumen terdaftar". Berkas unggahan tidak disimpan.
- Desain sederhana, ramah ponsel (pemeriksa memindai QR dari ponsel).
- Tes Pest: kode valid, kode salah, PDF cocok, PDF diubah satu byte.

## C9. Dataset dan evaluasi

### C9.1 Sumber data (tanpa rekaman Brida pada awalnya)

| Sumber | Jumlah target | Kegunaan | Aturan |
|---|---|---|---|
| Rapat terbuka DPR RI + laporan singkat resmi | 5 sampai 8 rapat | Recall keputusan (acuan: kesimpulan di laporan singkat), WER potongan | Data publik; simpan di drive tim, bukan di Git; catat URL dan tanggal di manifest |
| Simulasi rapat oleh tim | 5 skenario × 20 sampai 60 menit | WER, DER, segmentasi, recall, kualitas narasi, halusinasi, kondisi ruangan | Semua peserta menandatangani formulir persetujuan |
| Rekaman pertemuan dengan mitra | 1 sampai 2 | Logat dan kondisi nyata | Izin mitra; hanya di perangkat tim |
| Rekaman contoh dari mitra untuk uji (IS-12) | Sesuai mitra | Gladi dan uji mitra | **Hanya di perangkat tim** |
| Rapat internal kampus | 2 sampai 3 | Variasi | Izin peserta |
| Rapat Brida asli | Sesuai izin (Pekan 10 dst.) | Evaluasi akhir | **Hanya di PC lokal**, tidak ke Colab, tidak ke Git, tidak ke drive publik |

### C9.2 Skenario simulasi (`eval/scenarios/`)

Setiap skenario ditulis sebagai **kerangka**, bukan naskah kata per kata: peran (3 sampai 5 orang), agenda (atau sengaja tanpa agenda), pembukaan dan penutupan oleh pimpinan, daftar keputusan dan tindak lanjut yang **harus** muncul (acuan), serta "jebakan":

1. Koordinasi verifikasi berkas inovasi daerah (IGA): angka, tanggal, istilah OPD/IGA/RKPD, pembagian tugas per OPD.
2. Persiapan penilaian Indeks Inovasi Daerah bersama beberapa OPD: banyak pembicara, banyak tindak lanjut.
3. Evaluasi pengembangan SIGAP: istilah teknis, **keputusan yang direvisi** di tengah rapat.
4. Diskusi kajian dengan akademisi: diskusi panjang, **hampir tanpa keputusan** (menguji halusinasi keputusan).
5. Rapat singkat mendadak **tanpa agenda** dan tanpa pembukaan formal, gaya santai, logat Makassar kental (menguji narasi tidak mengarang pembukaan).

Jebakan yang ditanam: usulan yang ditolak, obrolan keluar topik, suara tumpang tindih, jeda hening panjang, peserta terlambat, dering ponsel, jarak mikrofon berbeda. Rekam dengan dua perangkat sekaligus (laptop di tengah meja dan ponsel di ujung meja). Formulir persetujuan di `eval/consent/`.

### C9.3 Anotasi (`eval/annotations/<rec_id>/`, hanya teks yang di-commit)

| Berkas | Isi | Alat |
|---|---|---|
| `manifest.yaml` (root `eval/`) | id, sumber, URL/izin, durasi, perangkat, split (dev/test), catatan | - |
| `transcript_excerpt.json` | `{ "start_ms", "end_ms", "text" }` transkripsi manual 10 menit per rekaman | Audacity / editor teks |
| `diarization.rttm` | acuan siapa bicara kapan (seluruh rekaman, karena DER dihitung tanpa UEM) | Label track Audacity → `eval/scripts/pra_anotasi.py selesai` |
| `topics_ref.json` | batas topik acuan `[{ "start_ms", "end_ms", "title" }]` | Label track Audacity |
| `reference_notula.json` | `{ "items": [{ "id", "section", "text" }], "narrative": ["..."] }` keputusan, tindak lanjut, usulan penting, dan narasi jalannya rapat acuan | Dari kerangka skenario atau laporan singkat DPR |

Draf semua berkas di atas bisa dibuat dari keluaran AI dengan `eval/scripts/pra_anotasi.py buat` lalu dikoreksi di Audacity (lihat `eval/README.md`); acuan tetap harus didengar ulang seluruhnya.

Pisahkan **dev** (untuk menyetel prompt) dan **test** (hanya untuk laporan akhir, tidak dipakai menyetel). Anotasi dari rekaman mitra atau rapat Brida asli **tidak di-commit** karena repo publik; simpan di drive tim. Yang di-commit hanya anotasi data publik dan simulasi tim yang pesertanya setuju.

### C9.4 Metrik (`eval/scripts/metrics/`)

| Metrik | Cara | Target (KNF) |
|---|---|---|
| WER dan CER | `jiwer` pada potongan 10 menit; normalisasi huruf kecil, tanda baca, spasi | WER ≤ 20% (KNF-19) |
| DER | `pyannote.metrics`, collar 0,25 detik | Dilaporkan (tambahan) |
| Segmentasi | Pk dan WindowDiff (`nltk.metrics.segmentation`) pada urutan kalimat | Dilaporkan, dengan vs tanpa agenda |
| Recall keputusan dan tindak lanjut | Cocokkan butir hasil ke acuan: kandidat otomatis (kemiripan embedding ≥ 0,75) lalu **dikonfirmasi manual** di lembar CSV | ≥ 80% (KNF-20) |
| Bukti | % paragraf dan butir final dengan bukti valid atau terkonfirmasi | 100% (KNF-21) |
| Kualitas narasi | Otomatis: urutan kronologis, cakupan segmen, % paragraf bertanda, kandidat fakta baru (angka/nama di luar bukti). Manual: rubrik 1 sampai 5 untuk ketepatan, kelengkapan, kebakuan, dan kesesuaian pola pembukaan–pembahasan–tanya jawab–tindak lanjut–penutupan | ≥ 4/5 (KNF-22) |
| Halusinasi | % paragraf/butir tanpa dukungan di transkrip (periksa manual sampel) + halusinasi ASR pada hening | Dilaporkan |
| Kinerja | `timings_ms` + waktu total per 60 menit audio + puncak VRAM | ≤ 20 menit (KNF-13) |

Skrip `eval/scripts/report.py` menghasilkan `eval/results/<tanggal>_<config>.md` berisi tabel dan grafik.

### C9.5 Benchmark model (finalisasi ADR-002)

ADR-002 berstatus diusulkan dari uji asap B. Tugasmu memfinalkannya dengan data berlabel.

| Tahap | Pekan | Kandidat | Data | Metrik |
|---|---|---|---|---|
| ASR | 3 s.d. 4 | faster-whisper + large-v3-turbo (default) vs Qwen3-ASR-1.7B (penantang), keduanya diarize-then-transcribe tanpa konteks | potongan 10 menit, dev | WER, CER, faktor real-time, VRAM. **Aturan ganti:** penantang menang jika WER ≥ 10% relatif lebih rendah dan waktu ≤ 1,5 kali default |
| Opsi ASR | 4 dan M4 | `hotwords` faster-whisper; `short_segments: merge` dengan filter halusinasi | dev | WER, % istilah glosarium benar, sisipan |
| Diarisasi | 4 | pyannote community-1, dengan/tanpa batas jumlah pembicara | simulasi | DER |
| LLM | 5 s.d. 6 (setelah T8) | Qwen3.5-9B Q4 (default), Gemma 4 12B, SEA-LION v4 8B | **transkrip acuan** (supaya kualitas LLM terisolasi dari ASR) lewat `sinora-ai stage extract` dan `stage compose` | recall, % JSON valid, % bertanda, kualitas narasi, halusinasi, waktu |
| ASR live | M4 | faster-whisper small vs Qwen3-ASR-0.6B | potongan 10 menit | WER, jeda (KNF-12) |

- ASR dan diarisasi bisa langsung dijalankan dengan skrip milikmu sendiri memakai pustaka yang sama (tidak perlu menunggu pipeline B).
- Data publik boleh diuji di GPU Kaggle/Colab. Data lokal di PC RTX 3060 sesuai `gpu-schedule`.
- Hasil: tambahkan bagian hasil benchmark ke `docs/adr/ADR-002-pemilihan-model.md` (tanpa mengubah "Data awal"), ubah status menjadi Diterima. Diputuskan bersama B di rapat mingguan Pekan 6.

### C9.6 Evaluasi akhir (Pekan 12 s.d. 13)

Jalankan pipeline rilis pada **split test** + rekaman Brida (jika ada izin), dalam dua kondisi: dengan agenda dan tanpa agenda. Susun `docs/evaluasi/laporan_evaluasi.md` untuk laporan akhir dan slide Expo.

## C10. QA

- **E2E Playwright (`e2e/`)** mulai Pekan 7 terhadap compose profil `dev` (AI mock): login, buat rapat, unggah audio fixture langsung ke mock AI, tunggu draf, klik paragraf (grounding tersorot), konfirmasi paragraf bertanda, Salin Teks (periksa isi clipboard), tanda tangan notulis, terbit, buka PDF. Verifikasi `/v/{code}` setelah QR aktif (M4).
- **Uji profil `shared-hosting-like`** setiap Hari Integrasi: alur Wajib berjalan tanpa Redis, Node, Chromium, dan ffmpeg; antrean lewat cron.
- **Gladi uji mitra (M3, Pekan 8)** bersama A dan B:
  1. Unggah rekaman 60 menit lewat jaringan setara kantor ke AI (tunnel HTTPS), catat waktu unggah.
  2. Proses selesai ≤ 20 menit (KNF-13); catat `timings_ms`.
  3. Sunting narasi, Salin Teks, ekspor PDF.
  4. **Uji tempel:** kirim contoh teks hasil Salin Teks ke mitra; minta mitra menempelkannya ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP dan mengirim balik PDF hasil ekspornya. Periksa format nomor dan baris baru; catat hasil di IS-14 dan sesuaikan formatter bila perlu. Tim tidak membutuhkan akses SIGAP.
- **Uji mitra dengan rekaman contoh (M5):** mitra membawa rekaman contoh (IS-12). Skenario demo: unggah → proses → tinjau narasi → sunting → Salin Teks → PDF, dan **berakhir dengan mitra menempelkan hasil ke SIGAP di perangkatnya sendiri**. Siapkan rekaman cadangan yang sudah diproses.
- **Uji kinerja (KNF-11, KNF-15):** `k6` atau Locust, 10 pengguna bersamaan membuka dasbor dan editor saat pemrosesan berjalan; 95% ≤ 2 detik.
- **Uji kegunaan (KNF-24, KNF-25):** Pekan 12, minimal 5 peserta non-tim (idealnya staf mitra), tugas: buat rapat → unggah → periksa narasi → salin → ekspor PDF, setelah membaca panduan singkat 1 halaman. Target 80% berhasil tanpa bantuan.
- **UAT bersama mitra (Pekan 12 s.d. 13):** lembar skenario per UC, hasil lulus/gagal, temuan menjadi issue berlabel `mitra`.
- **Uji pemulihan cadangan** (C5.5) dan **uji offline** (internet diputus, web dan AI lokal tetap jalan).

## C11. Dokumentasi

| Dokumen | Pekan | Isi | Kontributor |
|---|---|---|---|
| `docs/sdd/` (SDD) | 3 s.d. 4 | Arsitektur (web shared hosting + AI GPU), desain DB (dari A), desain AI (dari B), infra (kamu), keputusan | Kamu koordinator |
| `docs/adr/` | berjalan | ADR-001 stack, ADR-002 model (finalisasi benchmark), ADR-003 deploy shared hosting, ADR-004 versi stack web, ADR-005 basis data, ADR-006 transkrip live | Semua |
| `docs/mitra/` | berjalan | Catatan rapat mitra (tanpa tangkapan layar dan transkrip, karena repo publik) | Semua |
| `docs/integrasi-sigap.md` | berjalan | Opsi integrasi SIGAP | A, B, kamu |
| `docs/srs/` | Pekan 3 | `.docx` versi 0.4 dibuat ulang dari `SRS_SINORA_v0.4.md` dengan templat 0.3 (selesai 28 September 2026); revisi berikutnya diterapkan ke `.md` lalu `.docx` dibangun ulang | Kamu |
| `docs/api/` | 13 | Keluaran Scribe dari A + contoh integrasi SIGAP | A, kamu |
| `docs/manual/panduan_pengguna.md` | 12 s.d. 14 | Per peran, dengan tangkapan layar SINORA (bukan SIGAP) | Kamu |
| `docs/manual/instalasi.md` | 11 s.d. 13 | Instalasi web di shared hosting, layanan AI di mesin GPU, tunnel, cadangan | Kamu, B |
| Video tutorial | 14 | 5 sampai 7 menit, alur notulis (unggah → narasi → salin → PDF) | Kamu |

## C12. Rencana kerja per pekan

### M0 · Pekan 2 (25 Sep s.d. 1 Okt)
> Repo, CODEOWNERS, template, label, dan milestone sudah dibuat oleh @Ikrar06, begitu juga `CLAUDE.md`, `README.md`, `.gitignore`, dan `.editorconfig` dari starter kit. Compose profil `dev` awal (mysql, redis, ai-mock) sudah digabung (PR #2); tugas di bawah menyesuaikannya dengan kontrak 2.0.
- [x] **Hari 1 pagi:** repo, CODEOWNERS, template, label, milestone (C3), oleh @Ikrar06.
- [ ] Proteksi `main` dan board GitHub Projects (C3), diatur manual oleh pemilik repo. *(repo privat paket Free: API proteksi cabang mengembalikan 403; perlu repo publik atau GitHub Pro)*
- [x] `CLAUDE.md`, `README.md`, `.gitignore`, `.editorconfig` (C4), dari starter kit.
- [x] Review kontrak 2.0 (PR `contract-change`) dan catat pengesahannya. *(2.0 di PR #3, 2.1 di PR #26; dicatat di ADR-001 bagian Pengesahan kontrak)*
- [x] **Perbarui `infra/env/.env.example` (C5.3):** *(PR #13; rahasia 2.1 di PR #26)* hapus `SINORA_DATA_DIR` bersama; ganti `AI_PUBLIC_WS_URL` dengan `AI_PUBLIC_URL`; pastikan `APP_URL` ada dan dipakai sebagai origin CORS AI; set `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`; hapus `REDIS_*` dari bagian web; tambah `SINORA_AI_DATA_DIR` untuk AI; perbarui `gen-secrets.sh` bila perlu.
- [x] **Compose (C5.1):** *(PR #13)* profil `dev` tanpa Redis untuk web dan tanpa volume bersama (mysql + ai-mock); profil baru `shared-hosting-like` (web PHP tanpa Redis/Node/Chromium/ffmpeg, mysql, cron `schedule:run`, batas unggah PHP kecil).
- [x] **CI sesuai kontrak 2.0 (C5.4):** *(PR #13, #36, #38)* `ci-contracts.yml` menjalankan `contracts/validate.sh`; `ci-web.yml` tanpa ekstensi redis dan dengan driver `database`; `ci-infra.yml` memvalidasi profil baru.
- [x] **Perbarui `.claude/rules/`:** *(PR #12, #13, #26)* `web.md` (hapus helper `DataPath`/`SINORA_DATA_DIR`/`/data`; klien AI di `app/Domain/Notulensi/Ai/`; kompatibel shared hosting: tanpa Redis, Node, Chromium, ffmpeg di server; PDF dengan DomPDF), `ai.md` (checkpoint di `SINORA_AI_DATA_DIR`, tanpa konteks antar-potongan, glosarium di tahap `clean`, narasi dengan bukti), dan `platform.md` (profil `shared-hosting-like`, tunnel HTTPS untuk AI).
- [x] Tambah label `kf:KF-24`. *(skrip `setup-github.sh` sudah memuat KF-24 di PR #13; label dibuat pemilik repo, ada di repo per 10 Des, dicentang di #96)*
- [ ] Kirim daftar pertanyaan IS-01 s.d. IS-14 ke mitra (prioritas IS-09, IS-12, IS-14); minta izin rekaman. *(dokumen siap di `docs/mitra/pertanyaan-isu-terbuka.md`, PR #15; tinggal dikirim)*
- **Selesai jika:** A dan B bisa clone, menjalankan compose `dev` dengan mock AI 2.0, profil `shared-hosting-like` bisa dinyalakan, dan CI kontrak memakai `validate.sh`.

### M1 · Pekan 3 (2 s.d. 8 Okt)
- [x] `web.Dockerfile` tanpa Chromium, Node runtime, dan ffmpeg + compose GPU untuk AI (pakai Dockerfile AI dari B). *(compose GPU PR #13, #38; `web.Dockerfile` PR #44)*
- [x] Buat ulang SRS `.docx` versi 0.4 (C11). *(PR #37)*
- [x] Manifest data, skrip unduh data publik, formulir persetujuan, kerangka 5 skenario. *(PR #14)*
- [ ] Mockup templat PDF DomPDF meniru halaman notula SIGAP (C7) → validasi mitra (IS-02, IS-11). *(Sebagian: templat #44, pratinjau #47, penerbitan #79; validasi mitra IS-02/IS-11 belum tercatat)*
- [x] Setelah T4 (Hari 3): mulai modul admin (pengguna). *(PR #44; log audit aksi admin di PR #67)*
- [x] Mulai SDD. *(kerangka dan bagian infrastruktur di PR #16)*

### M1 · Pekan 4 (9 s.d. 15 Okt)
- [ ] Rekam simulasi skenario 1 sampai 3; anotasi transkrip 10 menit, RTTM, topik, notula dan narasi acuan. *(Belum: kerangka skenario dan formulir persetujuan #14; rekaman dan anotasi belum, `eval/manifest.yaml` sim01 belum direkam)*
- [ ] Benchmark ASR (whisper turbo vs Qwen3-ASR-1.7B: WER, CER, RTF, VRAM) dan diarisasi community-1. *(Sebagian: benchmark ASR 4 Des di PC GPU dengan `services/ai/scripts/bench/asr_bench.py`, dirangkum di ADR-002 dan `eval/results/20261216_awal.md`; WER masih relatif terhadap transkrip mesin. WER terhadap acuan manusia dan DER diarisasi menunggu rekaman dan anotasi split dev)*
- [x] `Settings` + `GlossaryTerm` + halaman pengaturan dan glosarium. *(PR #44)*
- [x] SDD selesai (target jadwal SRS pekan 3 s.d. 4). *(Infrastruktur dan risiko di #16, #26, #35; bagian 3 s.d. 6 (data, web, layanan AI, antarmuka), 8.6 cadangan, dan 11 keterlacakan diisi dari kode per 8 Des 2026. Celah yang tersisa di matriks 11: uji jeda live oleh C (KNF-12), pengukuran KNF-19 s.d. KNF-22 dan KNF-24, dan video tutorial (KNF-29); log masuk (#127), beban, dan panduan pengguna (#128) sudah ditutup)*

### M1 · Pekan 5 (16 s.d. 22 Okt)
- [ ] Rekam skenario 4 dan 5 (termasuk satu rekaman 60 menit untuk gladi); lengkapi anotasi. *(Belum: skenario 4 (60 menit) dirancang di `eval/scenarios/04_kajian_akademisi.md`, belum direkam)*
- [x] Templat PDF DomPDF v0 lengkap dengan data pratinjau; serahkan ke A (T6). *(PR #44; dipakai `/dev/pdf-preview` A di PR #47)*
- [x] Skrip metrik WER/CER, DER, Pk/WindowDiff, recall, kualitas narasi + `report.py`. *(PR #44; pencocokan butir leksikal sementara, sentence-transformers saat benchmark)*

### M2 · Pekan 6 (23 s.d. 29 Okt)
- [x] Benchmark LLM dengan `sinora-ai stage extract` dan `stage compose` (T8) → finalisasi **ADR-002** bersama B (T9). *(16 Des: `qwen3.5:9b` vs `gemma4:12b` dari checkpoint yang sama, `eval/results/20261216_awal.md`; ADR-002 Diterima, bawaan tetap `qwen3.5:9b`)*
- [x] Halaman token API (ability `minutes:read`). *(#69; menu sidebar Token API #116; endpoint KF-17 `GET /api/v1/meetings/{id}/minutes` #112, dokumentasinya #125)*
- [x] Hari Integrasi: jalankan web di profil `shared-hosting-like` terhadap AI di PC GPU lewat tunnel. *(#68, #76, #86; data job lihat ROLE_B_AI.md R8)*

### M2 · Pekan 7 (30 Okt s.d. 5 Nov)
- [x] E2E Playwright skenario utama; `ci-e2e.yml`. *(#119: `e2e/tests/alur-utama.spec.js` dari login sampai verifikasi `/v/{kode}` dan cek keaslian PDF; `bash e2e/jalankan.sh` lokal pada proyek compose terpisah; CI tiap malam, manual, dan pada PR yang mengubah `e2e/`)*
- [x] Perintah retensi audio lewat `DELETE /v1/uploads/{id}` (C5.6) + cadangan. *(cadangan dan pemulihan #72; `sinora:purge-recordings` dengan klien `DELETE /v1/uploads` #104)*
- [x] Skenario dan daftar cek gladi uji mitra; contoh teks untuk uji tempel. *(`docs/manual/uji-mitra.md`, `docs/mitra/contoh-uji-tempel-is14.md`; gladi dengan mitra di butir berikut)*

### M3 · Pekan 8 (6 s.d. 12 Nov): MVP + gladi uji mitra
- [ ] Pimpin gladi uji mitra (C10): rekaman 60 menit, ≤ 20 menit, sunting, salin, PDF, dan **uji tempel** ke SIGAP oleh mitra (IS-14). *(Belum)*
- [ ] Skenario demo MVP, data demo, rekaman cadangan, daftar cek demo. *(Sebagian: seeder rapat demo #52, `infra/scripts/start.sh`, skenario dan daftar cek di `docs/manual/demo-expo.md`; video dan hasil cadangan belum direkam)*
- [ ] Laporan evaluasi awal pada split dev untuk dibawa ke demo. *(Sebagian: `eval/results/20261216_awal.md` dari rapat mitra 2 dan rapat DPR 60 menit (bukti, narasi otomatis, kinerja, WER relatif terhadap pembanding mesin); WER acuan manusia, DER, recall keputusan, dan rubrik narasi menunggu rekaman dan anotasi split dev)*

### M4 · Pekan 9 s.d. 11 (13 Nov s.d. 3 Des)
- [x] Halaman verifikasi `/v/{code}` (KF-16, Sedang) setelah T5. *(#91; QR dari #79 kini bawaan aktif)*
- [ ] Evaluasi berkala setiap kali B merilis perubahan pipeline (hasil ke `eval/results/`). *(Belum: menunggu anotasi split dev; `eval/results/` baru berisi laporan kinerja #129)*
- [ ] Evaluasi dengan vs tanpa agenda (KF-22), koreksi glosarium (KF-13), `hotwords`, dan `short_segments: merge`. *(Sebagian: `hotwords` dan `merge` diukur (benchmark 4 Des, `eval/results/20261216_awal.md`); dengan vs tanpa agenda dan koreksi glosarium menunggu rekaman simulasi berpasangan agenda)*
- [x] Uji kinerja (KNF-11, KNF-13, KNF-15). *(`eval/results/20261208_kinerja.md`: KNF-13 59 menit 44 detik dalam 19 menit 3 detik; KNF-15 10 pengguna saat pemrosesan, 0 gagal, p95 86 ms; skrip `eval/scripts/uji_beban.py`. Ulangi di perangkat acuan Brida saat gladi)*
- [x] Panduan instalasi (shared hosting + mesin GPU); siapkan protokol uji kegunaan, skenario UAT, dan skenario uji mitra. *(`docs/manual/instalasi.md` dengan `sinora:buat-admin` untuk admin pertama; `uji-kegunaan.md`, `uat.md`, dan `uji-mitra.md` di #126)*

### M5 · Pekan 12 s.d. 13 (4 s.d. 17 Des)
- [ ] Uji mitra dengan rekaman contoh; demo berakhir dengan mitra menempelkan hasil ke SIGAP di perangkatnya sendiri.
- [x] Uji pemulihan cadangan dan uji offline. *(uji pulang-pergi cadangan otomatis di ci-infra (#72); uji pemulihan manual 9 Des lulus, 25 detik, dicatat di `docs/manual/pemulihan.md` (#137); uji offline di PC GPU lulus 9 Des malam (Ikrar, #96; model lokal dengan `HF_HUB_OFFLINE=1`, web tanpa aset dari internet; angka waktu proses tanpa internet diambil saat gladi H-1))*
- [ ] Uji kegunaan dan UAT mitra. *(Belum: protokol `docs/manual/uji-kegunaan.md` dan skenario `docs/manual/uat.md` siap (#126))*
- [ ] Evaluasi akhir pada split test + laporan evaluasi.
- [x] Integrasikan dokumentasi API dari A (T11). *(#125: OpenAPI dan halaman Scribe di `docs/api/`, dijaga `ApiDocsTest`)*

### M6 · Pekan 14 (18 s.d. 24 Des)
- [ ] Panduan pengguna, video tutorial, paket serah terima (repo, dokumen, kredensial awal, cara instal). *(Sebagian: panduan pengguna per peran bergambar di `docs/manual/panduan-pengguna.md` (tangkapan layar 10 Des dari data contoh), cara instal di `docs/manual/instalasi.md`, paket serah terima dan daftar ceknya di `docs/manual/serah-terima.md`, README publik, video alur lengkap (cadangan Expo, di luar Git). Belum: video tutorial bernarasi, pelaksanaan serah terima bersama Brida)*
- [ ] Daftar cek Expo: demo tanpa internet, laptop cadangan, rekaman yang sudah diproses, video cadangan, poster/QR ke dokumentasi. *(Sebagian: daftar cek di `docs/manual/demo-expo.md` (#126), termasuk temuan gladi 9 Des; video cadangan alur lengkap selesai 10 Des (#151, di PC GPU, di luar Git); belum: salinan video ke dua perangkat dan flashdisk, laptop cadangan, hasil tersimpan, dan poster/QR)*

## C13. Titik tunggu khusus kamu

| Menunggu | Dari | Kapan | Yang dikerjakan sambil menunggu |
|---|---|---|---|
| Layout + model User | A | Hari 3 Pekan 3 (T4) | Infra, data, templat PDF |
| `published_documents` | A | Akhir Pekan 3 (T5) | Templat PDF |
| Dockerfile AI | B | Pekan 3 | Compose dengan image mock |
| CLI diarisasi + ASR | B | Pekan 4 | Skrip benchmark sendiri dengan faster-whisper, Qwen3-ASR, dan pyannote |
| Modul ekstraksi dan narasi (CLI lengkap) | B | Akhir Pekan 5 (T8) | Anotasi, benchmark ASR/diarisasi |
| Klien AI untuk retensi | A | Pekan 7 | Tes dengan `Http::fake()` |
| Scribe | A | Pekan 13 (T11) | Panduan pengguna |
| GPU | B | Pekan 3 s.d. 6 (T12) | Kaggle/Colab untuk data publik |
| Spesifikasi shared hosting (IS-09), rekaman contoh (IS-12), uji tempel (IS-14) | Mitra | Sebelum Pekan 8 | Profil `shared-hosting-like` dengan asumsi konservatif; rekaman simulasi |
| Izin rekaman Brida | Mitra | Tidak pasti | Data pengganti; evaluasi tetap berjalan |

## C14. Prompt Claude Code yang disarankan

**Awal sesi:** tidak perlu memperkenalkan peran lagi karena `CLAUDE.local.md` (salinan `docs/roles/claude-local/CLAUDE.local.C.md`) sudah dimuat otomatis. Cukup mulai dengan skill:
```
/mulai-tugas <nomor issue atau kutip poin checklist dari ROLE_C_PLATFORM.md>
```
Jika skill belum tersedia, tulis: "Baca bagian terkait di docs/roles/ROLE_C_PLATFORM.md, buat branch, susun rencana, lalu tunggu persetujuan saya."

**Contoh tugas M0:**
```
Sesuaikan infra dengan kontrak 2.0 sesuai C5 dan C12 M0: perbarui infra/env/.env.example (hapus
SINORA_DATA_DIR bersama, AI_PUBLIC_WS_URL → AI_PUBLIC_URL, APP_URL sebagai origin CORS, driver database
untuk queue/cache/session, REDIS_* hanya untuk AI), ubah profil dev menjadi mysql + ai-mock tanpa volume
bersama, tambah profil shared-hosting-like (PHP tanpa redis/node/chromium/ffmpeg, cron schedule:run),
dan ubah ci-contracts.yml agar menjalankan contracts/validate.sh. Branch plat/infra-kontrak-2, lalu buka PR.
```

**Contoh tugas Pekan 5:**
```
Buat templat resources/views/pdf/notula.blade.php yang meniru halaman notula SIGAP sesuai C7 dan
docs/mitra/2026-09-25_rapat-mitra-2.md bagian 5: kompatibel DomPDF (tabel, tanpa flex/grid, gambar
data URI, QR PNG), memakai NotulaPdfData 2.0. Uji render dengan contracts/fixtures/notula_pdf_data.example.json
dan notula_pdf_data.minimal.example.json, pastikan teks bisa dicari. Branch plat/pdf-template-dompdf.
```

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
