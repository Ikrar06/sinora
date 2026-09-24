# Panduan Orang C: Platform, Data, dan QA Engineer

**Proyek:** SINORA, Sistem Notulensi Rapat Otomatis · Project 2 RPL · Mitra Brida Kota Makassar
**Peran:** Pemilik repo, infrastruktur, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, dan QA
**Cara pakai:** simpan file ini sebagai `docs/roles/ROLE_C_PLATFORM.md`. Bagian C1 sampai C14 khusus untuk kamu; Bagian Bersama (B1 sampai B8) di akhir file sama untuk seluruh tim.

---

## C1. Ringkasan tanggung jawab

Kamu adalah orang yang membuat dua orang lain bisa bekerja tanpa saling menunggu, dan orang yang membuktikan dengan angka bahwa SINORA bekerja.

| Area | Kebutuhan SRS |
|---|---|
| Repo GitHub, proteksi, CODEOWNERS, template, board | Fondasi M0 |
| Docker Compose, Dockerfile web, env, NVIDIA toolkit | KNF-26, BT-03, BT-04 |
| CI (web, AI, kontrak) | KNF-28 |
| Cadangan dan pemulihan | KNF-18 |
| Retensi audio | KNF-07 |
| Modul admin: pengguna, pengaturan, glosarium, token API | KF-19, KF-20, KF-13 (data), KNF-09 (pengelolaan token) |
| Templat PDF notula | KF-15 (desain), BT-05 |
| Halaman verifikasi publik | KF-16 (halaman), UC-10 |
| Dataset, anotasi, benchmark model | ADR-002, T8, T9 |
| Evaluasi kualitas AI | KNF-19, KNF-20, KNF-21, KNF-22, DER |
| Uji kinerja | KNF-11, KNF-13, KNF-15 |
| Uji kegunaan dan UAT | KNF-24, KNF-25 |
| Tes end-to-end | Semua UC |
| Dokumentasi: SDD, ADR, panduan pengguna, video, dokumentasi API | KNF-29 |
| Koordinasi mitra (templat, isu terbuka IS-01 s.d. IS-08) | Lampiran B SRS |

## C2. Path milikmu

- File root, `.github/**`, `infra/**`, `eval/**`, `e2e/**`, `docs/**`
- Di dalam `apps/web/` (lihat B2): `resources/views/pdf/**`, `resources/views/verify/**`, `VerificationController.php`, `app/Livewire/Admin/**`, `resources/views/livewire/admin/**`, `GlossaryTerm.php`, `AppSetting.php`, `Support/Settings.php`, migrasi glosarium dan pengaturan, `PurgeRecordings.php`, `routes/admin.php`, `routes/verify.php`

Yang kamu **sediakan untuk anggota lain**:

| Untuk | Apa | Target | Titik tunggu |
|---|---|---|---|
| A, B | Repo + proteksi + CODEOWNERS + template | Hari 1 M0, pagi | T1 |
| A, B | `CLAUDE.md`, compose dasar, `.env.example`, CI dasar | Akhir M0 | - |
| A | `Settings` + `GlossaryTerm` | Pekan 4 | A memakai cadangan config |
| A | Templat PDF v0 | Pekan 6 | T6 |
| B | Laporan benchmark model (ADR-002) | Akhir Pekan 6 | T9 |
| B | Rekaman simulasi berlabel | Pekan 4 s.d. 5 | - |
| A, B | Laporan evaluasi + temuan UAT | Pekan 12 s.d. 13 | - |

## C3. Hari 1 M0: membuat repo (lakukan paling awal, T1)

> **Status (24 Sep 2026):** repo `Ikrar06/sinora`, CODEOWNERS (sudah berisi handle tim), template PR dan issue, label, dan milestone M0 s.d. M6 **sudah dibuat oleh @Ikrar06**. Orang C tidak perlu mengulang langkah di bagian ini dan mulai dari compose dan CI (C5.1, C5.4). Proteksi `main` dan board GitHub Projects diatur manual oleh pemilik repo.

