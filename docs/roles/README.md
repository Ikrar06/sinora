# Cara kerja tim SINORA dengan Claude Code

## Konsepnya

- Ketiga panduan (`ROLE_A_WEB.md`, `ROLE_B_AI.md`, `ROLE_C_PLATFORM.md`) disimpan di repo supaya semua orang tahu pekerjaan orang lain. **Setiap orang hanya menjalankan panduannya sendiri.**
- Panduan ditulis untuk engineer, tetapi cukup rinci untuk dirujuk Claude Code. Kamu membacanya utuh sekali; Claude membaca bagian yang relevan per tugas.
- Claude Code mengetahui peranmu dari `CLAUDE.local.md` (pribadi, tidak di-commit).

## Berkas yang dimuat Claude Code

| Berkas | Di-commit? | Kapan dimuat | Fungsi |
|---|---|---|---|
| `CLAUDE.md` | Ya | Setiap sesi | Aturan bersama, kepemilikan path, perintah |
| `CLAUDE.local.md` | Tidak | Setiap sesi | Peranmu dan path milikmu |
| `.claude/rules/web.md`, `ai.md`, `contracts.md`, `platform.md` | Ya | Saat Claude membuka file di folder terkait | Konvensi teknis per bagian |
| `.claude/skills/mulai-tugas`, `siap-pr` | Ya | Saat dipanggil | Alur kerja standar |
| `docs/roles/ROLE_*.md`, `docs/srs/*`, `contracts/*` | Ya | Dibaca sesuai kebutuhan | Spesifikasi lengkap |

Cek yang termuat dengan `/context` (bagian Memory files).

## Tim

| Kode | Peran | GitHub |
|---|---|---|
| A | Web (Laravel) | @Deryl7 |
| B | AI (Python) | @Ikrar06 |
| C | Platform, Data, dan QA | @Yanxe01 |

## Setup sekali per orang

```bash
git clone https://github.com/Ikrar06/sinora.git && cd sinora
git config core.hooksPath .githooks                              # wajib: hook pembuang atribusi Claude
cp docs/roles/claude-local/CLAUDE.local.A.md CLAUDE.local.md   # ganti A dengan B atau C
claude
```

Lalu di Claude Code: `/context`. Cek hook aktif dengan `git config core.hooksPath` (harus `.githooks`).

## Prompt pembuka

Karena peran sudah ada di `CLAUDE.local.md`, prompt pembuka cukup menyebut tugasnya.

**Sesi pertama (semua peran)**
```
Baca panduan peran saya bagian 1 dan 2, lalu bagian B6 dan B7. Ringkas dalam 10 poin:
apa tanggung jawab saya, path milik saya, apa yang harus saya serahkan ke orang lain,
dan tugas M0 saya. Jangan menulis kode dulu.
```

**Orang A · Web (contoh M0)**
```
/mulai-tugas Scaffold Laravel di apps/web dengan starter kit Livewire, Tailwind, Pest, Pint, dan Larastan level 6,
lalu buat DTO App\Pdf\NotulaPdfData sesuai contracts/schemas/notula_pdf_data.schema.json.
Rujukan: ROLE_A_WEB.md A7 M0.
```

**Orang B · AI (contoh M0)**
```
/mulai-tugas Buat skeleton services/ai dengan uv, FastAPI /v1/health, dan mode mock lengkap sesuai
contracts/openapi/ai-service.yaml: jobs, status, result dari contracts/fixtures/ai_result.example.json,
retry, callback HMAC, dan WebSocket /v1/live dengan JWT. Rujukan: ROLE_B_AI.md R5.12 dan R8 M0.
```

**Orang C · Platform (contoh M0)**
```
/mulai-tugas Buat infra/docker-compose.yml profil dev (mysql, redis, ai-mock) dan full sesuai
ROLE_C_PLATFORM.md C5.1 dan B6.1, beserta override GPU. Rujukan: C12 M0.
```

**Menyelesaikan tugas (semua peran)**
```
/siap-pr
```

## Alur harian

1. Ambil issue dari board pekan berjalan dengan label peranmu.
2. `/mulai-tugas <nomor issue>` → setujui rencana Claude.
3. Kerjakan, periksa diff sebelum diterima.
4. `/siap-pr` → minta review pemilik path → merge setelah CI hijau.
5. Setiap pekan: perbarui baris "Milestone berjalan" di `CLAUDE.local.md`.

## Jika Claude melanggar aturan

- Ingatkan dan minta dibatalkan. Kalau terulang, tambahkan instruksi yang lebih spesifik ke `CLAUDE.md` (lewat PR ke C) atau ke `CLAUDE.local.md` milikmu.
- CODEOWNERS dan proteksi branch tetap menjadi pengaman terakhir: PR yang menyentuh path orang lain butuh persetujuan pemiliknya.
