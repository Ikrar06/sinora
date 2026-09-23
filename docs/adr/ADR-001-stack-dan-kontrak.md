# ADR-001: Stack teknologi dan kontrak v1.0

- **Status:** Diusulkan (disahkan pada rapat kontrak M0)
- **Tanggal:** September 2026
- **Pengambil keputusan:** A, B, C
- **Kebutuhan terkait:** BT-01, BT-02, BT-03, KA-06 s.d. KA-11, KNF-01, KNF-26, KNF-27

## Konteks
Mitra memakai Laravel (SIGAP) dan tidak mengizinkan data rapat diproses layanan AI pihak ketiga. Perangkat acuan adalah satu GPU RTX 3060 12 GB. Tiga orang harus bekerja paralel dalam satu monorepo.

## Keputusan
- Web: Laravel + Livewire 3 + Alpine.js + Tailwind; MySQL 8; Redis; spatie/laravel-pdf (Browsershot); Sanctum; activitylog.
- AI: Python 3.11, FastAPI, RQ, faster-whisper, pyannote.audio, Ollama, sentence-transformers.
- Integrasi web ↔ AI lewat REST + callback HMAC + WebSocket live, didefinisikan di `contracts/` versi 1.0.
- Volume bersama `/data` untuk audio, checkpoint, dan PDF.
- Deploy dengan Docker Compose + NVIDIA Container Toolkit.

## Konsekuensi
- Web dapat dikembangkan tanpa GPU memakai mode mock.
- MySQL diganti PostgreSQL bila SIGAP ternyata memakai PostgreSQL (IS-03), dengan ADR baru.
- Pemilihan model akhir ditetapkan di ADR-002 berdasarkan benchmark.