> **Starter kit sudah tersedia** (`sinora-starter.zip`): `CLAUDE.md`, `.claude/rules/`, `.claude/skills/`, `.github/` (CODEOWNERS, template PR, template issue, workflow CI), `.gitignore`, `.editorconfig`, `README.md`, `contracts/` lengkap, `docs/` (SRS .docx dan .md, indeks kebutuhan, ADR, panduan), dan `infra/scripts/setup-github.sh`. Tugasmu di hari 1: ekstrak ke repo baru, ganti handle GitHub di CODEOWNERS, push, lalu jalankan skrip setup. Contoh isi di bawah tetap dipertahankan sebagai rujukan.

```bash
gh repo create <org-atau-akun>/sinora --private --description "SINORA: Sistem Notulensi Rapat Otomatis" --clone
cd sinora
mkdir -p apps/web services/ai contracts/{openapi,schemas,fixtures} eval e2e infra/{docker,env,scripts} docs/{srs,sdd,adr,roles,manual,api} .github/{workflows,ISSUE_TEMPLATE}
# salin ketiga panduan ke docs/roles/, SRS v0.3 dan gambar ke docs/srs/
git add . && git commit -m "chore: struktur awal repo" && git push -u origin main
gh repo edit --enable-auto-merge --delete-branch-on-merge
```

Lalu, di pengaturan GitHub:

1. **Undang A dan B** sebagai kolaborator dengan akses Write.
2. **Proteksi `main`** (Settings → Branches atau Rulesets): wajib PR, minimal 1 approval, wajib review dari Code Owners, status check CI wajib lulus, larang force push.
3. **Labels:** `peran:A`, `peran:B`, `peran:C`, `contract-change`, `bug`, `mitra`, `gpu-schedule`, `kf:KF-01` s.d. `kf:KF-23` (skrip `gh label create`).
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
7. Dilarang memakai layanan AI eksternal (OpenAI, Gemini, dan sejenisnya) di kode aplikasi, termasuk Web Speech API.
8. Dilarang commit .env, token, audio, model, atau data rapat.
9. Teks antarmuka memakai bahasa Indonesia.
10. Keputusan arsitektur baru dicatat di docs/adr/ dan ditanyakan ke manusia sebelum dikerjakan.

## Perintah umum
- Web: cd apps/web && composer test && ./vendor/bin/pint --test && ./vendor/bin/phpstan
- AI: cd services/ai && uv run ruff check . && uv run mypy sinora_ai && uv run pytest -m "not gpu"
- Kontrak: check-jsonschema --schemafile contracts/schemas/ai_result.schema.json contracts/fixtures/ai_result.example.json
- Semua layanan: docker compose -f infra/docker-compose.yml --profile dev up
```

Juga buat `README.md` (gambaran proyek, cara menjalankan, tautan panduan), `.editorconfig`, dan `.gitignore` root yang mengabaikan: `.env*` kecuali `.env.example`, `*.wav`, `*.mp3`, `*.m4a`, `*.webm`, `*.mp4` (kecuali `contracts/fixtures/sample_meeting_30s.wav`), `.data/`, `eval/data/`, `models/`, `node_modules/`, `vendor/`, `__pycache__/`, `.venv/`.

## C5. Infrastruktur

### C5.1 Docker Compose

`infra/docker-compose.yml` dengan dua profil:

- **`dev`**: `mysql`, `redis`, `ai-mock` (image AI dengan `SINORA_AI_MODE=mock`, tanpa GPU). Untuk A dan kamu di laptop tanpa GPU. Web dijalankan native atau lewat layanan `web`.
- **`full`**: `web`, `web-queue`, `web-scheduler`, `mysql`, `redis`, `ai-api`, `ai-worker`, `ollama`, `backup`. `ai-worker` dan `ollama` memakai GPU lewat `docker-compose.gpu.yml` (`deploy.resources.reservations.devices` dengan driver nvidia).

Volume: `sinora_data` (dipasang di `/data`), `mysql_data`, `models` (cache Whisper, pyannote, embedding), `ollama` (model LLM), `backups`.

Jaringan internal saja; hanya `web` (8000) dan `ai-api` (8100, untuk WebSocket live) yang dipublikasikan. Di produksi, `ai-api` diletakkan di belakang reverse proxy yang sama dengan web.

### C5.2 Dockerfile web (`infra/docker/web.Dockerfile`)

- Base PHP 8.3 FPM + nginx (atau image serbaguna yang menggabungkan keduanya).
- Ekstensi: `pdo_mysql`, `redis`, `gd`, `intl`, `zip`, `bcmath`, `exif`, `pcntl`.
- **ffmpeg** (penggabungan audio dan playback), **Chromium + Node.js + puppeteer** (Browsershot untuk PDF), font untuk PDF (sesuai templat, misalnya Arial kompatibel dan font lain yang dipakai).
- Tahap build aset: `npm ci && npm run build`.
- Uji: `php artisan about`, render PDF contoh di dalam container.

`services/ai/Dockerfile` milik B; kamu hanya memakainya di compose.

### C5.3 `.env.example`

Gabungan variabel B6.1 + variabel Laravel + variabel AI (`HF_HOME`, `SINORA_MODEL_DIR`, `OLLAMA_HOST=http://ollama:11434`). Beri komentar setiap variabel. Buat skrip `infra/scripts/gen-secrets.sh` untuk mengisi `APP_KEY` dan `AI_SHARED_SECRET`.

