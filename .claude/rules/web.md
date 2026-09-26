---
paths:
  - "apps/web/**"
---

# Konvensi web (Laravel)

- Stack (ADR-004): Laravel 13, **Livewire 4** (bukan Livewire 3; periksa API sebelum menulis komponen), Flux 2 tier gratis (tanpa komponen Pro), Alpine.js, Tailwind 4, Fortify. PHP dikunci 8.3; jangan menambah dependensi yang menuntut PHP lebih tinggi. Tes dengan Pest 4; format dengan Pint; analisis statis Larastan level 6.
- **Kompatibel shared hosting (ADR-003):** tanpa Redis, Node, Chromium, ffmpeg, atau proses yang terus hidup di server. Antrean, cache, dan sesi memakai driver `database`; cron menjalankan `schedule:run` tiap menit dan scheduler menjalankan `queue:work --stop-when-empty`. Aset Vite dibangun sebelum rilis.
- **Web tidak menyimpan atau memproses audio** (kontrak 2.0). Peramban mengunggah langsung ke layanan AI (`/v1/uploads`); web hanya menyimpan `recordings.ai_upload_id`. Tidak ada volume bersama dengan AI.
- Logika domain di `app/Domain/Notulensi/`. Panggilan ke layanan AI dan penerbitan JWT hanya lewat `app/Domain/Notulensi/Ai/`. Di tes, gunakan `Http::fake()` dengan fixture dari `contracts/fixtures/`.
- JWT peramban → AI: HS256 dengan `AI_JWT_SECRET`, masa berlaku paling lama 15 menit, klaim sesuai `contracts/schemas/ai_token_claims.schema.json`. `AI_PUBLIC_URL` untuk peramban, `AI_SERVICE_URL` untuk server. Kontrak 2.1: Bearer server memakai `AI_API_KEY`; callback diverifikasi dengan `AI_CALLBACK_SECRET` atas `timestamp.body` mentah (`hash_equals`, tolak selisih lebih dari 5 menit), dan status dengan `seq` yang tidak lebih besar diabaikan.
- Validasi hasil AI terhadap `contracts/schemas/ai_result.schema.json` sebelum disimpan. `narrative[]` disimpan sebagai `minute_items.section = jalannya_rapat`.
- Callback AI diverifikasi dengan HMAC (`X-Sinora-Signature`) memakai `hash_equals`. Callback bersifat best effort; polling scheduler adalah cadangan.
- PDF dengan DomPDF (`barryvdh/laravel-dompdf`): tata letak tabel, tanpa flex/grid, semua gambar data URI PNG/JPEG (termasuk QR).
- Tanda tangan dan PDF di `storage/app/private`, hanya lewat signed route berlaku 15 menit. Audio hanya lewat token playback AI.
- Otorisasi lewat Policy per model; notulis hanya mengakses rapat yang ia catat atau buat.
- Catat aksi penting dengan `activity()` (spatie/laravel-activitylog).
- File milik Orang C di dalam `apps/web` (lihat CLAUDE.md) tidak diubah oleh Orang A, dan sebaliknya.
- Teks antarmuka berbahasa Indonesia; tanggal format Indonesia (contoh "Senin, 21 September 2026").
