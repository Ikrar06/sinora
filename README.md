# SINORA

**Sistem Notulensi Rapat Otomatis Berbasis Kecerdasan Buatan**, dibuat untuk Badan Riset dan Inovasi Daerah (Brida) Kota Makassar dalam Project 2 Proyek Rekayasa Perangkat Lunak, Universitas Hasanuddin.

SINORA mengubah rekaman rapat luring menjadi notula dinas. Notulis cukup merekam rapat dari peramban atau mengunggah berkas rekaman. SINORA mengenali pembicara, mentranskripsi, dan menyusun draf **Jalannya Rapat** yang setiap paragrafnya menunjuk kutipan bukti di transkrip. Setelah ditinjau, hasilnya siap ditempel ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP dan diterbitkan sebagai **PDF notula bertanda tangan** dengan kode QR verifikasi.

Semua model AI berjalan di perangkat instansi sendiri. Rekaman dan isi rapat tidak dikirim ke layanan AI eksternal. Untuk pemakaian di luar Brida, layanan AI punya opsi LLM eksternal yang mati secara bawaan dan harus dinyalakan eksplisit ([ADR-006](docs/adr/ADR-006-llm-eksternal-opsional.md)); audio dan transkripsi tetap lokal.

![Dasbor SINORA](docs/manual/gambar/dasbor.webp)

## Fitur utama

| Fitur | Keterangan |
|---|---|
| Rekam atau unggah | Rekam langsung dari peramban dengan transkrip pratinjau, atau unggah MP3, M4A, WAV, OGG, WEBM, dan MP4 sampai 4 jam. Audio dikirim langsung ke layanan AI, tidak lewat server web |
| Transkripsi dan pembicara | Transkrip bahasa Indonesia bercap waktu, label pembicara otomatis, dan pemetaan label ke nama serta jabatan |
| Draf berbukti | Narasi bernomor yang kronologis, rincian topik, pokok pembahasan, keputusan, dan tindak lanjut. Bagian tanpa bukti yang kuat ditandai dan wajib dikonfirmasi notulis |
| Editor | Klik paragraf untuk melompat ke kutipan dan audionya, sunting dengan simpan otomatis, versi dan perbandingan, kelola topik |
| Salin Teks ke SIGAP | Satu tombol menyalin narasi bernomor siap tempel ke SIGAP |
| Tanda tangan dan PDF | Tanda tangan kanvas oleh notulis dan pimpinan bila diminta. PDF terbit otomatis dengan kop instansi, nomor dokumen, dan QR |
| Verifikasi publik | Siapa pun yang memindai QR dapat mengunggah PDF dan memeriksa apakah berkas itu asli dan belum diubah |
| API integrasi | API bertoken untuk sistem lain, misalnya SIGAP: membuat, mengubah, dan menghapus rapat terjadwal, serta mengambil narasi, rincian, dan PDF |
| Administrasi | Akun dan peran, kop dan logo PDF, glosarium istilah, masa simpan audio, token API |

| Editor notula | PDF notula |
|---|---|
| ![Editor notula dengan transkrip dan bukti](docs/manual/gambar/editor.webp) | ![PDF notula bertanda tangan](docs/manual/gambar/pdf.webp) |
| **Status pemrosesan AI** | **Verifikasi keaslian** |
| ![Status pemrosesan AI dengan perkiraan sisa waktu](docs/manual/gambar/status-proses.webp) | ![Halaman verifikasi publik](docs/manual/gambar/verifikasi.webp) |

## Arsitektur

```
Peramban notulis ──HTTPS──> Web SINORA (Laravel, shared hosting, MySQL)
      │                          │   ▲
      │ unggah audio,            │   │ callback status (bila web terjangkau)
      │ transkrip live (wss)     ▼   │
      └──────────HTTPS──────> Layanan AI SINORA (Python, mesin GPU)
                                 diarisasi, ASR, topik, LLM lokal (Ollama)
```

- **Web** (`apps/web`): Laravel 13, Livewire 4, Flux, Tailwind 4, MySQL. Cocok untuk shared hosting: antrean, cache, dan sesi memakai basis data, cron tiap menit, PDF dengan DomPDF, tanpa Node, Redis, Chromium, atau ffmpeg di server.
- **Layanan AI** (`services/ai`): FastAPI, worker satu proses, dan Redis khusus antrean AI. Model yang dipakai:
  - pyannote untuk mengenali pembicara;
  - faster-whisper large-v3-turbo untuk transkripsi;
  - BGE-M3 untuk segmentasi topik;
  - Qwen3.5 9B lewat Ollama untuk menyusun notula, dengan pemeriksa konsistensi Gemma 4.
- **Kontrak** (`contracts`): skema JSON dan fixture yang mengikat web dan layanan AI.

Keputusan lengkap ada di [`docs/adr/`](docs/adr/): stack dan kontrak (ADR-001), pemilihan model (ADR-002), deploy shared hosting (ADR-003), versi stack web (ADR-004), dan API integrasi (ADR-005).

## Kinerja terukur

