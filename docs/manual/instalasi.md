# Panduan instalasi SINORA

Panduan ini memasang SINORA sesuai target deploy [ADR-003](../adr/ADR-003-deploy-shared-hosting.md): **web Laravel di shared hosting** (PHP + MySQL) dan **layanan AI di mesin GPU terpisah** yang dijangkau lewat HTTPS. Web dan AI tidak berbagi berkas. Audio diunggah peramban langsung ke layanan AI; web tidak pernah menyimpan atau memproses audio.

Pemilik dokumen: Orang C. Langkah panjang yang sudah punya runbook sendiri tidak diulang di sini, cukup ditautkan.

## Daftar isi

1. [Gambaran sistem](#1-gambaran-sistem)
2. [Prasyarat](#2-prasyarat)
3. [Menyiapkan rahasia bersama](#3-menyiapkan-rahasia-bersama)
4. [Membangun paket rilis web](#4-membangun-paket-rilis-web)
5. [Memasang web di shared hosting](#5-memasang-web-di-shared-hosting)
6. [Memasang layanan AI di mesin GPU](#6-memasang-layanan-ai-di-mesin-gpu)
7. [HTTPS, tunnel, dan CORS](#7-https-tunnel-dan-cors)
8. [Uji setelah instalasi](#8-uji-setelah-instalasi)
9. [Cadangan](#9-cadangan)
10. [Pemecahan masalah](#10-pemecahan-masalah)

## 1. Gambaran sistem

| Bagian | Tempat | Isi |
|---|---|---|
| Web | Shared hosting | Laravel 13 (PHP 8.3), MySQL. Antrean, cache, dan sesi memakai basis data. Cron menjalankan `php artisan schedule:run` tiap menit. PDF dibuat DomPDF. Tanpa Redis, Node, Chromium, atau ffmpeg |
| Layanan AI | Mesin GPU (Docker Compose atau systemd) | API FastAPI (port 8100), worker satu proses, Redis khusus antrean AI, Ollama (LLM lokal). Audio, MP3 pemutar, checkpoint, dan hasil hanya ada di sini |
| Jalur jaringan | HTTPS | Peramban ke web; peramban ke AI (unggah, pemutar, transkrip live lewat `wss://`); server web ke AI (buat job, status, hasil); AI ke web (callback, bila web dapat dijangkau) |

Callback AI ke web bersifat *best effort*. Bila callback tidak sampai, scheduler web tetap menarik status job tiap menit (`sinora:ai-sinkron`), jadi pemrosesan tetap selesai dengan jeda paling lama sekitar 1 menit.

## 2. Prasyarat

### Shared hosting (web)

- PHP **8.3** (versi dikunci di `apps/web/composer.json`, IS-09). Ekstensi yang dipasang di image uji `shared-hosting-like` dan image rilis: `pdo_mysql`, `gd`, `intl`, `zip`, `bcmath`, `exif`, ditambah ekstensi bawaan PHP. Ekstensi `redis` dan `pcntl` tidak dibutuhkan.
- MySQL 8 (lingkungan uji memakai MySQL 8.4) dengan `utf8mb4`.
- Domain dengan **HTTPS**. Rekam langsung dari mikrofon dan transkrip live hanya berjalan di origin aman (HTTPS atau `localhost`).
- Document root dapat diarahkan ke folder `public/` aplikasi.
- Cron tiap menit (menu Cron Jobs cPanel atau `crontab`).
- Batas unggah PHP: `upload_max_filesize` minimal **9M** dan `post_max_size` minimal **10M**. Audio tidak lewat web; unggahan terbesar ke web adalah PDF di halaman verifikasi (batas aplikasi 8 MB). Batas PHP harus sedikit di atasnya karena permintaan multipart membawa data tambahan; bila `post_max_size` tepat 8M, PDF yang mendekati 8 MB ditolak dengan galat 413, bukan pesan validasi berbahasa Indonesia.
- Akses SSH atau terminal untuk menjalankan `php artisan`. Bila hosting tidak menyediakannya, catat di IS-09 dan bicarakan dengan Orang C sebelum memasang.
- Akun email SMTP instansi. Akun pengguna baru menerima tautan aktivasi lewat email, dan "Lupa kata sandi?" juga memakai email.

### Mesin GPU (layanan AI)

- GPU NVIDIA dengan driver terpasang. Acuan tim: RTX 3060 12 GB (lihat [setup WSL2 + GPU](../../services/ai/docs/setup-wsl2-gpu.md)).
- Docker dengan **NVIDIA Container Toolkit** (jalur compose), atau Python 3.11 + `uv` (jalur native/systemd, lihat [runbook layanan AI](../../services/ai/README.md#runbook-operasional-pc-gpu-demo-dan-gladi)).
- Ruang disk untuk image `gpu` (sekitar 12 GB setelah diekstrak), model Hugging Face, dan model Ollama.
- Internet **sekali** untuk mengunduh model, ditambah token Hugging Face yang sudah menerima syarat model pyannote. Setelah itu layanan berjalan tanpa internet (`HF_HUB_OFFLINE=1`).
- Alamat HTTPS untuk port 8100 (tunnel atau reverse proxy, lihat bagian 7).

### Komputer pembangun paket rilis

- Docker dan Git. Node, Composer, dan PHP tidak perlu dipasang karena pembangunan berjalan di container.

## 3. Menyiapkan rahasia bersama

Web dan layanan AI memakai **tiga rahasia yang nilainya harus sama di kedua sisi** (kontrak 2.1, [`contracts/README.md`](../../contracts/README.md)):

| Variabel | Fungsi |
|---|---|
| `AI_API_KEY` | Bearer server web ke AI (buat job, status, hasil, retry, `GET`/`DELETE` unggahan) |
| `AI_JWT_SECRET` | Kunci HS256 untuk token peramban ke AI (scope upload, live, playback; berlaku paling lama 15 menit) |
| `AI_CALLBACK_SECRET` | Kunci HMAC callback AI ke web (`X-Sinora-Timestamp` dan `X-Sinora-Signature`) |

Buat nilainya sekali di komputer tim:

```bash
bash infra/scripts/gen-secrets.sh     # membuat/melengkapi infra/.env, mengisi APP_KEY, tiga rahasia AI, dan kata sandi DB yang kosong
```

Skrip tidak menimpa nilai yang sudah ada. Salin ketiga rahasia ke `.env` web (bagian 5) dan ke `.env` mesin GPU (bagian 6). Simpan di pengelola kata sandi tim; jangan kirim lewat repo atau grup obrolan, dan jangan meng-commit berkas `.env`.

## 4. Membangun paket rilis web

Paket rilis berisi `apps/web` beserta `vendor/` tanpa dependensi dev dan aset Vite jadi di `public/build`. Node tidak ada di host web, jadi aset **wajib** dibangun sebelum rilis.

**Cara yang disarankan: dari image rilis.** `infra/docker/web.Dockerfile` membangun `vendor` (`composer install --no-dev`), aset Vite, dan menjalankan `php artisan package:discover` dengan PHP 8.3. Isinya setara paket yang diunggah ke shared hosting ([`infra/README.md`](../../infra/README.md#image-rilis-web)).

```bash
# dari root repo, pada commit yang akan dirilis
docker build -f infra/docker/web.Dockerfile -t sinora-web .
docker create --name sinora-rilis sinora-web
docker cp sinora-rilis:/var/www/html ./sinora-web-rilis
docker rm sinora-rilis
```

Folder `sinora-web-rilis/` tidak memuat `.env`, `node_modules`, log, maupun cache sesi (disaring `web.Dockerfile.dockerignore`). Kompres folder ini lalu unggah. Dicoba 8 Des 2026: sekitar 89 MB, `vendor` tanpa paket dev (Scribe tidak ikut), `public/build` lengkap.

**Cara lain: langsung di `apps/web`.** `bash infra/scripts/build-web.sh` membangun `vendor` dan `public/build` lewat container. Skrip ini memakai `--no-scripts`, jadi setelah paket diunggah jalankan `php artisan package:discover` di hosting (bagian 5, langkah 5). Folder `node_modules` yang terbentuk tidak ikut diunggah.

Sebelum rilis, jalankan uji profil `shared-hosting-like` dan catat hasilnya di [`uji-shared-hosting.md`](uji-shared-hosting.md).

## 5. Memasang web di shared hosting

Contoh path di bawah mengikuti [`pemulihan.md`](pemulihan.md): aplikasi di `$HOME/sinora/apps/web`, skrip operasional di `$HOME/sinora/infra/scripts`. Sesuaikan dengan hosting.

1. **Unggah paket** ke `$HOME/sinora/apps/web`. Unggah juga `infra/scripts/backup.sh` dan `restore.sh` ke `$HOME/sinora/infra/scripts/` untuk cadangan.
2. **Arahkan document root** domain ke `$HOME/sinora/apps/web/public`. Jangan menaruh seluruh folder aplikasi di bawah `public_html`, karena `.env` dan `storage/` akan dapat diunduh dari internet. Banyak cPanel tidak mengizinkan document root domain utama diubah; bila begitu, pilih salah satu dan catat pilihannya di IS-09:
   - **Subdomain** (mis. `sinora.domain-brida`) dengan document root sendiri ke `$HOME/sinora/apps/web/public`. Ini cara yang disarankan.
   - **Symlink**: pindahkan atau kosongkan `public_html`, lalu `ln -s $HOME/sinora/apps/web/public $HOME/public_html`. Pastikan hosting mengizinkan symlink (`FollowSymLinks`).
3. **Buat basis data** MySQL dan penggunanya (kolasi `utf8mb4_unicode_ci`).
4. **Buat `.env`** dari `apps/web/.env.example`, lalu ubah nilai berikut:

   | Variabel | Nilai produksi |
   |---|---|
   | `APP_ENV` | `production` (mematikan rute pengembangan dan mengaktifkan pemeriksaan host tepercaya) |
   | `APP_DEBUG` | `false` |
   | `APP_URL` | Alamat HTTPS web, misalnya `https://sinora.contoh.go.id`, tanpa garis miring di akhir. Juga dipakai untuk QR verifikasi `APP_URL/v/{kode}` |
   | `APP_KEY` | Kosongkan dulu, diisi `php artisan key:generate` |
   | `TRUSTED_HOSTS` | Host tambahan selain host `APP_URL`; kosongkan bila web hanya dibuka lewat `APP_URL` |
   | `TRUSTED_PROXIES` | **Kosong** bila hosting tidak berada di belakang proksi. Isi IP proksi hanya bila memang ada proksi yang meneruskan permintaan. Jangan `*` |
   | `SESSION_SECURE_COOKIE` | `true` (web berjalan di HTTPS) |
   | `LOG_LEVEL` | Disarankan `warning` atau `error` di produksi (bawaan contoh `debug`) |
   | `DB_*` | Kredensial basis data dari langkah 3 |
   | `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` | `database` (jangan diubah) |
   | `SESSION_LIFETIME` | `30` (menit, KNF-05) |
   | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS` | Akun SMTP instansi. Dengan `MAIL_MAILER=log` tautan aktivasi hanya tertulis di `storage/logs/laravel.log` |
   | `AI_SERVICE_URL` | URL HTTPS layanan AI yang dipanggil server web |
   | `AI_PUBLIC_URL` | URL HTTPS layanan AI untuk peramban (biasanya sama dengan `AI_SERVICE_URL`) |
   | `AI_PUBLIC_URL_BY_HOST` | Kosong (hanya untuk PC demo) |
   | `AI_CALLBACK_URL` | `${APP_URL}/api/internal/ai/callback` (bawaan contoh sudah begitu) |
   | `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET` | Tiga rahasia dari bagian 3, sama persis dengan di mesin GPU |
   | `SINORA_KOTA_TTD` | Kota di atas tanda tangan PDF (bawaan `Makassar`) |
   | `SINORA_VERIFIKASI_QR` | `true` bila `APP_URL` dapat dibuka publik; `false` bila tidak, agar QR tidak menunjuk alamat yang tak terjangkau |

5. **Jalankan perintah awal** dari folder aplikasi:

   ```bash
   cd $HOME/sinora/apps/web
   php artisan key:generate --force        # mengisi APP_KEY di .env
   php artisan package:discover            # wajib bila paket dibangun dengan build-web.sh; aman diulang
   php artisan migrate --force             # membuat tabel, termasuk jobs, cache, dan sessions
   php artisan db:seed --force             # di produksi hanya mengisi glosarium istilah Brida
   ```

   `DemoUserSeeder` dan `DemoMeetingSeeder` hanya berjalan di lingkungan `local` dan `testing`, jadi akun dan rapat contoh tidak dibuat di produksi. `GlossarySeeder` mengisi glosarium tanpa menimpa istilah yang sudah ada.

6. **Buat akun administrator pertama.** Registrasi mandiri dimatikan; pengguna lain dibuat administrator lewat menu Administrasi, Pengguna.

   ```bash
   php artisan sinora:buat-admin admin@contoh.go.id --nama="Nama Admin"
   ```

   Kata sandi diminta dua kali tanpa ditampilkan, sehingga tidak tersimpan di riwayat shell, dan harus memenuhi aturan kata sandi aplikasi. Bila terminal hosting tidak interaktif, baca kata sandi ke variabel `SINORA_ADMIN_PASSWORD` dengan `read -rs SINORA_ADMIN_PASSWORD && export SINORA_ADMIN_PASSWORD` (tidak tercatat di riwayat), jalankan perintah di atas dengan `--no-interaction`, lalu `unset SINORA_ADMIN_PASSWORD`. Akun langsung aktif dan terverifikasi. Setelah masuk, aktifkan autentikasi dua faktor di Pengaturan, Keamanan.

   Bila sudah ada administrator, perintah ini meminta konfirmasi dulu, dan tanpa terminal interaktif ditolak kecuali diberi `--tambahan`. Administrator berikutnya sebaiknya dibuat dari menu Pengguna supaya tercatat di log audit atas nama pembuatnya.

7. **Izin tulis.** Pengguna PHP hosting harus dapat menulis `storage/` (termasuk `storage/app/private` untuk tanda tangan, PDF terbit, dan logo) dan `bootstrap/cache/`. `php artisan storage:link` **tidak diperlukan**: berkas privat hanya disajikan lewat signed URL 15 menit, bukan lewat `public/storage`.
8. **Pasang cron tiap menit** (ganti `php` dengan path PHP 8.3 CLI dari hosting bila berbeda):

   ```cron
   * * * * * cd $HOME/sinora/apps/web && php artisan schedule:run >> /dev/null 2>&1
   ```

   Scheduler (`routes/console.php`) lalu menjalankan:

   | Perintah | Jadwal | Fungsi |
   |---|---|---|
   | `sinora:ai-sinkron` | tiap menit | Menarik status dan hasil job AI (cadangan callback) |
   | `queue:work --stop-when-empty --max-time=50` | tiap menit | Mengosongkan antrean basis data, misalnya pengiriman job AI dan penerbitan PDF |
   | `sinora:purge-recordings` | tiap hari 02.00 WITA (tetap, apa pun zona waktu server) | Menghapus audio di layanan AI setelah masa simpan (Pengaturan Aplikasi) habis |

9. **Opsional, cache konfigurasi:** `php artisan config:cache` dan `php artisan route:cache` mempercepat aplikasi. Bila dipakai, ulangi `php artisan config:cache` setiap kali `.env` diubah; bila tidak, perubahan `.env` tidak terbaca.
10. **Lengkapi data instansi** setelah masuk sebagai administrator: Pengaturan Aplikasi (nama instansi, baris kop, logo, penanda tangan bawaan, masa simpan audio), lalu tambah pengguna. Lihat [panduan pengguna](panduan-pengguna.md#9-administrator).

### Memperbarui ke rilis baru

1. `php artisan down`.
2. Ganti isi folder aplikasi dengan paket baru, **kecuali** `.env` dan `storage/`.
3. `php artisan package:discover` (setiap kali `vendor/` berganti), lalu `php artisan migrate --force`.
4. Bila memakai cache konfigurasi: `php artisan config:cache` dan `php artisan route:cache`. Bersihkan tampilan lama dengan `php artisan view:clear`.
5. `php artisan up`.

## 6. Memasang layanan AI di mesin GPU

Ada dua jalur. Keduanya memakai model dan variabel yang sama.

| Jalur | Kapan | Rujukan |
|---|---|---|
| Docker Compose GPU | Server GPU produksi atau sewa (IS-10) | `infra/docker-compose.gpu.yml`, [`infra/README.md`](../../infra/README.md#mesin-gpu-layanan-ai-asli) |
| Native + systemd | PC GPU tim (demo, gladi) | [Runbook layanan AI](../../services/ai/README.md#runbook-operasional-pc-gpu-demo-dan-gladi), [`services/ai/deploy/README.md`](../../services/ai/deploy/README.md) |

### Jalur Docker Compose

1. Klon repo di mesin GPU, lalu buat `infra/.env` dengan `bash infra/scripts/gen-secrets.sh`. Ganti tiga rahasia AI dengan nilai yang sama seperti di `.env` web.
2. Ubah nilai berikut di `infra/.env`:

   | Variabel | Nilai |
   |---|---|
   | `SINORA_AI_MODE` | `real` |
   | `SINORA_AI_JOBS_BACKEND` | `pipeline` |
   | `APP_URL` | Origin web yang dibuka di peramban, persis (skema, host, port), misalnya `https://sinora.contoh.go.id` |
   | `AI_CORS_ORIGINS` | Kosong, kecuali web juga dibuka dari alamat lain |
   | `HF_HUB_OFFLINE` | `1` (setelah model diunduh) |
   | `SINORA_AI_REAL_ENGINES` | `all` (kosong di `.env` juga dibaca `all` oleh compose GPU) |

   Nilai bawaan `.env.example` (`mock`) ditujukan untuk laptop pengembang. Kombinasi `mock` dengan `pipeline` membuat layanan menolak start.
3. Nyalakan layanan:

   ```bash
   docker compose -f infra/docker-compose.gpu.yml --profile worker up -d --build   # ai-api, ai-worker, redis, ollama
   ```

4. Unduh model LLM sekali ke volume Ollama:

   ```bash
   docker compose -f infra/docker-compose.gpu.yml --profile worker exec ollama ollama pull qwen3.5:9b
   docker compose -f infra/docker-compose.gpu.yml --profile worker exec ollama ollama pull gemma4:12b
   ```

5. Unduh model Hugging Face sekali (faster-whisper `large-v3-turbo` dan `small`, pyannote `speaker-diarization-community-1`, `BAAI/bge-m3`) dengan `HF_HUB_OFFLINE=0` dan token Hugging Face, lalu kembalikan ke `HF_HUB_OFFLINE=1`. Perintah unduhnya ada di [runbook layanan AI, bagian 1](../../services/ai/README.md#1-persiapan-sekali).
6. Periksa kesiapan. `sinora-ai doctor` harus diakhiri "Siap."; bila tidak, keluarannya menyebut pemeriksaan yang gagal (model, tag Ollama, CUDA, Redis, atau ffmpeg).

   ```bash
   docker compose -f infra/docker-compose.gpu.yml --profile worker exec ai-api sinora-ai doctor
   curl http://127.0.0.1:8100/v1/health
   ```

Hanya `ai-api` yang membuka port, dan hanya ke `127.0.0.1:8100`. Redis dan Ollama tidak dipublikasikan.

### Jalur native + systemd

> **Instalasi Brida:** jangan mengisi `SINORA_AI_IZINKAN_LLM_EKSTERNAL` atau `GEMINI_API_KEY`. Data rapat Brida wajib diproses lokal. Opsi LLM eksternal hanya untuk instalasi di luar Brida ([ADR-006](../adr/ADR-006-llm-eksternal-opsional.md)). `sinora-ai doctor` harus menampilkan `llm_lokal` OK.

Ikuti [runbook layanan AI](../../services/ai/README.md#runbook-operasional-pc-gpu-demo-dan-gladi) untuk persiapan model dan [`services/ai/deploy/README.md`](../../services/ai/deploy/README.md) untuk service systemd (`sinora-ai-redis`, `sinora-ai-api`, `sinora-ai-worker`) dan Tailscale Funnel. Variabel AI disimpan di `~/.config/sinora-ai/ai.env`, dengan nilai yang sama seperti tabel di atas.

## 7. HTTPS, tunnel, dan CORS

Peramban pengguna memanggil layanan AI secara langsung, jadi port 8100 harus terjangkau lewat **HTTPS**.

- **PC GPU tim (demo, gladi):** Tailscale Funnel dengan alamat tetap, lihat [`deploy/README.md`](../../services/ai/deploy/README.md) dan [`tunnel-funnel.md`](../../services/ai/docs/tunnel-funnel.md). Quick tunnel `cloudflared tunnel --url http://127.0.0.1:8100` hanya untuk uji sesaat karena alamatnya berganti setiap dinyalakan.
- **Server GPU produksi:** HTTPS lewat tunnel bernama atau reverse proxy di pusat data. Bentuk pastinya bergantung pada server yang disediakan (IS-10).
- Hanya port 8100 yang diekspos. Endpoint tanpa kredensial hanya `GET /v1/health`.

Pasangan nilai yang harus konsisten:

| Sisi | Variabel | Isi |
|---|---|---|
| AI | `APP_URL` | Origin web persis seperti di peramban. Satu-satunya origin CORS dan `Origin` WebSocket yang diterima (ditambah `AI_CORS_ORIGINS` bila diisi) |
| Web | `AI_PUBLIC_URL` | URL HTTPS AI untuk peramban (unggah, pemutar, `wss://.../v1/live`) |
| Web | `AI_SERVICE_URL` | URL AI untuk server web |
| Web | `AI_CALLBACK_URL` | URL callback web yang dapat dijangkau dari mesin GPU |
| Keduanya | `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET` | Nilai sama |

Setelah mengubah `APP_URL` di sisi AI, mulai ulang layanan AI (`docker compose ... up -d` agar container dibuat ulang, atau `systemctl --user restart sinora-ai-api sinora-ai-worker`).

## 8. Uji setelah instalasi

Lakukan berurutan dan catat hasilnya.

- [ ] `curl https://<alamat-ai>/v1/health` dari jaringan kantor menjawab status `ok` dengan mode `real`.
- [ ] `sinora-ai doctor` di mesin GPU diakhiri "Siap.".
- [ ] Halaman `https://<alamat-web>/login` terbuka tanpa galat dan tampil dengan gaya (aset `public/build` terbaca).
- [ ] Masuk sebagai administrator pertama, lalu buat satu akun notulis. Email aktivasi diterima.
- [ ] Cron berjalan: `php artisan schedule:list` menampilkan tiga jadwal, dan tabel `jobs` kosong kembali dalam 1 sampai 2 menit setelah ada aksi.
- [ ] Sebagai notulis, buat rapat dan unggah `contracts/fixtures/sample_meeting_30s.wav`. Unggahan mencapai 100% (bila gagal di awal, periksa CORS: `APP_URL` di sisi AI).
- [ ] Klik "Proses menjadi draf notula". Tahap berjalan sampai "Draf notula siap." (sekitar 1 menit untuk rekaman contoh).
- [ ] Coba "Mulai merekam" beberapa detik di peramban: muncul pemberitahuan perekaman, lalu transkrip live tampil.
- [ ] Di editor, audio rekaman dapat diputar dan klik paragraf melompat ke detik yang sesuai.
- [ ] Konfirmasi bagian bertanda, klik "Salin Teks", lalu tempel ke penyunting teks.
- [ ] Ajukan tanda tangan, tanda tangani, dan tunggu PDF terbit (biasanya kurang dari 1 menit lewat cron). Unduh PDF.
- [ ] Pindai QR pada PDF dengan ponsel di luar jaringan kantor. Halaman `/v/{kode}` menampilkan "Dokumen terdaftar", dan unggah PDF yang sama menghasilkan "Asli dan belum diubah".

## 9. Cadangan

Cadangan harian (MySQL dan `storage/app/private`), jadwal cron 02.00 WITA (jam cron mengikuti zona waktu server), retensi 7 harian dan 4 mingguan, serta langkah pemulihan ada di [`pemulihan.md`](pemulihan.md). `.env` dan rahasia tidak ikut dicadangkan; simpan terpisah di pengelola kata sandi tim. Model AI tidak dicadangkan karena dapat diunduh ulang.

## 10. Pemecahan masalah

| Gejala | Penyebab umum | Langkah |
|---|---|---|
| Galat 500 setelah `vendor/` diganti, menyebut kelas penyedia layanan yang tidak ditemukan | `bootstrap/cache/packages.php` masih dari rilis lama (paket dibangun dengan `--no-scripts`) | `php artisan package:discover`, lalu `php artisan config:clear` |
| Galat 500 dengan pesan tidak dapat menulis ke `storage/` atau `bootstrap/cache` | Folder dimiliki pengguna lain, misalnya `root` setelah perintah dijalankan sebagai root atau volume Docker baru | Serahkan kepemilikan ke pengguna PHP. Di compose, container `web` menjalankan `chown www-data:www-data storage/app/private` saat start; di Linux/WSL isi `WEB_UID`/`WEB_GID` di `infra/.env` lalu `up --build` |
| Tampilan polos tanpa gaya | `public/build` tidak ikut diunggah | Bangun ulang paket (bagian 4) dan unggah `public/build` |
| Permintaan ditolak padahal web berjalan, log menyebut host tidak tepercaya | `APP_ENV=production` dan host yang dibuka bukan host `APP_URL` | Samakan `APP_URL`, atau tambahkan host di `TRUSTED_HOSTS` |
| Unggahan atau transkrip live gagal, konsol peramban menyebut CORS atau WebSocket 403 | `APP_URL` di sisi AI tidak sama persis dengan origin web | Samakan skema, host, dan port, lalu mulai ulang layanan AI |
| Tombol rekam tidak meminta izin mikrofon | Web dibuka lewat HTTP biasa (bukan HTTPS atau `localhost`) | Pasang HTTPS untuk web |
| Job tidak pernah mulai atau status tidak berubah | Cron tidak berjalan, atau `AI_SERVICE_URL`/`AI_API_KEY` salah | Periksa cron dan `storage/logs/laravel.log`; samakan `AI_API_KEY` |
| Status hanya berubah tiap menit | Callback tidak sampai ke web (tidak terjangkau dari mesin GPU, atau `AI_CALLBACK_SECRET` berbeda) | Wajar bila web tidak terjangkau; polling tetap jalan. Bila web publik, periksa `AI_CALLBACK_URL` dan rahasia |
| IP di log aktivitas atau pembatas login selalu sama | `TRUSTED_PROXIES` salah | Kosongkan bila tidak ada proksi; isi hanya IP proksi yang nyata. Jangan `*` |
| PDF tidak kunjung terbit setelah tanda tangan lengkap | Antrean tidak dikosongkan (cron mati) atau penerbitan gagal | Periksa cron. Bila gagal, halaman tanda tangan menampilkan "Penerbitan PDF gagal" dengan tombol "Terbitkan ulang" |
| QR di PDF tidak dapat dibuka | `APP_URL` tidak publik | Gunakan alamat publik, atau `SINORA_VERIFIKASI_QR=false` |
| Profil `shared-hosting-like` atau PC demo: setelah `APP_URL` diubah di `infra/.env`, web atau PDF masih memakai alamat lama | Variabel compose dibaca saat container dibuat, dan `web` maupun `cron` sama-sama memakainya (antrean, termasuk penerbitan PDF, berjalan di `cron`) | Buat ulang **keduanya**: `docker compose -f infra/docker-compose.yml --profile shared-hosting-like up -d --force-recreate web cron` |
| PC demo: web 404 setelah WSL atau Docker Desktop dinyalakan ulang | Bind mount `apps/web` belum tersambung | `bash infra/scripts/start.sh` (membuat ulang container web otomatis) |
| Masalah di sisi AI (`LLM_UNAVAILABLE`, `OUT_OF_MEMORY`, model mencoba diunduh, job tertahan `queued`) | | [Runbook layanan AI, bagian 5](../../services/ai/README.md#5-pemecahan-masalah-umum) dan [`services/ai/docs/pemecahan-masalah.md`](../../services/ai/docs/pemecahan-masalah.md) |
