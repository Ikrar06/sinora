---
paths:
  - "infra/**"
  - ".github/**"
  - "eval/**"
  - "e2e/**"
---

# Konvensi platform, evaluasi, dan QA

- Hanya port `web` (8000) dan `ai-api` (8100) yang dipublikasikan di compose; layanan lain di jaringan internal.
- Rahasia hanya lewat `.env` (contoh di `infra/env/.env.example`); jangan menaruh nilai rahasia di compose atau workflow.
- Audio dan data mentah evaluasi disimpan di `eval/data/` (diabaikan Git). Yang di-commit hanya manifest, anotasi teks, skrip, dan ringkasan hasil.
- Rekaman rapat asli Brida hanya diproses di PC lokal; tidak ke Colab, Kaggle, atau penyimpanan cloud.
- Pisahkan split `dev` (untuk menyetel) dan `test` (hanya untuk laporan akhir).
- Tes end-to-end memakai profil compose `dev` dengan AI mock.