Diukur di satu PC dengan RTX 3060 12 GB, tempat web dan AI berjalan bersama ([`eval/results/20261208_kinerja.md`](eval/results/20261208_kinerja.md)):

- Rekaman 59 menit 44 detik selesai diproses dalam 19 menit 3 detik (target paling lama 20 menit).
- Selama pemrosesan berjalan, 10 pengguna aktif menghasilkan 2.660 permintaan: 0 gagal, p95 86 ms.

## Mencoba secara lokal

Butuh Docker; tidak perlu PHP, Node, atau GPU di komputer. Profil `shared-hosting-like` menjalankan web seperti di shared hosting, sedangkan layanan AI berjalan dalam mode tiruan (mock) sesuai kontrak:

```bash
git clone <alamat repo> sinora && cd sinora
bash infra/scripts/gen-secrets.sh       # membuat infra/.env beserta rahasia acak
bash infra/scripts/build-web.sh         # membangun vendor/ dan aset web di dalam container
docker compose -f infra/docker-compose.yml --profile shared-hosting-like up -d --build
docker compose -f infra/docker-compose.yml --profile shared-hosting-like exec -u www-data web php artisan package:discover
docker compose -f infra/docker-compose.yml --profile shared-hosting-like exec -u www-data web php artisan migrate --seed --force
```

Buka `http://localhost:8000` dan masuk dengan akun contoh dari seeder: `notulis@sinora.test`, `pimpinan@sinora.test`, atau `admin@sinora.test`, kata sandi `password`. Akun contoh hanya untuk pengembangan. Di Linux atau WSL, isi dulu `WEB_UID` dan `WEB_GID` di `infra/.env` (lihat [`infra/README.md`](infra/README.md)).

Untuk instalasi sungguhan dengan layanan AI asli di mesin GPU, ikuti [panduan instalasi](docs/manual/instalasi.md).

## Dokumentasi

| Untuk | Dokumen |
|---|---|
| Pengguna (notulis, pimpinan, administrator) | [Panduan pengguna](docs/manual/panduan-pengguna.md) |
| Pemasang dan pengelola server | [Panduan instalasi](docs/manual/instalasi.md), [cadangan dan pemulihan](docs/manual/pemulihan.md), [runbook layanan AI](services/ai/README.md#runbook-operasional-pc-gpu-demo-dan-gladi) |
| Pengembang sistem lain (SIGAP) | [Dokumentasi API](docs/api/), [integrasi SIGAP](docs/integrasi-sigap.md) |
| Serah terima ke Brida | [Paket serah terima](docs/manual/serah-terima.md) |
| Kebutuhan dan rancangan | [Kebutuhan ringkas](docs/srs/kebutuhan.md), [SRS lengkap](docs/srs/SRS_SINORA_v0.4.md), [kontrak](contracts/README.md), [ADR](docs/adr/) |
| Pengujian | [UAT](docs/manual/uat.md), [uji kegunaan](docs/manual/uji-kegunaan.md), [uji mitra](docs/manual/uji-mitra.md), [daftar cek demo Expo](docs/manual/demo-expo.md) |

## Struktur repo

| Folder | Isi |
|---|---|
| `apps/web` | Aplikasi web Laravel |
| `services/ai` | Layanan AI Python |
| `contracts` | Kontrak antarkomponen (skema dan fixture) |
| `eval`, `e2e` | Evaluasi dan tes end-to-end |
| `infra` | Docker Compose dan skrip operasional |
| `docs` | SRS, ADR, manual, dokumentasi API, catatan mitra |

## Tim

| Peran | Nama GitHub |
|---|---|
| Web (Laravel) | @Deryl7 |
| AI (Python) | @Ikrar06 |
| Platform, Data, dan QA | @Yanxe01 |

Mitra: Badan Riset dan Inovasi Daerah (Brida) Kota Makassar.

## Lisensi

Kode SINORA dirilis di bawah [lisensi MIT](LICENSE). Pustaka dan model AI yang dipakai tunduk pada lisensinya masing-masing, termasuk atribusi CC-BY-4.0 untuk model pengenal pembicara pyannote; lihat [`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md). Cara berkontribusi ada di [`CONTRIBUTING.md`](CONTRIBUTING.md), dan cara melaporkan celah keamanan di [`SECURITY.md`](SECURITY.md).

## Untuk tim pengembang

1. Aktifkan hook Git sekali per clone: `git config core.hooksPath .githooks`. Hook `commit-msg` membuang atribusi Claude dari pesan commit.
2. Baca [`docs/roles/README.md`](docs/roles/README.md) (cara kerja tim) dan panduan peranmu di [`docs/roles/`](docs/roles/).
3. Salin berkas peran: `cp docs/roles/claude-local/CLAUDE.local.<A|B|C>.md CLAUDE.local.md`.
4. Kepemilikan path ada di [`.github/CODEOWNERS`](.github/CODEOWNERS). Kerja di branch baru (`web/`, `ai/`, `plat/`, `eval/`, `contract/`) dan lewat pull request.
5. Perintah uji per bagian ada di [`CLAUDE.md`](CLAUDE.md#perintah).
