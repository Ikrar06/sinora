# ADR-001: Stack teknologi dan kontrak v1.0

- **Status:** Diterima; **sebagian diganti oleh ADR-002, ADR-003, dan ADR-004** (September 2026). Kontrak 1.0 diganti kontrak 2.0 lalu 2.1 (lihat Pengesahan kontrak)
- **Tanggal:** September 2026
- **Pengambil keputusan:** A, B, C
- **Kebutuhan terkait:** BT-01, BT-02, BT-03, KA-06 s.d. KA-11, KNF-01, KNF-26, KNF-27

## Konteks
Mitra memakai Laravel (SIGAP) dan tidak mengizinkan data rapat diproses layanan AI pihak ketiga. Perangkat acuan adalah satu GPU RTX 3060 12 GB. Tiga orang harus bekerja paralel dalam satu monorepo.

## Keputusan
- Web: Laravel + ~~Livewire 3~~ Livewire 4 (ADR-004) + Alpine.js + Tailwind; MySQL 8; ~~Redis; spatie/laravel-pdf (Browsershot)~~ → diganti ADR-003 (antrean/cache/sesi `database`, `barryvdh/laravel-dompdf`); Sanctum; activitylog.
- AI: Python 3.11, FastAPI, RQ, faster-whisper, pyannote.audio, Ollama, sentence-transformers. Model dan pola pipeline ditetapkan di ADR-002.
- Integrasi web ↔ AI lewat REST + callback HMAC + WebSocket live, didefinisikan di `contracts/`. Versi 1.0 diganti **kontrak 2.0** (unggah langsung browser → AI dengan JWT).
- ~~Volume bersama `/data` untuk audio, checkpoint, dan PDF.~~ → diganti ADR-003: tidak ada volume bersama; audio hanya di sisi AI, PDF di disk lokal web.
- ~~Deploy dengan Docker Compose + NVIDIA Container Toolkit.~~ → diganti ADR-003: web di shared hosting; Docker Compose + NVIDIA Container Toolkit hanya untuk layanan AI dan lingkungan pengembangan.

## Konsekuensi
- Web dapat dikembangkan tanpa GPU memakai mode mock.
- MySQL diganti PostgreSQL bila SIGAP ternyata memakai PostgreSQL (IS-03), dengan ADR baru.
- Pemilihan model ditetapkan di ADR-002 (diusulkan dari uji asap B, difinalkan C setelah benchmark T9).
- Lokasi deploy dan batasan shared hosting ditetapkan di ADR-003.
- Versi stack web (Laravel 13, Livewire 4, Flux, Fortify) ditetapkan di ADR-004.

## Pengesahan kontrak

Kontrak antarkomponen di `contracts/` disahkan lewat PR berlabel `contract-change` yang wajib disetujui A dan B (CODEOWNERS), lalu di-merge ke `main`. Rincian perubahan ada di `contracts/CHANGELOG.md`.

| Versi | Disahkan (merge ke `main`) | PR | Isi utama |
|---|---|---|---|
| 1.0.0 | 24 September 2026 | struktur awal repo | REST layanan AI, callback HMAC, WebSocket live, volume bersama `/data` |
| 2.0.0 | 26 September 2026 | #3 | Unggah langsung peramban → AI dengan JWT (`upload_id`), tanpa volume bersama; `narrative[]` di AiResult; `notula_pdf_data` meniru halaman notula SIGAP (rapat mitra 2, ADR-003) |
| 2.1.0 | 27 September 2026 | #26 | Tiga rahasia terpisah (`AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET`), `X-Sinora-Timestamp` pada callback, `upload_ids`, `seq` status (issue #7) |

Judul versi 2.0.0 dan 2.1.0 di `contracts/CHANGELOG.md` masih bertanda "diusulkan"; pemilik kontrak (A dan B) dapat memperbaruinya menjadi "disahkan" pada perubahan kontrak berikutnya.
