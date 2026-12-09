# infra/

Docker Compose, Dockerfile, dan skrip operasional SINORA (pemilik: Orang C). Target deploy mengikuti ADR-003: web di shared hosting (PHP + MySQL), layanan AI di mesin GPU lewat HTTPS, tanpa volume bersama.

Butuh Docker Desktop yang sedang berjalan.

```bash
bash infra/scripts/gen-secrets.sh    # sekali (dan setelah .env.example berubah): buat/lengkapi infra/.env
```

## Profil `dev` (laptop, tanpa GPU)

```bash
docker compose -f infra/docker-compose.yml --profile dev up -d --build
docker compose -f infra/docker-compose.yml --profile dev ps
curl http://localhost:8100/v1/health          # {"status":"ok","mode":"mock",...}
```

| Layanan | Alamat dari laptop | Keterangan |
|---|---|---|
| `mysql` | `127.0.0.1:${DB_FORWARD_PORT}` (default 3306) | Basis data `sinora`; kata sandi di `infra/.env` |
| `ai-mock` | `http://localhost:${AI_FORWARD_PORT}` (default 8100) | Mock kontrak 2.0 (uploads, jobs, playback, live, JWT). CORS hanya `APP_URL` |

Web Laravel dijalankan native di `apps/web` dengan `DB_HOST=127.0.0.1`, `DB_PORT` = `DB_FORWARD_PORT`, `AI_SERVICE_URL` dan `AI_PUBLIC_URL` = `http://localhost:8100`, serta driver `database` untuk antrean, cache, dan sesi. Tidak ada Redis.

**Unggahan asli tanpa GPU** (ffprobe + MP3 pemutar, job masih mock): pakai profil `ai-real` sebagai pengganti `ai-mock`, jangan bersamaan dengan `dev` karena sama-sama port 8100:

```bash
docker compose -f infra/docker-compose.yml --profile ai-real up -d --build mysql ai-real
```

**Port bentrok** dengan MySQL lokal (XAMPP, Laragon)? Isi `DB_FORWARD_PORT=3307` di `infra/.env`.

## Profil `shared-hosting-like` (uji sebelum rilis)

```bash
docker compose -f infra/docker-compose.yml --profile shared-hosting-like up -d --build
```

Meniru shared hosting: Apache + PHP 8.3 tanpa ekstensi redis dan pcntl, tanpa Node, Chromium, ffmpeg, atau worker antrean yang terus hidup; `cron` menjalankan `php artisan schedule:run` tiap menit; batas unggah PHP 8 MB. Web di `http://localhost:${WEB_FORWARD_PORT}` (default 8000), memanggil `ai-mock` lewat jaringan compose.

`apps/web` dipasang apa adanya, jadi bangun `vendor/` dan `public/build` dulu (setelah clone baru atau lock file berubah). Skrip memakai container, tanpa PHP atau Node di komputer:

```bash
bash infra/scripts/build-web.sh                  # selalu bangun vendor (tanpa dev) dan aset
bash infra/scripts/build-web.sh --jika-berubah   # hanya bila composer.lock, package-lock.json, atau resources/ berubah
bash infra/scripts/build-web.sh --cek            # hanya laporkan
docker compose -f infra/docker-compose.yml --profile shared-hosting-like exec -u www-data web php artisan package:discover
docker compose -f infra/docker-compose.yml --profile shared-hosting-like exec -u www-data web php artisan migrate --seed --force
```

`start.sh` sudah menjalankan `package:discover` dan `migrate --force` (tanpa `--seed`) setiap kali dipanggil, jadi migrasi baru setelah `git pull` ikut terpasang. Perintah manual di atas untuk instalasi pertama atau bila tidak memakai `start.sh`.

