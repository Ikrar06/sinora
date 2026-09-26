# sinora-ai · layanan AI SINORA

Layanan yang menerima audio langsung dari browser, memprosesnya menjadi `AiResult` 2.0 (narasi Jalannya Rapat + rincian), dan menyediakan transkrip live. Kontrak: [`contracts/`](../../contracts/README.md) versi 2.1.0. Pemilik: Orang B. Panduan: [`docs/roles/ROLE_B_AI.md`](../../docs/roles/ROLE_B_AI.md).

Status saat ini:

| Bagian | `SINORA_AI_MODE=mock` | `SINORA_AI_MODE=real` |
|---|---|---|
| `/v1/uploads` | Tanpa ffmpeg: durasi dari header WAV, playback berkas asli | **Asli**: ffprobe, MP3 64 kbps mono di latar, status tahan restart |
| `/v1/jobs` | Mock (fixture) | Mock (fixture) + peringatan di `warnings` (`SINORA_AI_JOBS_BACKEND=mock`) |
| `/v1/live` | Naskah tetap | Naskah tetap |

Pipeline asli (`SINORA_AI_JOBS_BACKEND=pipeline`) menyusul di B-M1-02; saat ini nilai itu membuat layanan menolak start.

## Menjalankan

Butuh [uv](https://docs.astral.sh/uv/). Python dikelola uv (`.python-version` = 3.12). Mode mock tidak butuh GPU, torch, Redis, atau ffmpeg. Mode real butuh `ffmpeg` dan `ffprobe` di PATH (`sudo apt install ffmpeg`); layanan menolak start jika keduanya tidak ada.

```bash
cd services/ai
uv sync
# Tiga rahasia terpisah (kontrak 2.1); samakan nilainya dengan .env web
export AI_API_KEY=$(openssl rand -hex 32)          # Bearer server web → AI
export AI_JWT_SECRET=$(openssl rand -hex 32)       # kunci JWT token browser
export AI_CALLBACK_SECRET=$(openssl rand -hex 32)  # kunci HMAC callback AI → web
export APP_URL=http://localhost:8000              # origin web; satu-satunya origin CORS
uv run uvicorn sinora_ai.api.main:app --port 8100                         # mock
SINORA_AI_MODE=real uv run uvicorn sinora_ai.api.main:app --port 8100     # unggahan asli
```

Cek: `curl http://localhost:8100/v1/health` → `{"status":"ok","mode":"mock","device":"cpu","version":"0.1.0"}`.

### Dengan Docker

```bash
docker build -t sinora-ai:mock --target mock services/ai            # juga default tanpa --target
docker build -t sinora-ai:real-cpu --target real-cpu services/ai
docker run --rm -p 127.0.0.1:8100:8100 \
  -e AI_API_KEY -e AI_JWT_SECRET -e AI_CALLBACK_SECRET -e APP_URL=http://localhost:8000 \
  -v "$PWD/contracts:/contracts:ro" -v sinora-ai-data:/var/lib/sinora-ai \
  sinora-ai:real-cpu
```

| Target | Isi | Ukuran (perkiraan) |
|---|---|---|
| `mock` | `python:3.12-slim` + venv, tanpa ffmpeg/torch | ±240 MB |
| `real-cpu` | `mock` + `ffmpeg` dari apt Debian 13 (`--no-install-recommends`), `SINORA_AI_MODE=real` | ±860 MB (terukur 864 MB; ffmpeg 7.1 dan dependensinya sekitar 630 MB) |
| `gpu` | Base CUDA runtime + model | Menyusul di B-M1-02 |

Semua target berjalan sebagai user non-root `sinora` (uid 10001) di port 8100 dengan `HEALTHCHECK` ke `/v1/health`. Fixture kontrak dibaca dari `/contracts` (mount baca-saja), dan data disimpan di `/var/lib/sinora-ai`. Pasang volume di sana agar unggahan bertahan saat container dibuat ulang. Jika web berjalan native di host, isi `callback_url` dengan `http://host.docker.internal:8000/...`; di Linux tambahkan `--add-host host.docker.internal:host-gateway`.

**Target `gpu` menyusul di B-M1-02** sebagai stage terpisah di `Dockerfile` yang sama (base CUDA runtime, ffmpeg, dan model).

**Usulan optimasi ukuran `real-cpu` (belum dikerjakan):** paket ffmpeg Debian menarik banyak pustaka video dan grafis yang tidak dipakai. Ada tiga pilihan:
- memakai build ffmpeg statis yang hanya audio (misalnya dari johnvansickle.com, diverifikasi checksum-nya), disalin ke stage akhir;
- mengompilasi ffmpeg minimal (`--disable-everything` lalu mengaktifkan demuxer mp3/wav/ogg/matroska/mov/flac/aac, decoder yang sesuai, `libmp3lame`, dan filter `aresample`);
- berbagi base image dengan target `gpu` agar layer ffmpeg hanya diunduh sekali.

## Variabel lingkungan

| Variabel | Default | Keterangan |
|---|---|---|
| `SINORA_AI_MODE` | `mock` | `mock` atau `real` (unggahan asli dengan ffmpeg) |
| `SINORA_AI_JOBS_BACKEND` | `mock` | `mock` (fixture) atau `pipeline` (belum tersedia; layanan menolak start) |
| `AI_API_KEY` | (wajib) | Bearer server web → AI (kontrak 2.1) |
| `AI_JWT_SECRET` | (wajib) | Kunci HS256 token browser (upload, playback, live) |
| `AI_CALLBACK_SECRET` | (wajib) | Kunci HMAC callback AI → web |
| `APP_URL` | (wajib) | Origin web. Satu-satunya origin CORS dan `Origin` WebSocket yang diterima |
| `SINORA_AI_DATA_DIR` | `services/ai/.data` | Berkas unggahan (hanya di mesin AI, bukan volume bersama). Docker: `/var/lib/sinora-ai` |
| `SINORA_AI_CONTRACTS_DIR` | `contracts/` di repo | Sumber fixture hasil mock. Docker: `/contracts` |
| `SINORA_AI_MOCK_STAGE_SECONDS` | `3` | Jeda antartahap job mock |
| `SINORA_AI_MOCK_LIVE_INTERVAL_SECONDS` | `2` | Jeda antarpesan WebSocket live mock |
| `SINORA_AI_CALLBACK_RETRIES` | `3` | Percobaan ulang callback setelah percobaan pertama |
| `SINORA_AI_CALLBACK_BACKOFF_SECONDS` | `0.5` | Jeda awal retry callback (berlipat dua: 0,5 → 1 → 2 detik) |
| `SINORA_AI_FFMPEG_BIN` / `SINORA_AI_FFPROBE_BIN` | `ffmpeg` / `ffprobe` | Program yang dipanggil di mode real |
| `SINORA_AI_PROBE_CONCURRENCY` | `2` | ffprobe (dan pengukuran durasi) yang boleh berjalan bersamaan |
| `SINORA_AI_TRANSCODE_CONCURRENCY` | `1` | Konversi MP3 yang boleh berjalan bersamaan |
| `SINORA_AI_PROBE_TIMEOUT_SECONDS` | `60` | Batas waktu ffprobe; lewat batas → `422 audio_decode_failed` |
| `SINORA_AI_TRANSCODE_TIMEOUT_SECONDS` | `1800` | Batas waktu konversi MP3 dan pengukuran durasi dengan dekode penuh |
| `SINORA_AI_UPLOAD_STALE_HOURS` | `24` | Unggahan `receiving` tanpa aktivitas selama ini dihapus seluruhnya |
| `SINORA_AI_CLEANUP_INTERVAL_SECONDS` | `3600` | Selang tugas pembersihan (juga berjalan sekali saat layanan mulai) |

## Token uji

Di produksi, web yang menerbitkan JWT (`POST /meetings/{meeting}/ai-token`, B6.2). Untuk mencoba mock tanpa web:

```bash
uv run python -m sinora_ai.devtoken upload   01J8Z6Q4X1ABCDEF1234567890   # scope upload, 15 menit
uv run python -m sinora_ai.devtoken playback 01J8Z6Q4X1ABCDEF1234567890
uv run python -m sinora_ai.devtoken live     01J8Z6Q4X1ABCDEF1234567890 --ttl 60
```

Klaimnya `{sub: meeting_id, scope, iat, exp}` (HS256, kunci `AI_JWT_SECRET`), sama dengan `contracts/schemas/ai_token_claims.schema.json`. Padanan PHP di web: `JWT::encode([...], $secret, 'HS256')` dari `firebase/php-jwt`.

## Alur lengkap dengan curl

Jalankan dari `services/ai` dengan `AI_API_KEY` dan `AI_JWT_SECRET` yang sama dengan server.

```bash
AI=http://localhost:8100
MEETING=01J8Z6Q4X1ABCDEF1234567890
FILE=/path/ke/rekaman.wav
UPLOAD_TOKEN=$(uv run python -m sinora_ai.devtoken upload $MEETING)
PLAY_TOKEN=$(uv run python -m sinora_ai.devtoken playback $MEETING)

# 1. Mulai unggahan (browser, JWT upload)
UPLOAD_ID=$(curl -s -X POST $AI/v1/uploads \
  -H "Authorization: Bearer $UPLOAD_TOKEN" -H 'Content-Type: application/json' \
  -d "{\"meeting_id\":\"$MEETING\",\"filename\":\"rekaman.wav\",\"mime\":\"audio/wav\",\"size_bytes\":$(stat -c%s "$FILE")}" \
  | python3 -c 'import sys,json; print(json.load(sys.stdin)["upload_id"])')

# 2. Kirim bagian 8 MiB berurutan mulai 1 (PUT idempoten, aman diulang)
split -b 8388608 -d -a 3 "$FILE" /tmp/sinora-part-
n=0
for part in /tmp/sinora-part-*; do
  n=$((n+1))
  curl -s -o /dev/null -w "bagian $n: %{http_code}\n" -X PUT $AI/v1/uploads/$UPLOAD_ID/parts/$n \
    -H "Authorization: Bearer $UPLOAD_TOKEN" -H 'Content-Type: application/octet-stream' \
    --data-binary @"$part"
done
rm -f /tmp/sinora-part-*

# 3. (Setelah token kedaluwarsa atau putus) lihat bagian yang sudah diterima, kirim sisanya saja
curl -s $AI/v1/uploads/$UPLOAD_ID -H "Authorization: Bearer $UPLOAD_TOKEN"

# 4. Selesaikan → status ready, duration_ms, sha256
curl -s -X POST $AI/v1/uploads/$UPLOAD_ID/complete \
  -H "Authorization: Bearer $UPLOAD_TOKEN" -H 'Content-Type: application/json' \
  -d "{\"total_parts\":$n}"

# 5. Putar dengan Range (elemen <audio> memakai ?token=)
curl -s -o /dev/null -w '%{http_code} %header{content-range}\n' -H 'Range: bytes=0-1023' \
  "$AI/v1/uploads/$UPLOAD_ID/playback?token=$PLAY_TOKEN"

# 6. Buat job (server web, AI_API_KEY). Idempotency-Key: kirim ulang aman, tidak membuat job baru
JOB_ID=$(curl -s -X POST $AI/v1/jobs \
  -H "Authorization: Bearer $AI_API_KEY" -H 'Content-Type: application/json' \
  -H "Idempotency-Key: rapat-$MEETING-1" \
  -d "{\"meeting_id\":\"$MEETING\",\"upload_id\":\"$UPLOAD_ID\",\"language\":\"id\",
       \"meeting\":{\"title\":\"Rapat Uji\",\"date\":\"2026-09-26\",\"agenda\":null,
                   \"participants\":null,\"participants_summary\":null},
       \"glossary\":[],\"options\":{},
       \"callback_url\":\"http://localhost:8000/api/internal/ai/callback\"}" \
  | python3 -c 'import sys,json; print(json.load(sys.stdin)["job_id"])')

# 7. Status (polling cadangan callback); ulangi sampai status succeeded (±24 detik dengan default 3 detik per tahap)
curl -s $AI/v1/jobs/$JOB_ID -H "Authorization: Bearer $AI_API_KEY"

# 8. Hasil AiResult 2.0, dan pemutar per job untuk editor (cap waktu segmen mengacu ke audio ini)
curl -s -o /dev/null -w '%{http_code} %header{content-range}\n' -H 'Range: bytes=0-1023' \
  "$AI/v1/jobs/$JOB_ID/playback?token=$PLAY_TOKEN"
curl -s $AI/v1/jobs/$JOB_ID/result -H "Authorization: Bearer $AI_API_KEY"

# 9. Retensi: hapus audio (hasil teks tetap)
curl -s -o /dev/null -w '%{http_code}\n' -X DELETE $AI/v1/uploads/$UPLOAD_ID \
  -H "Authorization: Bearer $AI_API_KEY"
```

**Menguji kegagalan dan retry:** buat job dengan judul rapat berawalan `[fail]`, misalnya `"title":"[fail] Rapat Uji"`. Percobaan pertama gagal di tahap `extract` dengan `LLM_UNAVAILABLE` dan mengirim callback `job.failed`. `POST /v1/jobs/$JOB_ID/retry` melanjutkan dari `extract` sampai `succeeded`.

**Callback (kontrak 2.1):** setiap pergantian tahap mengirim `job.progress`, lalu `job.succeeded` atau `job.failed`, ke `callback_url` dengan header:

- `X-Sinora-Timestamp`: detik Unix, dihitung ulang setiap percobaan;
- `X-Sinora-Signature`: `sha256=<HMAC-SHA256(timestamp + "." + body_mentah, AI_CALLBACK_SECRET)>`.

Verifikasi di web (tolak bila selisih waktu lebih dari 5 menit):

```php
$ts = $request->header('X-Sinora-Timestamp');
$expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$request->getContent(), config('sinora.ai_callback_secret'));
abort_unless(ctype_digit((string) $ts) && abs(time() - (int) $ts) <= 300
    && hash_equals($expected, (string) $request->header('X-Sinora-Signature')), 401);
```

Vektor uji: `contracts/fixtures/ai_callback_signed.example.json`. Setiap status membawa `seq` (naik per job, termasuk lintas retry) dan `updated_at`; abaikan status dengan `seq` lebih kecil atau sama dengan yang terakhir diproses. Callback dikirim berurutan oleh antrean per job. Jika web tidak menjawab, job tetap berjalan, dan web memakai polling status sebagai cadangan.

**Beberapa unggahan per job:** kirim `upload_ids: [...]` berurutan sebagai pengganti `upload_id`. Total durasi paling lama 4 jam. Pemutar editor memakai `GET /v1/jobs/{job_id}/playback?token=<JWT playback>` (mode real: MP3 gabungan hasil dekode; mode mock: berkas asli unggahan pertama).

### Mode real dengan audio contoh

Jalankan server dengan `SINORA_AI_MODE=real`, lalu pakai alur di atas dengan berkas contoh rapat publik:

```bash
FILE=../../contracts/fixtures/sample_meeting_30s.wav   # 32,97 detik, 1,06 MB → 1 bagian
# langkah 1 sampai 4 sama; complete mengembalikan duration_ms ≈ 32974 dan playback_ready false
curl -s $AI/v1/uploads/$UPLOAD_ID -H "Authorization: Bearer $UPLOAD_TOKEN"   # ulangi sampai playback_ready true
curl -s -D - -o /tmp/playback.mp3 "$AI/v1/uploads/$UPLOAD_ID/playback?token=$PLAY_TOKEN" | grep -i -E 'content-type|etag|last-modified'
ffprobe -v error -show_entries stream=codec_name,channels,bit_rate -of csv=p=0 /tmp/playback.mp3   # mp3,1,64000
```

Sebelum konversi selesai, playback menjawab `409 playback_not_ready`. Pemutar web sebaiknya memeriksa `playback_ready` di `GET /v1/uploads/{id}` sebelum memasang `<audio src>`.

**WebSocket live:** `ws://localhost:8100/v1/live?token=<JWT live>` dengan header `Origin` sama dengan `APP_URL`. Server mengirim `ready`, lalu `partial`/`final` dari naskah tetap. Frame biner diabaikan. `{"type":"stop"}` menutup koneksi (kode 1000).

## Perilaku unggahan: mock vs real

Sisi kontrak (endpoint, status, kode galat, skema respons) sama untuk kedua mode.

| Hal | Mock | Real |
|---|---|---|
| Penyimpanan | `SINORA_AI_DATA_DIR/uploads/{upload_id}/`: `meta.json` (ditulis atomik), `parts/`, `original.bin`, `playback.mp3` (real). Status unggahan **tahan restart** di kedua mode; status job masih di memori | sama |
| `complete` | Gabung bagian 1..`total_parts`, sha256. `409 parts_missing`, `422 part_out_of_range`, `422 size_mismatch` bila `size_bytes` tidak cocok (unggahan tetap `receiving`) | sama, lalu ffprobe |
| `duration_ms` | Header WAV, selain itu nilai tetap **1.020.000 ms** | ffprobe. Bila header tanpa durasi (WebM dari MediaRecorder), durasi diukur dengan dekode penuh |
| Format ditolak | Tidak diperiksa | `422 audio_decode_failed`, status `failed`: tidak dapat dibaca, tanpa stream audio, container di luar mp3/wav/ogg/webm/mp4/m4a/3gp/flac/aac, atau ffprobe melewati batas waktu |
| Lebih dari 4 jam | `422 audio_too_long` (dari header WAV) | `422 audio_too_long` (dari ffprobe) |
| Playback | **Penyimpangan:** berkas asli dengan `Content-Type` sesuai `mime`; `playback_ready` langsung `true` | MP3 64 kbps mono, dibuat di latar. `playback_ready: false` selama konversi (`409 playback_not_ready`), lalu `true`. Konversi yang terputus karena restart dilanjutkan otomatis |
| Konversi gagal | - | Unggahan tetap `ready` (tetap bisa diproses job), `playback_ready: false`, `error: {code: internal, message: "Konversi audio pemutar gagal."}`, playback `409 playback_not_ready`. Layanan tidak crash; tidak dicoba ulang otomatis |
| Header playback | `Accept-Ranges`, Range satu rentang (200/206/416), `ETag` (sha256 berkas), `Last-Modified`, `If-None-Match` → 304, `If-Range` | sama |
| `DELETE` | Idempoten (204). Semua berkas dihapus (termasuk `playback.mp3`), `meta.json` disimpan sebagai tanda. `GET` tetap 200 dengan `status: deleted`, `received_parts: []`, `received_bytes: 0`, `duration_ms` dan `sha256` tetap. PUT, complete, dan playback: `409 upload_deleted`. **Selama dipakai job `queued`/`running`: `409 upload_in_use`** | sama; konversi yang sedang berjalan dan pemutar gabungan job yang memuat unggahan itu ikut dibuang |
| Unggahan basi | Unggahan `receiving` tanpa aktivitas lebih dari `SINORA_AI_UPLOAD_STALE_HOURS` dihapus seluruhnya → `404 upload_not_found` | sama |
| Batas ukuran | Bagian ≤ 8 MiB (`413 part_too_large`); total ≤ 2 GiB saat create dan saat PUT (`413 payload_too_large`, juga untuk rekaman dengan `size_bytes: null`) | sama |
| Keamanan path | Path hanya dari `upload_id` tervalidasi (`^upl_[A-Za-z0-9]{1,64}$`) dan selalu di dalam `SINORA_AI_DATA_DIR`; `filename` klien hanya label. ffmpeg dipanggil tanpa shell dengan argumen list | sama |

## Perilaku job dan live

| Hal | Perilaku |
|---|---|
| Job | `queued` dengan `stage: normalize`, lalu berpindah tahap sesuai kontrak (`normalize` → … → `compose` → `validate` → `done`) setiap `SINORA_AI_MOCK_STAGE_SECONDS`. `progress` = indeks tahap / 8 |
| Hasil | `contracts/fixtures/ai_result.example.json` dengan `job_id` dan `meeting_id` diganti. Di **mode real**, `warnings` ditambah `"Hasil contoh: pipeline asli belum tersedia"`. **Segmen, cap waktu, dan `audio.duration_ms` pada hasil contoh tidak sesuai dengan audio yang diunggah, jadi pemutaran grounding (lompat ke bukti) belum akurat** sampai pipeline asli tersedia |
| JWT | Wajib HS256 dengan `sub` dan `exp`. `401 token_expired` jika kedaluwarsa, `401 token_invalid` jika rusak atau masa berlaku lebih dari 15 menit (`exp - iat`, atau `exp - now` + toleransi 30 detik bila tanpa `iat`), `403 token_scope` jika scope salah, `403 forbidden_meeting` jika `sub` bukan rapat pemilik unggahan |
| Live | `Origin` selain `APP_URL` (atau tanpa `Origin`) ditolak saat handshake (HTTP 403). Token tidak valid: koneksi diterima, server mengirim `{"type":"error","code":"token_expired"|"token_scope"|"token_invalid",...}`, lalu menutup dengan kode 1008 |
| Galat | Semua galat HTTP berbentuk `{"error":{"code","message"}}`, termasuk validasi isian (`validation_error`) dan rute tak dikenal (`not_found`) |

## Pengembangan

```bash
uv run ruff check . && uv run ruff format --check . && uv run mypy sinora_ai && uv run pytest -m "not gpu"
```

- mypy strict untuk seluruh paket `sinora_ai`.
- Tes memvalidasi setiap respons JSON terhadap skema di `contracts/schemas` (jsonschema, draft 2020-12) dan bentuk galat terhadap OpenAPI. Kontrak tetap sumber kebenaran, dan `sinora_ai/schemas.py` hanya cerminannya.
- Tes unit memakai ffmpeg palsu (`FakeMedia` di `tests/conftest.py`), jadi tidak butuh ffmpeg.
- Tes integrasi `@pytest.mark.ffmpeg` (`tests/integration/test_ffmpeg.py`) memakai ffmpeg asli dan `contracts/fixtures/sample_meeting_30s.wav`, plus varian webm/opus (dengan dan tanpa durasi), m4a/aac, ogg/opus, dan mp3 yang dibuat saat tes. Tes ini **dilewati otomatis** jika `ffmpeg` atau `ffprobe` tidak ada, dan ikut berjalan di `pytest -m "not gpu"` jika ada. Jalankan khusus: `uv run pytest -m ffmpeg`.
- Tes GPU (M1 dan seterusnya) ditandai `@pytest.mark.gpu` dan dilewati di CI.
- Jangan meng-commit audio, model, atau `.data/`. Satu-satunya audio di repo adalah `contracts/fixtures/sample_meeting_30s.wav`; tes lain membuat audio saat berjalan.

## Struktur

```
sinora_ai/
├── config.py            # Settings dari env (nama sesuai kontrak B6.1)
├── schemas.py           # model Pydantic cerminan kontrak 2.1
├── errors.py            # ApiError → {"error":{code,message}}
├── callback.py          # HMAC-SHA256 + retry
├── devtoken.py          # JWT uji untuk pengembangan
├── api/                 # main (CORS, lifespan), auth, routes_uploads, routes_jobs, routes_live
├── uploads/             # store, meta (JSON atomik), paths, media (ffprobe/ffmpeg), processor
│                        # (mock/ffmpeg), playback (Range/ETag), cleanup, ranges
└── mock/                # jobs, fixtures, probe, live_script
```

## Catatan kontrak

Butir issue #7 yang sudah menjadi kontrak 2.1 dan diimplementasikan di sini: `size_mismatch`, `upload_in_use`, unggahan terhapus (`upload_deleted`), `seq`/`updated_at`, `upload_ids` dan pemutar per job, `Idempotency-Key`, Bearer server di `GET /v1/uploads/{id}`, retry dengan `job_id` sama, callback bertimestamp, dan tiga rahasia terpisah.

Belum diatur kontrak; perilaku sementara seperti tertulis di atas:

1. Kode penutupan WebSocket dan urutan pesan error sebelum menutup. Handshake 403 untuk `Origin` salah; untuk token salah, pesan `error` lalu kode 1008.
2. Jumlah dan jeda retry callback: 1 + 3 percobaan, jeda 0,5 → 1 → 2 detik, timeout 5 detik.
3. Konversi playback yang gagal belum punya kode sendiri. Real: unggahan tetap `ready`, `error.code: internal`, playback `409 playback_not_ready`.
4. Format tidak didukung belum punya kode sendiri. Real memakai `422 audio_decode_failed`.
5. `ETag`, `Last-Modified`, `If-None-Match`, dan `If-Range` pada playback belum disebut di OpenAPI (CORS sudah mengeksposnya).
6. Unggahan basi yang dihapus otomatis menjawab `404 upload_not_found`.
7. `Idempotency-Key` di backend mock disimpan di memori (hilang saat restart); backend pipeline (B-M1-02) menyimpannya di disk.