### C5.4 CI (`.github/workflows/`)

| Workflow | Pemicu | Langkah |
|---|---|---|
| `ci-web.yml` | perubahan `apps/web/**`, `contracts/**` | setup PHP + Node, `composer install`, `npm ci && npm run build`, `pint --test`, `phpstan`, `pest` dengan MySQL service |
| `ci-ai.yml` | perubahan `services/ai/**`, `contracts/**` | setup uv, `ruff check`, `mypy`, `pytest -m "not gpu"` |
| `ci-contracts.yml` | perubahan `contracts/**` | `check-jsonschema` fixture terhadap skema; validasi OpenAPI (`openapi-spec-validator`) |
| `ci-e2e.yml` | nightly + manual | compose profil `dev` + web, jalankan Playwright |

Jadikan tiga workflow pertama sebagai status check wajib di proteksi `main`.

### C5.5 Cadangan dan pemulihan (KNF-18)

- Layanan `backup` (cron di dalam container) setiap hari 02.00: `mysqldump` + arsip `/data` (tanpa `playback` dan model) ke volume `backups`, simpan 7 harian + 4 mingguan.
- `infra/scripts/restore.sh` + dokumen `docs/manual/pemulihan.md`. **Uji pemulihan** di Pekan 12 dan catat hasilnya.

### C5.6 Retensi audio (KNF-07)

- `php artisan sinora:purge-recordings` (dijadwalkan harian oleh A di scheduler; kamu yang menulis perintahnya).
- Membaca `retensi.audio_hari`. Jika bukan null: untuk rapat `final` yang terbit lebih lama dari N hari, hapus berkas di `/data/recordings/{id}` dan `/data/playback/{id}.mp3`, isi `recordings.purged_at`, catat di activity log. Transkrip dan PDF tetap disimpan.
- Opsi `--dry-run`. Tes dengan Pest.

## C6. Modul admin di Laravel (KF-19, KF-20, KNF-09)

Dibangun di atas layout dan komponen UI dari A (T4, Hari 3 Pekan 3). Rute di `routes/admin.php` dengan prefix `/admin`, middleware `auth` + gate `admin`.

| Halaman | Komponen | Isi |
|---|---|---|
| `/admin/users` | `Admin\UserIndex`, `Admin\UserForm` | Daftar, tambah (nama, NIP, jabatan, email, peran), kirim tautan aktivasi, ubah, **nonaktifkan** (bukan hapus), tolak email ganda (UC-12) |
| `/admin/settings` | `Admin\SettingsForm` | Kunci B6.6: identitas instansi, logo (PNG/SVG maks 1 MB, tolak format lain), baris kop, penanda tangan default, retensi audio, URL dan secret webhook SIGAP; pratinjau templat (UC-13) |
| `/admin/glossary` | `Admin\GlossaryIndex` | CRUD istilah + impor CSV (`istilah,keterangan`) + ekspor |
| `/admin/api-tokens` | `Admin\ApiTokenIndex` | Buat token Sanctum untuk SIGAP dengan ability `minutes:read`, `meetings:write`; token hanya ditampilkan sekali; cabut token |

