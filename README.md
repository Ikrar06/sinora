# SINORA

Sistem Notulensi Rapat Otomatis Berbasis Kecerdasan Buatan · Project 2 Proyek Rekayasa Perangkat Lunak · Mitra: Badan Riset dan Inovasi Daerah (Brida) Kota Makassar.

SINORA merekam rapat luring, mentranskripsi dan mengenali pembicara secara lokal, menyusun draf notula yang setiap butirnya tertaut ke bukti di transkrip, lalu menerbitkan notula dinas bertanda tangan dengan kode QR verifikasi. Seluruh AI berjalan di server sendiri.

## Struktur

| Folder | Isi | Pemilik |
|---|---|---|
| `apps/web` | Aplikasi Laravel | A (sebagian C) |
| `services/ai` | Layanan AI Python | B |
| `contracts` | Kontrak antarkomponen | A + B |
| `eval`, `e2e` | Evaluasi dan tes end-to-end | C |
| `infra` | Docker Compose, skrip | C |
| `docs` | SRS, SDD, ADR, panduan peran, manual | C (koordinator) |

## Tim

| Kode | Peran | GitHub |
|---|---|---|
| A | Web (Laravel) | @Deryl7 |
| B | AI (Python) | @Ikrar06 |
| C | Platform, Data, dan QA | @Yanxe01 |

Kepemilikan path lengkap ada di `.github/CODEOWNERS`.

## Mulai

1. Clone dan aktifkan hook Git (wajib, sekali per clone):
   ```bash
   git clone https://github.com/Ikrar06/sinora.git && cd sinora
   git config core.hooksPath .githooks
   ```
   Hook `commit-msg` membuang atribusi Claude dari pesan commit.
2. Baca `docs/roles/README.md` (cara kerja tim) dan panduan peranmu di `docs/roles/`.
3. Salin berkas peran: `cp docs/roles/claude-local/CLAUDE.local.<A|B|C>.md CLAUDE.local.md`.
4. Siapkan lingkungan sesuai panduan peran (bagian setup lokal).
5. Jalankan layanan pengembangan: `docker compose -f infra/docker-compose.yml --profile dev up` (tersedia setelah M0).
6. Buka Claude Code di root repo, jalankan `/context` untuk memastikan `CLAUDE.md` dan `CLAUDE.local.md` termuat, lalu `/mulai-tugas`.

## Dokumen

- Kebutuhan: `docs/srs/kebutuhan.md` (ringkas), `docs/srs/SRS_SINORA_v0.4.md` (lengkap; resmi `SRS_SINORA_v0.4_draf.docx`)
- Kontrak: `contracts/README.md`
- Keputusan arsitektur: `docs/adr/`
