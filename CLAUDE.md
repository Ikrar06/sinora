# SINORA · instruksi proyek untuk Claude Code

SINORA (Sistem Notulensi Rapat Otomatis) mengubah rekaman rapat luring Brida Kota Makassar menjadi notula dinas bertanda tangan. Monorepo: web Laravel (`apps/web`), layanan AI Python (`services/ai`), kontrak (`contracts`), evaluasi (`eval`), infrastruktur (`infra`), dokumen (`docs`).

Lingkup (rapat mitra 2): SINORA mengisi kolom "Jalannya Rapat" SIGAP berupa narasi bernomor (salin teks) dan PDF notula mandiri; undangan, daftar hadir, dan dokumentasi tetap di SIGAP. Web berjalan di shared hosting; layanan AI di mesin GPU terpisah lewat HTTPS (ADR-003).

## Peran

Tim terdiri dari tiga peran. Peran pengguna sesi ini ada di `CLAUDE.local.md`. Jika berkas itu tidak ada, tanyakan dulu: "Kamu Orang A (Web), B (AI), atau C (Platform, Data, QA)?" dan sarankan menyalin `docs/roles/claude-local/CLAUDE.local.<peran>.md` ke `CLAUDE.local.md`.

| Peran | Panduan | Path milik |
|---|---|---|
| A · Web | `docs/roles/ROLE_A_WEB.md` | `apps/web/**` kecuali milik C |
| B · AI | `docs/roles/ROLE_B_AI.md` | `services/ai/**` |
| C · Platform, Data, QA | `docs/roles/ROLE_C_PLATFORM.md` | root, `.github/**`, `.claude/**`, `infra/**`, `eval/**`, `e2e/**`, `docs/**`, dan di `apps/web`: `resources/views/pdf/**`, `resources/views/verify/**`, `VerificationController.php`, `app/Livewire/Admin/**`, `resources/views/livewire/admin/**`, `GlossaryTerm.php`, `AppSetting.php`, `Support/Settings.php`, migrasi `*glossary*` dan `*app_settings*`, `PurgeRecordings.php`, `routes/admin.php`, `routes/verify.php` |
| A + B | | `contracts/**` (wajib disetujui keduanya) |

Kepemilikan juga dipaksakan oleh `.github/CODEOWNERS`.

## Aturan wajib

1. Ubah hanya path milik peran di `CLAUDE.local.md`. Jika tugas butuh perubahan di path lain, berhenti dan jelaskan apa yang perlu diminta ke pemiliknya.
2. Jangan ubah `contracts/` kecuali pengguna menyebut `contract-change` secara eksplisit. Bangun terhadap skema dan fixture di `contracts/`, bukan terhadap kode peran lain.
3. Kerja di branch baru, bukan `main`. Awalan: `web/`, `ai/`, `plat/`, `eval/`, `contract/`.
4. Commit memakai Conventional Commits dan menyebut ID kebutuhan bila relevan, contoh `feat(web): autosave editor (KNF-17)`.
5. Setiap perubahan disertai tes. Jalankan linter dan tes untuk bagian yang diubah sebelum commit.
6. Dilarang memakai layanan AI eksternal (OpenAI, Gemini, Web Speech API browser, dan sejenisnya) di kode aplikasi; semua model berjalan lokal. Satu-satunya pengecualian adalah opsi LLM eksternal di layanan AI (ADR-006): mati secara bawaan, hanya untuk instalasi di luar Brida, dan wajib lolos gerbang `SINORA_AI_IZINKAN_LLM_EKSTERNAL`. Instalasi Brida selalu lokal. Web tidak pernah memanggil layanan AI eksternal.
7. Dilarang meng-commit `.env`, token, audio, model, atau data rapat. Data rapat asli Brida tidak boleh keluar dari perangkat tim.
8. Teks antarmuka dan pesan galat untuk pengguna memakai bahasa Indonesia.
9. Tanyakan dulu sebelum menambah dependensi besar atau mengubah arsitektur. Catat keputusan di `docs/adr/`.
10. Untuk tugas bertahap, susun rencana singkat dan tunggu persetujuan sebelum menulis kode.
11. Jangan menambahkan Claude sebagai co-author atau atribusi apa pun di commit, PR, atau issue. Penulis commit hanya manusia pemilik sesi. (Dipaksakan oleh `.claude/settings.json` dan hook `.githooks/commit-msg`.)
12. Jangan mengubah collaborator, izin, pengaturan repo, proteksi branch, atau secrets GitHub (termasuk lewat `gh api`). Itu hanya dilakukan manual oleh pemilik repo.

## Dokumen rujukan (baca sesuai kebutuhan, jangan semuanya sekaligus)

- Kebutuhan ringkas dengan pemilik: `docs/srs/kebutuhan.md`
- SRS lengkap: `docs/srs/SRS_SINORA_v0.4.md` (resmi: `docs/srs/SRS_SINORA_v0.4_draf.docx`, isi sama)
- Kontrak 2.0: `contracts/README.md`, lalu skema terkait di `contracts/schemas/`
- Panduan peran: `docs/roles/ROLE_*.md` (bagian bersama B1 sampai B8 sama di ketiganya)
- Keputusan arsitektur: `docs/adr/` (ADR-002 model, ADR-003 shared hosting, ADR-004 versi stack web, ADR-005 API integrasi); catatan mitra: `docs/mitra/`; integrasi: `docs/integrasi-sigap.md`

## Perintah

- Web: `cd apps/web && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse && php artisan test`
- AI: `cd services/ai && uv run ruff check . && uv run mypy sinora_ai && uv run pytest -m "not gpu"`
- Kontrak: `contracts/validate.sh`
- Layanan pengembangan: `docker compose -f infra/docker-compose.yml --profile dev up` (MySQL dan AI mock; profil `shared-hosting-like` untuk uji rilis web)
- PR: `gh pr create --fill` lalu lengkapi template

## Hal yang sering keliru

- Paragraf narasi dan butir notula tanpa bukti valid wajib `flagged: true`; kutipan bukti disalin persis; jangan pernah mengisi `assignee` atau `due_date` yang tidak diucapkan.
- `segments[].id` berurutan mulai 1; bukti merujuk id segmen, bukan indeks array.
- Transkrip live hanya pratinjau; transkrip resmi berasal dari pekerjaan batch.
- Notula berstatus `final` tidak boleh diubah; perubahan membuat versi baru.
- Tanda tangan dan PDF hanya diakses lewat signed URL 15 menit; audio hanya lewat token playback layanan AI (maksimal 15 menit).
- Kontrak 2.0: tidak ada volume bersama. Audio diunggah browser langsung ke layanan AI (`upload_id`); web tidak menyimpan atau memproses audio.
- Web harus kompatibel shared hosting: tanpa Redis, Node, Chromium, atau ffmpeg di server; queue/cache/sesi driver `database`; PDF dengan DomPDF (tabel, tanpa flex/grid, gambar data URI).