Tabel milikmu:
- `glossary_terms`: `id`, `term` unique, `note` nullable, timestamps.
- `app_settings`: `key` primary, `value` json, timestamps.

`App\Support\Settings::get($key, $default)`: baca dari cache (invalidasi saat disimpan), jatuh ke `config('sinora.'.$key)` lalu `$default`. `Settings::set($key, $value)` untuk halaman pengaturan. Seed nilai default B6.6.

Semua aksi admin dicatat di activity log (KNF-08). Tes Pest untuk otorisasi (non-admin ditolak), validasi, dan nonaktifkan akun.

## C7. Templat PDF notula (KF-15, BT-05)

- **Pekan 2 s.d. 3:** susun rancangan templat mengikuti pedoman tata naskah dinas pemda (Permendagri Nomor 1 Tahun 2023). Konfirmasi ukuran kertas, margin, jenis dan ukuran huruf, susunan kop, dan blok tanda tangan dari lampiran pedoman. Kirim mockup ke mitra untuk divalidasi (IS-02).
- **Isi:** kop (logo + baris kop + garis), judul NOTULA RAPAT, tabel identitas (hari/tanggal, waktu, tempat, acara, pimpinan rapat, notulis, peserta atau rujukan daftar hadir), bagian sesuai urutan B6.5 dengan topik sebagai subjudul, tindak lanjut sebagai tabel (uraian, penanggung jawab, tenggat), blok tanda tangan (notulis kiri, pimpinan kanan: jabatan, gambar tanda tangan, nama, NIP), kotak kecil QR + kode + URL verifikasi + teks "Dokumen ini dapat diverifikasi keasliannya", nomor halaman.
- **Teknis:** Blade + CSS cetak (`@page` A4), hanya font yang terpasang di image web, tanpa aset eksternal (semua gambar data URI). Header/footer lewat opsi spatie/laravel-pdf bila perlu.
- **Data:** buat `resources/views/pdf/_preview_data.php` yang mengembalikan `NotulaPdfData` contoh (isi dari fixture AI). Pratinjau di `/dev/pdf-preview` (rute dev disediakan A).
- **Uji:** notula panjang (10 halaman), topik banyak, nama panjang, tanpa agenda, tanpa tindak lanjut. Pastikan teks bisa dicari dan disalin (KA-08).

## C8. Halaman verifikasi publik (UC-10, KF-16)

Rute di `routes/verify.php` (publik, throttle 30 permintaan per menit per IP):

- `GET /v/{code}`: tampilkan acara, tanggal rapat, nama penanda tangan, dan waktu terbit dari `published_documents` (tabel milik A, tersedia akhir Pekan 3, T5). Kode tidak ditemukan → pesan "dokumen tidak terdaftar". **Tidak menampilkan isi notula atau transkrip.**
- `POST /v/{code}/check`: unggah PDF (maks 20 MB, hanya `application/pdf`), hitung SHA-256 di server, bandingkan, tampilkan "Asli dan belum diubah" atau "Tidak cocok dengan dokumen terdaftar". Berkas unggahan tidak disimpan.
- Desain sederhana, ramah ponsel (pemeriksa memindai QR dari ponsel).
- Tes Pest: kode valid, kode salah, PDF cocok, PDF diubah satu byte.

## C9. Dataset dan evaluasi

### C9.1 Sumber data (tanpa rekaman Brida pada awalnya)

