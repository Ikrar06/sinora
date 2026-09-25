# sinora-ai · layanan AI SINORA

Layanan yang menerima audio langsung dari browser, memprosesnya menjadi `AiResult` 2.0 (narasi Jalannya Rapat + rincian), dan menyediakan transkrip live. Kontrak: [`contracts/`](../../contracts/README.md) versi 2.0.0. Pemilik: Orang B. Panduan: [`docs/roles/ROLE_B_AI.md`](../../docs/roles/ROLE_B_AI.md).

Saat ini hanya **mode mock** (`SINORA_AI_MODE=mock`, R5.12) yang tersedia. Pipeline asli (GPU) menyusul mulai M1.

## Menjalankan mock

Butuh [uv](https://docs.astral.sh/uv/). Python dikelola uv (`.python-version` = 3.12). Tidak butuh GPU, torch, Redis, atau ffmpeg.

```bash
cd services/ai
uv sync
export AI_SHARED_SECRET=$(openssl rand -hex 32)   # samakan dengan AI_SHARED_SECRET di .env web
export APP_URL=http://localhost:8000              # origin web; satu-satunya origin CORS
uv run uvicorn sinora_ai.api.main:app --port 8100
```

Cek: `curl http://localhost:8100/v1/health` → `{"status":"ok","mode":"mock","device":"cpu","version":"0.1.0"}`.

### Dengan Docker

```bash
docker build -t sinora-ai:mock --target mock services/ai
docker run --rm -p 127.0.0.1:8100:8100 \
  -e AI_SHARED_SECRET -e APP_URL=http://localhost:8000 \
  -v "$PWD/contracts:/contracts:ro" \
  sinora-ai:mock
```

Image `mock` berbasis `python:3.12-slim` + uv, tanpa torch/CUDA (sekitar 240 MB). Container berjalan sebagai user non-root `sinora` (uid 10001) di port 8100 dengan `HEALTHCHECK` ke `/v1/health`. Fixture kontrak dibaca dari `/contracts` (mount baca-saja), dan data disimpan di `/var/lib/sinora-ai`. Jika web berjalan native di host, isi `callback_url` dengan `http://host.docker.internal:8000/...`. Di Linux tambahkan `--add-host host.docker.internal:host-gateway`.

**Versi GPU menyusul di Pekan 3 (R2).** Versi itu memakai target/stage terpisah (`gpu`) di `Dockerfile` yang sama, dengan base CUDA runtime, ffmpeg, dan model.

## Variabel lingkungan

| Variabel | Default | Keterangan |
|---|---|---|
| `SINORA_AI_MODE` | `mock` | `real` belum tersedia; layanan menolak start |
| `AI_SHARED_SECRET` | (wajib) | Bearer server web → AI, kunci JWT HS256, dan kunci HMAC callback |
| `APP_URL` | (wajib) | Origin web. Satu-satunya origin CORS dan `Origin` WebSocket yang diterima |
| `SINORA_AI_DATA_DIR` | `services/ai/.data` | Berkas unggahan (hanya di mesin AI, bukan volume bersama). Docker: `/var/lib/sinora-ai` |
| `SINORA_AI_CONTRACTS_DIR` | `contracts/` di repo | Sumber fixture hasil mock. Docker: `/contracts` |
| `SINORA_AI_MOCK_STAGE_SECONDS` | `3` | Jeda antartahap job mock |
| `SINORA_AI_MOCK_LIVE_INTERVAL_SECONDS` | `2` | Jeda antarpesan WebSocket live mock |
| `SINORA_AI_CALLBACK_RETRIES` | `3` | Percobaan ulang callback setelah percobaan pertama |
| `SINORA_AI_CALLBACK_BACKOFF_SECONDS` | `0.5` | Jeda awal retry callback (berlipat dua: 0,5 → 1 → 2 detik) |

## Token uji

Di produksi, web yang menerbitkan JWT (`POST /meetings/{meeting}/ai-token`, B6.2). Untuk mencoba mock tanpa web:

```bash
uv run python -m sinora_ai.devtoken upload   01J8Z6Q4X1ABCDEF1234567890   # scope upload, 15 menit
uv run python -m sinora_ai.devtoken playback 01J8Z6Q4X1ABCDEF1234567890
uv run python -m sinora_ai.devtoken live     01J8Z6Q4X1ABCDEF1234567890 --ttl 60
```

Klaimnya `{sub: meeting_id, scope, iat, exp}` (HS256, kunci `AI_SHARED_SECRET`), sama dengan `contracts/schemas/ai_token_claims.schema.json`. Padanan PHP di web: `JWT::encode([...], $secret, 'HS256')` dari `firebase/php-jwt`.

## Alur lengkap dengan curl

Jalankan dari `services/ai` dengan `AI_SHARED_SECRET` yang sama dengan server.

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

# 6. Buat job (server web, AI_SHARED_SECRET)
JOB_ID=$(curl -s -X POST $AI/v1/jobs \
  -H "Authorization: Bearer $AI_SHARED_SECRET" -H 'Content-Type: application/json' \
  -d "{\"meeting_id\":\"$MEETING\",\"upload_id\":\"$UPLOAD_ID\",\"language\":\"id\",
       \"meeting\":{\"title\":\"Rapat Uji\",\"date\":\"2026-09-26\",\"agenda\":null,
                   \"participants\":null,\"participants_summary\":null},
       \"glossary\":[],\"options\":{},
       \"callback_url\":\"http://localhost:8000/api/internal/ai/callback\"}" \
  | python3 -c 'import sys,json; print(json.load(sys.stdin)["job_id"])')

# 7. Status (polling cadangan callback); ulangi sampai status succeeded (±24 detik dengan default 3 detik per tahap)
curl -s $AI/v1/jobs/$JOB_ID -H "Authorization: Bearer $AI_SHARED_SECRET"

# 8. Hasil AiResult 2.0
curl -s $AI/v1/jobs/$JOB_ID/result -H "Authorization: Bearer $AI_SHARED_SECRET"

# 9. Retensi: hapus audio (hasil teks tetap)
curl -s -o /dev/null -w '%{http_code}\n' -X DELETE $AI/v1/uploads/$UPLOAD_ID \
  -H "Authorization: Bearer $AI_SHARED_SECRET"
```

**Menguji kegagalan dan retry:** buat job dengan judul rapat berawalan `[fail]`, misalnya `"title":"[fail] Rapat Uji"`. Percobaan pertama gagal di tahap `extract` dengan `LLM_UNAVAILABLE` dan mengirim callback `job.failed`. `POST /v1/jobs/$JOB_ID/retry` melanjutkan dari `extract` sampai `succeeded`.

**Callback:** setiap pergantian tahap mengirim `job.progress`, lalu `job.succeeded` atau `job.failed`, ke `callback_url` dengan header `X-Sinora-Signature: sha256=<HMAC-SHA256(body, AI_SHARED_SECRET)>`. Verifikasi di web dengan `hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $header)`. Callback dikirim berurutan oleh antrean per job. Jika web tidak menjawab, job tetap berjalan, dan web memakai polling status sebagai cadangan.

**WebSocket live:** `ws://localhost:8100/v1/live?token=<JWT live>` dengan header `Origin` sama dengan `APP_URL`. Server mengirim `ready`, lalu `partial`/`final` dari naskah tetap. Frame biner diabaikan. `{"type":"stop"}` menutup koneksi (kode 1000).