`build-web.sh` memakai `--no-scripts`, jadi `package:discover` wajib setelah `vendor/` diganti; tanpa itu paket baru (misalnya `chillerlan/php-qrcode` untuk PDF ber-QR) tidak terdaftar. `--jika-berubah` tidak mengganti `vendor/` yang berisi paket dev (mesin pengembang), supaya tes lokal tidak rusak.

**Jalankan `php artisan` dengan `-u www-data`.** Perintah `exec` tanpa `-u` berjalan sebagai root, dan berkas yang dibuatnya (misalnya `storage/logs/laravel.log`) tidak dapat ditulis Apache, sehingga setiap peringatan log menjadi galat 500.

**Linux/WSL:** isi `WEB_UID` dan `WEB_GID` di `infra/.env` dengan hasil `id -u` dan `id -g`, lalu `up` dengan `--build`, agar Apache dapat menulis `storage/` (tanpa ini web galat 500).

**Mode demo gabungan** (web mirip hosting + AI asli di PC GPU yang sama, Hari Integrasi): AI berjalan di host (systemd, `services/ai/deploy/`), jadi jangan nyalakan `ai-mock` dan arahkan web ke host:

```bash
# infra/.env: WEB_AI_SERVICE_URL=http://host.docker.internal:8100
#             WEB_AI_CALLBACK_URL=http://127.0.0.1:8000/api/internal/ai/callback
#             AI_PUBLIC_URL dan APP_URL = URL HTTPS tunnel
docker compose -f infra/docker-compose.yml --profile shared-hosting-like up -d --build mysql web cron
```

**Membuka web dari laptop lain di tailnet:** web selalu terbit di `127.0.0.1` (localhost, Funnel, callback AI). Isi `WEB_BIND_IP` dengan IP tailnet PC demo (`tailscale ip -4`) untuk menambah satu alamat; **jangan `0.0.0.0`**, karena web uji beserta akun contohnya akan terbuka ke seluruh jaringan. Tambahkan juga alamat itu ke `AI_CORS_ORIGINS` (origin web yang diterima AI) dan, agar unggahan tidak memutar lewat Funnel publik, ke `AI_PUBLIC_URL_BY_HOST`, misalnya `localhost=http://localhost:8100,<ip-tailnet>=http://<ip-tailnet>:8100`.

**Web 404 setelah WSL atau Docker Desktop dinyalakan ulang:** bind mount `apps/web` kadang belum tersambung. Buat ulang container web dan cron dengan `docker compose -f infra/docker-compose.yml --profile shared-hosting-like up -d --force-recreate web cron` (`infra/scripts/start.sh` melakukannya otomatis).

**PC demo setelah `git pull`:** jalankan `bash infra/scripts/start.sh`. Skrip ini:
- membangun ulang `vendor/` atau aset bila masukannya berubah (`build-web.sh --jika-berubah`; bila offline, web tetap menyala dengan versi lama);
- membuat ulang `web` dan `cron` bila `infra/.env` berubah (misalnya `APP_URL`; antrean penerbitan PDF berjalan di `cron`);
- memulihkan pemilik `storage/` dan `bootstrap/cache` bila ada berkas yang tidak dapat ditulis www-data;
- menjalankan `package:discover`, `view:clear`, dan `config:clear` sebagai www-data.

`host.docker.internal` menjangkau AI yang mendengar `127.0.0.1:8100` hanya di Docker Desktop (Windows, macOS, WSL dengan Docker Desktop). Di Docker Engine Linux asli, port loopback host tidak terjangkau dari container; pakai URL Funnel AI untuk `WEB_AI_SERVICE_URL`.

## Image rilis web

```bash
docker build -f infra/docker/web.Dockerfile -t sinora-web .   # dari root repo
```

Membangun `vendor` (tanpa dev) dan aset Vite di tahap terpisah, lalu menyalinnya ke runtime Apache + PHP 8.3 yang sama dengan profil `shared-hosting-like`. Image akhir tidak memuat Node, Chromium, ffmpeg, maupun dependensi dev, sehingga isinya setara paket yang diunggah ke shared hosting.