| Sumber | Jumlah target | Kegunaan | Aturan |
|---|---|---|---|
| Rapat terbuka DPR RI + laporan singkat resmi | 5 sampai 8 rapat | Recall keputusan (acuan: kesimpulan di laporan singkat), WER potongan | Data publik; simpan di drive tim, bukan di Git; catat URL dan tanggal di manifest |
| Simulasi rapat oleh tim | 5 skenario × 20 sampai 45 menit | WER, DER, segmentasi, recall, halusinasi, kondisi ruangan | Semua peserta menandatangani formulir persetujuan |
| Rekaman pertemuan dengan mitra (jika ada) | 1 | Logat dan kondisi nyata | Izin mitra |
| Rapat internal kampus | 2 sampai 3 | Variasi | Izin peserta |
| Rapat Brida asli | Sesuai izin (Pekan 10 dst.) | Evaluasi akhir | **Hanya di PC lokal**, tidak ke Colab, tidak ke Git, tidak ke drive publik |

### C9.2 Skenario simulasi (`eval/scenarios/`)

Setiap skenario ditulis sebagai **kerangka**, bukan naskah kata per kata: peran (3 sampai 5 orang), agenda (atau sengaja tanpa agenda), daftar keputusan dan tindak lanjut yang **harus** muncul (acuan), serta "jebakan":

1. Koordinasi verifikasi berkas inovasi daerah (IGA): angka, tanggal, istilah OPD/IGA/RKPD, pembagian tugas per OPD.
2. Persiapan penilaian Indeks Inovasi Daerah bersama beberapa OPD: banyak pembicara, banyak tindak lanjut.
3. Evaluasi pengembangan SIGAP: istilah teknis, **keputusan yang direvisi** di tengah rapat.
4. Diskusi kajian dengan akademisi: diskusi panjang, **hampir tanpa keputusan** (menguji halusinasi keputusan).
5. Rapat singkat mendadak **tanpa agenda**, gaya santai, logat Makassar kental.

Jebakan yang ditanam: usulan yang ditolak, obrolan keluar topik, suara tumpang tindih, peserta terlambat, dering ponsel, jarak mikrofon berbeda. Rekam dengan dua perangkat sekaligus (laptop di tengah meja dan ponsel di ujung meja). Formulir persetujuan di `eval/consent/`.

### C9.3 Anotasi (`eval/annotations/<rec_id>/`, hanya teks yang di-commit)

| Berkas | Isi | Alat |
|---|---|---|
| `manifest.yaml` (root `eval/`) | id, sumber, URL/izin, durasi, perangkat, split (dev/test), catatan | - |
| `transcript_excerpt.json` | `{ "start_ms", "end_ms", "text" }` transkripsi manual 10 menit per rekaman | Audacity / editor teks |
| `diarization.rttm` | acuan siapa bicara kapan | Label track Audacity → skrip konversi `eval/scripts/labels_to_rttm.py` |
| `topics_ref.json` | batas topik acuan `[{ "start_ms", "end_ms", "title" }]` | Label track Audacity |
| `reference_notula.json` | `{ "items": [{ "id", "section", "text" }] }` hanya keputusan, tindak lanjut, dan usulan penting | Dari kerangka skenario atau laporan singkat DPR |

Pisahkan **dev** (untuk menyetel prompt) dan **test** (hanya untuk laporan akhir, tidak dipakai menyetel).

### C9.4 Metrik (`eval/scripts/metrics/`)

| Metrik | Cara | Target (KNF) |
|---|---|---|
| WER | `jiwer` pada potongan 10 menit; normalisasi huruf kecil, tanda baca, spasi | ≤ 20% (KNF-19) |
| DER | `pyannote.metrics`, collar 0,25 detik | Dilaporkan (tambahan) |
| Segmentasi | Pk dan WindowDiff (`nltk.metrics.segmentation`) pada urutan kalimat | Dilaporkan, dengan vs tanpa agenda |
| Recall keputusan dan tindak lanjut | Cocokkan butir hasil ke acuan: kandidat otomatis (kemiripan embedding ≥ 0,75) lalu **dikonfirmasi manual** di lembar CSV | ≥ 80% (KNF-20) |
| Bukti | % butir final dengan bukti valid atau terkonfirmasi | 100% (KNF-21) |
| Halusinasi | % butir tanpa dukungan di transkrip (periksa manual sampel) + % butir `flagged` | Dilaporkan |
| Penilaian manusia | Rubrik 1 sampai 5: ketepatan isi, kelengkapan, kebakuan bahasa; minimal 3 penilai | ≥ 4/5 (KNF-22) |
| Kinerja | `timings_ms` + waktu total per 60 menit audio + puncak VRAM | ≤ 20 menit (KNF-13) |