## Perilaku mode mock

| Hal | Perilaku |
|---|---|
| Penyimpanan | Bagian dan berkas gabungan di `SINORA_AI_DATA_DIR/uploads/{upload_id}/`; status unggahan dan job **di memori** (hilang saat restart) |
| `complete` | Gabung bagian 1..`total_parts`, sha256 dari berkas gabungan. `409 parts_missing` jika ada yang kurang, `422 part_out_of_range` jika ada bagian di atas `total_parts`, `422 validation_error` jika `size_bytes` tidak sama dengan byte diterima |
| `duration_ms` | Dari header WAV bila berkas WAV. Selain itu nilai tetap **1.020.000 ms** (sama dengan fixture `ai_result`). Tidak memanggil ffprobe. WAV lebih dari 4 jam ditolak `422 audio_too_long` |
| Playback | **Penyimpangan dari kontrak:** mengembalikan berkas asli yang diunggah dengan `Content-Type` sesuai `mime` unggahan, bukan MP3 64 kbps. `playback_ready` langsung `true` setelah complete. Range satu rentang (200/206/416) |
| `DELETE` | Idempoten (204). Unggahan menjadi `deleted`; `GET` tetap 200 dengan `status: deleted`. **DELETE saat job berjalan diizinkan** dan job tetap selesai karena hasilnya dari fixture |
| Job | `queued` dengan `stage: normalize`, lalu berpindah tahap sesuai kontrak (`normalize` → … → `compose` → `validate` → `done`) setiap `SINORA_AI_MOCK_STAGE_SECONDS`. `progress` = indeks tahap / 8 |
| Hasil | `contracts/fixtures/ai_result.example.json` dengan `job_id` dan `meeting_id` diganti; isi lain (termasuk `audio.duration_ms`) tetap dari fixture |
| JWT | Wajib HS256 dengan `sub` dan `exp`. `401 token_expired` jika kedaluwarsa, `401 token_invalid` jika rusak atau masa berlaku lebih dari 15 menit (`exp - iat`, atau `exp - now` + toleransi 30 detik bila tanpa `iat`), `403 token_scope` jika scope salah, `403 forbidden_meeting` jika `sub` bukan rapat pemilik unggahan |
| Live | `Origin` selain `APP_URL` (atau tanpa `Origin`) ditolak saat handshake (HTTP 403). Token tidak valid: koneksi diterima, server mengirim `{"type":"error","code":"token_expired"|"token_scope"|"token_invalid",...}`, lalu menutup dengan kode 1008 |
| Galat | Semua galat HTTP berbentuk `{"error":{"code","message"}}`, termasuk validasi isian (`validation_error`) dan rute tak dikenal (`not_found`) |

