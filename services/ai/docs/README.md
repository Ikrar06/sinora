# Dokumentasi teknis layanan AI SINORA (B-M6-01)

Untuk engineer yang menjalankan, merawat, atau mengganti model layanan AI (`services/ai`). Rujukan lengkap perilaku API ada di [`../README.md`](../README.md), kontrak di [`contracts/`](../../../contracts/README.md), dan versi model/prompt/konfigurasi per rilis di [`../CHANGELOG.md`](../CHANGELOG.md). Bila isi berbeda, kontrak dan kode yang berlaku.

| Dokumen | Isi |
|---|---|
| [Arsitektur](arsitektur.md) | Posisi layanan AI terhadap web, komponen, alur unggah → job → callback, alur tahap pipeline, siklus GPU |
| [Konfigurasi](konfigurasi.md) | Lapisan konfigurasi (`default.yaml`, kandidat, env), kunci penting, variabel lingkungan |
| [Mengganti model](model.md) | ASR, LLM, embedding, dan live; penantang Qwen3-ASR; benchmark dan aturan ganti ADR-002 |
| [Setup Windows + WSL2 + GPU](setup-wsl2-gpu.md) | PC RTX 3060: driver, WSL2, uv, Ollama, model, `doctor` |
| [Tunnel Tailscale Funnel](tunnel-funnel.md) | Alamat HTTPS tetap untuk integrasi dan demo, keamanan, mematikan akses publik |
| [Demo](demo.md) | Mode demo, demo tanpa internet (Expo), cadangan hasil |
| [Pemecahan masalah](pemecahan-masalah.md) | Gejala, penyebab, dan langkah |

Keputusan arsitektur: [ADR-002 model dan pola pipeline](../../../docs/adr/ADR-002-pemilihan-model.md), [ADR-003 shared hosting dan AI terpisah](../../../docs/adr/ADR-003-deploy-shared-hosting.md). Panduan peran: [`docs/roles/ROLE_B_AI.md`](../../../docs/roles/ROLE_B_AI.md).

Dokumen ini disimpan di `services/ai/docs/` (milik B). Bila C ingin memuatnya di `docs/` untuk manual, salin lewat PR ke C dengan tautan balik ke sini.