Skrip `eval/scripts/report.py` menghasilkan `eval/results/<tanggal>_<config>.md` berisi tabel dan grafik.

### C9.5 Benchmark model (ADR-002)

| Tahap | Pekan | Kandidat | Data | Metrik |
|---|---|---|---|---|
| STT | 3 s.d. 4 | faster-whisper large-v3 vs large-v3-turbo (int8_float16) | potongan 10 menit, dev | WER, faktor real-time, VRAM |
| Diarisasi | 4 | pyannote versi terbaru, dengan/ tanpa batas jumlah pembicara | simulasi | DER |
| LLM | 5 s.d. 6 (setelah T8) | Qwen3.5-9B, Gemma 4 12B, SEA-LION v4 8B (Q4) | **transkrip acuan** (supaya kualitas LLM terisolasi dari STT) lewat `sinora-ai stage extract` | recall, % JSON valid, % flagged, halusinasi, waktu |

- STT dan diarisasi bisa langsung dijalankan dengan skrip milikmu sendiri memakai pustaka yang sama (tidak perlu menunggu pipeline B).
- Data publik boleh diuji di GPU Kaggle/Colab. Data lokal di PC RTX 3060 sesuai `gpu-schedule`.
- Hasil: `docs/adr/ADR-002-pemilihan-model.md` (tabel, rekomendasi, alasan). Diputuskan bersama B di rapat mingguan Pekan 6.

### C9.6 Evaluasi akhir (Pekan 12 s.d. 13)

Jalankan pipeline rilis pada **split test** + rekaman Brida (jika ada izin), dalam dua kondisi: dengan agenda dan tanpa agenda. Susun `docs/evaluasi/laporan_evaluasi.md` untuk laporan akhir dan slide Expo.

## C10. QA

- **E2E Playwright (`e2e/`)** mulai Pekan 7 terhadap compose profil `dev` (AI mock): login, buat rapat, unggah audio fixture, tunggu draf, klik butir (grounding tersorot), konfirmasi butir bertanda, tanda tangan dua peran, terbit, buka `/v/{code}`, cek PDF.
- **Uji kinerja (KNF-11, KNF-15):** `k6` atau Locust, 10 pengguna bersamaan membuka dasbor dan editor saat worker memproses; 95% ≤ 2 detik di LAN.
- **Uji kegunaan (KNF-24, KNF-25):** Pekan 12, minimal 5 peserta non-tim (idealnya staf mitra), tugas: buat rapat → unggah → periksa → ajukan tanda tangan, setelah membaca panduan singkat 1 halaman. Target 80% berhasil tanpa bantuan. Catat waktu dan kendala.
- **UAT bersama mitra (Pekan 12 s.d. 13):** lembar skenario per UC, hasil lulus/gagal, temuan menjadi issue berlabel `mitra`.
- **Uji pemulihan cadangan** (C5.5) dan **uji offline** (internet diputus, pipeline tetap jalan).

## C11. Dokumentasi

| Dokumen | Pekan | Isi | Kontributor |
|---|---|---|---|
| `docs/sdd/` (SDD) | 3 s.d. 4 | Arsitektur, desain DB (dari A), desain AI (dari B), infra (kamu), keputusan | Kamu koordinator |
| `docs/adr/` | berjalan | ADR-001 stack, ADR-002 model, ADR-003 basis data, ADR-004 transkrip live | Semua |
| `docs/api/` | 13 | Keluaran Scribe dari A + contoh integrasi SIGAP | A, kamu |
| `docs/manual/panduan_pengguna.md` | 12 s.d. 14 | Per peran, dengan tangkapan layar | Kamu |
| `docs/manual/instalasi.md` | 11 s.d. 13 | Instalasi di server Brida, GPU, compose, cadangan | Kamu, B |
| Video tutorial | 14 | 5 sampai 7 menit, alur notulis dan pimpinan | Kamu |
| SRS | berjalan | Perbarui ke versi final bila ada perubahan kebutuhan | Kamu |

