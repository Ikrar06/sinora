---
paths:
  - "apps/web/**"
---

# Konvensi web (Laravel)

- Stack: Laravel + Livewire 3 + Alpine.js + Tailwind. Tes dengan Pest; format dengan Pint; analisis statis Larastan level 6.
- Semua path berkas data lewat helper `App\Support\DataPath` (akar `SINORA_DATA_DIR`, default `/data`). Jangan menulis path absolut di kode.
- Panggilan ke layanan AI hanya lewat kelas klien di `app/Services/Ai/`. Di tes, gunakan `Http::fake()` dengan fixture dari `contracts/fixtures/`.
- Validasi hasil AI terhadap `contracts/schemas/ai_result.schema.json` sebelum disimpan.
- Callback AI diverifikasi dengan HMAC (`X-Sinora-Signature`) memakai `hash_equals`.
- Otorisasi lewat Policy per model; notulis hanya mengakses rapat yang ia catat atau buat.
- Berkas privat hanya lewat signed route berlaku 15 menit.
- Catat aksi penting dengan `activity()` (spatie/laravel-activitylog).
- File milik Orang C di dalam `apps/web` (lihat CLAUDE.md) tidak diubah oleh Orang A, dan sebaliknya.
- Teks antarmuka berbahasa Indonesia; tanggal format Indonesia (contoh "Senin, 21 September 2026").
