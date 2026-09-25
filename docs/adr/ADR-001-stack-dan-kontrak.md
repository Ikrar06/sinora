# ADR-001: Stack teknologi dan kontrak v1.0

- **Status:** Diusulkan (disahkan pada rapat kontrak M0); **sebagian diganti oleh ADR-002 dan ADR-003** (September 2026)
- **Tanggal:** September 2026
- **Pengambil keputusan:** A, B, C
- **Kebutuhan terkait:** BT-01, BT-02, BT-03, KA-06 s.d. KA-11, KNF-01, KNF-26, KNF-27

## Konteks
Mitra memakai Laravel (SIGAP) dan tidak mengizinkan data rapat diproses layanan AI pihak ketiga. Perangkat acuan adalah satu GPU RTX 3060 12 GB. Tiga orang harus bekerja paralel dalam satu monorepo.

## Keputusan
- Web: Laravel + Livewire 3 + Alpine.js + Tailwind; MySQL 8; ~~Redis; spatie/laravel-pdf (Browsershot)~~ → diganti ADR-003 (antrean/cache/sesi `database`, `barryvdh/laravel-dompdf`); Sanctum; activitylog.
- AI: Python 3.11, FastAPI, RQ, faster-whisper, pyannote.audio, Ollama, sentence-transformers. Model dan pola pipeline ditetapkan di ADR-002.
- Integrasi web ↔ AI lewat REST + callback HMAC + WebSocket live, didefinisikan di `contracts/`. Versi 1.0 diganti **kontrak 2.0** (unggah langsung browser → AI dengan JWT).
- ~~Volume bersama `/data` untuk audio, checkpoint, dan PDF.~~ → diganti ADR-003: tidak ada volume bersama; audio hanya di sisi AI, PDF di disk lokal web.
- ~~Deploy dengan Docker Compose + NVIDIA Container Toolkit.~~ → diganti ADR-003: web di shared hosting; Docker Compose + NVIDIA Container Toolkit hanya untuk layanan AI dan lingkungan pengembangan.

## Konsekuensi
- Web dapat dikembangkan tanpa GPU memakai mode mock.
- MySQL diganti PostgreSQL bila SIGAP ternyata memakai PostgreSQL (IS-03), dengan ADR baru.
- Pemilihan model ditetapkan di ADR-002 (diusulkan dari uji asap B, difinalkan C setelah benchmark T9).
- Lokasi deploy dan batasan shared hosting ditetapkan di ADR-003.