## C12. Rencana kerja per pekan

### M0 · Pekan 2 (25 Sep s.d. 1 Okt)
> Repo, CODEOWNERS, template, label, dan milestone sudah dibuat oleh @Ikrar06, begitu juga `CLAUDE.md`, `README.md`, `.gitignore`, dan `.editorconfig` dari starter kit. Orang C mulai dari compose dan CI.
- [x] **Hari 1 pagi:** repo, CODEOWNERS, template, label, milestone (C3), oleh @Ikrar06.
- [ ] Proteksi `main` dan board GitHub Projects (C3), diatur manual oleh pemilik repo.
- [x] `CLAUDE.md`, `README.md`, `.gitignore`, `.editorconfig` (C4), dari starter kit.
- [ ] Pimpin rapat kontrak (T2) dan catat hasilnya di `docs/adr/ADR-001`.
- [ ] Compose profil `dev` + `.env.example` + `ci-contracts.yml`, `ci-web.yml`, `ci-ai.yml` (awal).
- [ ] Kirim daftar pertanyaan IS-01 s.d. IS-08 ke mitra; minta izin rekaman.
- **Selesai jika:** A dan B bisa clone, menjalankan compose `dev`, dan CI berjalan.

### M1 · Pekan 3 (2 s.d. 8 Okt)
- [ ] `web.Dockerfile` (ffmpeg, Chromium) + compose profil `full` + GPU override (pakai Dockerfile AI dari B).
- [ ] Manifest data, skrip unduh data publik, formulir persetujuan, kerangka 5 skenario.
- [ ] Mockup templat PDF → validasi mitra.
- [ ] Setelah T4 (Hari 3): mulai modul admin (pengguna).
- [ ] Mulai SDD.

### M1 · Pekan 4 (9 s.d. 15 Okt)
- [ ] Rekam simulasi skenario 1 sampai 3; anotasi transkrip 10 menit, RTTM, topik, notula acuan.
- [ ] Benchmark STT (WER, RTF, VRAM) dan diarisasi awal.
- [ ] `Settings` + `GlossaryTerm` + halaman pengaturan dan glosarium.
- [ ] SDD selesai (target jadwal SRS pekan 3 s.d. 4).

### M1 · Pekan 5 (16 s.d. 22 Okt)
- [ ] Rekam skenario 4 dan 5; lengkapi anotasi.
- [ ] Templat PDF v0 lengkap dengan data pratinjau.
- [ ] Halaman verifikasi `/v/{code}` (setelah T5).
- [ ] Skrip metrik WER, DER, Pk/WindowDiff, recall + `report.py`.

### M2 · Pekan 6 (23 s.d. 29 Okt)
- [ ] Benchmark LLM dengan `sinora-ai stage extract` (T8) → **ADR-002** dan keputusan bersama B (T9).
- [ ] Serahkan templat PDF v0 ke A (T6). Halaman token API.
- [ ] Hari Integrasi: jalankan profil `full` di PC GPU.

### M2 · Pekan 7 (30 Okt s.d. 5 Nov)
- [ ] E2E Playwright skenario utama; `ci-e2e.yml`.
- [ ] Perintah retensi audio (C5.6) + layanan `backup`.

### M3 · Pekan 8 (6 s.d. 12 Nov): MVP
- [ ] Skenario demo MVP, data demo, rekaman cadangan, daftar cek demo.
- [ ] Laporan evaluasi awal pada split dev untuk dibawa ke demo.

### M4 · Pekan 9 s.d. 11 (13 Nov s.d. 3 Des)
- [ ] Evaluasi berkala setiap kali B merilis perubahan pipeline (hasil ke `eval/results/`).
- [ ] Evaluasi dengan vs tanpa agenda (KF-22) dan dampak glosarium (KF-13).
- [ ] Uji kinerja (KNF-11, KNF-13, KNF-15).
- [ ] Panduan instalasi; siapkan protokol uji kegunaan dan skenario UAT.