## Mesin GPU (layanan AI asli)

```bash
docker compose -f infra/docker-compose.gpu.yml up -d --build                   # ai-api + redis AI
docker compose -f infra/docker-compose.gpu.yml --profile worker up -d --build  # + ai-worker + ollama (GPU)
```

**Persiapan model pertama kali** (sekali per mesin; langkah lengkap di [runbook layanan AI](../services/ai/README.md#runbook-operasional-pc-gpu-demo-dan-gladi)):

```bash
docker compose -f infra/docker-compose.gpu.yml --profile worker exec ollama ollama pull qwen3.5:9b
docker compose -f infra/docker-compose.gpu.yml --profile worker exec ollama ollama pull gemma4:12b
# model Hugging Face (Whisper, pyannote, embedding): jalankan sekali dengan HF_HUB_OFFLINE=0 dan token HF,
# lalu kembalikan ke HF_HUB_OFFLINE=1 agar layanan berjalan tanpa internet
```

Butuh NVIDIA Container Toolkit. Image bawaan target `gpu` (sekitar 12 GB); tanpa GPU isi `AI_BUILD_TARGET=real-cpu` (unggahan asli, job mock). `ai-api` dijangkau peramban lewat tunnel HTTPS; `APP_URL` wajib berisi alamat web (origin CORS).

**Di mesin GPU, ubah `infra/.env`:** `SINORA_AI_MODE=real` dan `SINORA_AI_JOBS_BACKEND=pipeline`. Nilai bawaan `.env.example` (`mock`) ditujukan untuk komputer pengembangan dan menimpa default `pipeline` di compose GPU; kombinasi `mock` + `pipeline` membuat layanan menolak start.

## Berkas

| Berkas | Isi |
|---|---|
| `docker-compose.yml` | Profil `dev` dan `shared-hosting-like` |
| `docker-compose.gpu.yml` | Layanan AI di mesin GPU |
| `docker/shared-hosting.Dockerfile` | Image PHP ala shared hosting (+ `php.ini`, skrip cron) |
| `docker/web.Dockerfile` | Image rilis web: vendor tanpa dev + aset Vite jadi + runtime ala hosting (konteks root repo, `web.Dockerfile.dockerignore`) |
| `env/.env.example` | Contoh variabel berkomentar (kontrak 2.0) |
| `scripts/gen-secrets.sh` | Membuat/melengkapi `infra/.env` dan mengisi rahasia yang kosong |
| `scripts/backup.sh`, `scripts/restore.sh` | Cadangan harian (MySQL + `storage/app/private` + teks AI tanpa audio, 7 harian + 4 mingguan) dan pemulihannya; panduan di [`docs/manual/pemulihan.md`](../docs/manual/pemulihan.md) |
| `tests/backup-restore.sh` | Uji pulang-pergi cadangan dan pemulihan (dijalankan `ci-infra`) |
| `tests/build-web.sh`, `tests/start.sh` | Uji `build-web.sh --jika-berubah`/`--cek` dan `start.sh` dengan stub, tanpa Docker (dijalankan `ci-infra`) |
| `tests/cadangan-proyek.sh` | Uji stub bahwa `backup.sh`/`restore.sh --compose` mengambil basis data dan volume storage dari proyek compose yang sama (`COMPOSE_PROJECT_NAME` di lingkungan, lalu `infra/.env`) |
| `scripts/build-web.sh` | Membangun `apps/web/vendor` (tanpa dev) dan `public/build` lewat container untuk profil `shared-hosting-like`; `--jika-berubah` hanya bila masukannya berubah |
| `scripts/start.sh` | Menyalakan PC demo: AI (systemd), web + MySQL + cron, Funnel; memperbarui vendor/aset dan pemilik `storage/` |
| `scripts/setup-github.sh` | Label dan milestone GitHub |