## Pengembangan

```bash
uv run ruff check . && uv run ruff format --check . && uv run mypy sinora_ai && uv run pytest -m "not gpu"
```

- mypy strict untuk seluruh paket `sinora_ai`.
- Tes memvalidasi setiap respons JSON terhadap skema di `contracts/schemas` (jsonschema, draft 2020-12) dan bentuk galat terhadap OpenAPI. Kontrak tetap sumber kebenaran, dan `sinora_ai/schemas.py` hanya cerminannya.
- Tes GPU (M1 dan seterusnya) ditandai `@pytest.mark.gpu` dan dilewati di CI.
- Jangan meng-commit audio, model, atau `.data/`. Tes membuat WAV sintetis saat berjalan.

## Struktur

```
sinora_ai/
├── config.py            # Settings dari env (nama sesuai kontrak B6.1)
├── schemas.py           # model Pydantic cerminan kontrak 2.0
├── errors.py            # ApiError → {"error":{code,message}}
├── callback.py          # HMAC-SHA256 + retry
├── devtoken.py          # JWT uji untuk pengembangan
├── api/                 # main (CORS, lifespan), auth, routes_uploads, routes_jobs, routes_live
├── uploads/             # store (bagian atomik, gabung, sha256), ranges
└── mock/                # jobs, fixtures, probe, live_script
```

## Catatan kontrak (kandidat 2.1)

Hal yang belum diatur kontrak 2.0 dan untuk sementara diputuskan di mock seperti tertulis di atas. Semuanya dicatat di issue "Kontrak 2.1: catatan dari implementasi mock".

1. Kode galat untuk `size_bytes` yang tidak sama dengan byte diterima saat `complete`. Mock memakai `422 validation_error`; usulan: `size_mismatch`.
2. Kode penutupan WebSocket dan urutan pesan error sebelum menutup. Mock: handshake 403 untuk `Origin` salah; untuk token salah, pesan `error` lalu kode 1008.
3. `DELETE /v1/uploads/{id}` saat job berjalan. Mock mengizinkannya dan job tetap selesai. Mode asli perlu keputusan: tolak `409`, atau tunda penghapusan sampai job selesai.
4. `GET /v1/uploads/{id}` untuk unggahan yang sudah dihapus. Mock menjawab 200 dengan `status: deleted`.
5. Jumlah dan jeda retry callback. Mock: 1 + 3 percobaan, jeda 0,5 → 1 → 2 detik, timeout 5 detik.