### M5 · Pekan 12 s.d. 13 (4 s.d. 17 Des)
- [ ] Uji kegunaan, UAT mitra, uji pemulihan cadangan, uji offline.
- [ ] Evaluasi akhir pada split test + laporan evaluasi.
- [ ] Integrasikan dokumentasi API dari A (T11).

### M6 · Pekan 14 (18 s.d. 24 Des)
- [ ] Panduan pengguna, video tutorial, paket serah terima (repo, dokumen, kredensial awal, cara instal).
- [ ] Daftar cek Expo: demo tanpa internet, laptop cadangan, rekaman yang sudah diproses, video cadangan, poster/QR ke dokumentasi.

## C13. Titik tunggu khusus kamu

| Menunggu | Dari | Kapan | Yang dikerjakan sambil menunggu |
|---|---|---|---|
| Layout + model User | A | Hari 3 Pekan 3 (T4) | Infra, data, templat PDF |
| `published_documents` | A | Akhir Pekan 3 (T5) | Templat PDF |
| Dockerfile AI | B | Pekan 3 | Compose dengan image mock |
| CLI STT + diarisasi | B | Pekan 4 | Skrip benchmark sendiri dengan faster-whisper dan pyannote |
| Modul ekstraksi (CLI lengkap) | B | Akhir Pekan 5 (T8) | Anotasi, benchmark STT/diarisasi |
| Scribe | A | Pekan 13 (T11) | Panduan pengguna |
| GPU | B | Pekan 3 s.d. 6 (T12) | Kaggle/Colab untuk data publik |
| Izin rekaman Brida | Mitra | Tidak pasti | Data pengganti; evaluasi tetap berjalan |

## C14. Prompt Claude Code yang disarankan

**Awal sesi:** tidak perlu memperkenalkan peran lagi karena `CLAUDE.local.md` (salinan `docs/roles/claude-local/CLAUDE.local.C.md`) sudah dimuat otomatis. Cukup mulai dengan skill:
```
/mulai-tugas <nomor issue atau kutip poin checklist dari ROLE_C_PLATFORM.md>
```
Jika skill belum tersedia, tulis: "Baca bagian terkait di docs/roles/ROLE_C_PLATFORM.md, buat branch, susun rencana, lalu tunggu persetujuan saya." 

**Contoh tugas M0:**
```
Buat infra/docker-compose.yml dengan profil dev (mysql, redis, ai-mock) dan full (web, web-queue,
web-scheduler, mysql, redis, ai-api, ai-worker, ollama, backup) sesuai C5.1 dan B6.1, override GPU
di infra/docker-compose.gpu.yml, serta infra/env/.env.example berkomentar. Tambahkan workflow
ci-contracts.yml yang memvalidasi contracts/fixtures/ai_result.example.json dengan check-jsonschema.
Branch plat/compose-ci, lalu buka PR.
```

**Contoh tugas Pekan 5:**
```
Buat eval/scripts/metrics/wer.py (jiwer, normalisasi C9.4), der.py (pyannote.metrics collar 0.25),
seg.py (Pk dan WindowDiff), items.py (kandidat pencocokan embedding ≥ 0.75 lalu keluarkan CSV untuk
konfirmasi manual), dan report.py yang membuat eval/results/<tanggal>_<config>.md.
Input: hasil sinora-ai run dan anotasi di eval/annotations/. Tulis pytest untuk tiap metrik
dengan data sintetis.
```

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

| Kode | Peran | Fokus | GitHub |
|---|---|---|---|
| **A** | Web Engineer | Aplikasi Laravel: autentikasi, rapat, perekaman, editor, tanda tangan, PDF, API publik | @Deryl7 |
| **B** | AI Engineer | Layanan AI Python: transkripsi, diarisasi, segmentasi topik, ekstraksi, validasi sumber, transkrip live | @Ikrar06 |
| **C** | Platform, Data, dan QA Engineer | Repo, Docker, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, UAT | @Yanxe01 |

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
