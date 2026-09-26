---
paths:
  - "infra/**"
  - ".github/**"
  - "eval/**"
  - "e2e/**"
---

# Konvensi platform, evaluasi, dan QA

- Target deploy mengikuti ADR-003: web di shared hosting (PHP + MySQL), layanan AI di mesin GPU lewat HTTPS. Web dan AI **tidak berbagi volume**; jangan menambahkan `/data` bersama atau Redis untuk web.
- Compose `infra/docker-compose.yml`: profil `dev` (mysql + ai-mock) dan `shared-hosting-like` (web PHP tanpa redis/pcntl/Node/Chromium/ffmpeg, mysql, cron `schedule:run`, batas unggah 8 MB). Layanan AI asli di `infra/docker-compose.gpu.yml`.
- Port yang dipublikasikan hanya web (8000) dan layanan AI (8100), terikat ke `127.0.0.1`; mysql dev juga ke `127.0.0.1` untuk web native. Layanan AI harus dapat dijangkau peramban (unggah, playback, live), untuk demo lewat tunnel HTTPS; `APP_URL` adalah satu-satunya origin CORS.
- Rahasia hanya lewat `.env` (contoh di `infra/env/.env.example`); jangan menaruh nilai rahasia di compose atau workflow.
- Audio dan data mentah evaluasi disimpan di `eval/data/` (diabaikan Git). Yang di-commit hanya manifest, anotasi teks, skrip, dan ringkasan hasil. Repo publik: anotasi rekaman mitra atau rapat Brida tidak di-commit.
- Rekaman rapat asli Brida hanya diproses di PC lokal; tidak ke Colab, Kaggle, atau penyimpanan cloud.
- Pisahkan split `dev` (untuk menyetel) dan `test` (hanya untuk laporan akhir).
- Tes end-to-end memakai profil compose `dev` dengan AI mock.
