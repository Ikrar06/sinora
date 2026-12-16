# sinora-ai · layanan AI SINORA

Dokumentasi teknis (arsitektur, konfigurasi, mengganti model, setup WSL2 + GPU, Funnel, demo, pemecahan masalah): [`docs/`](docs/README.md).

Layanan yang menerima audio langsung dari browser, memprosesnya menjadi `AiResult` 2.0 (narasi Jalannya Rapat + rincian), dan menyediakan transkrip live. Kontrak: [`contracts/`](../../contracts/README.md) versi 2.2.0. Pemilik: Orang B. Panduan: [`docs/roles/ROLE_B_AI.md`](../../docs/roles/ROLE_B_AI.md).

Status saat ini:

| Bagian | `SINORA_AI_MODE=mock` | `SINORA_AI_MODE=real` |
|---|---|---|
| `/v1/uploads` | Tanpa ffmpeg: durasi dari header WAV, playback berkas asli | **Asli**: ffprobe, MP3 64 kbps mono di latar, status tahan restart |
| `/v1/jobs` | Mock (fixture) | `SINORA_AI_JOBS_BACKEND=mock`: fixture + peringatan di `warnings`. `SINORA_AI_JOBS_BACKEND=pipeline`: **job sungguhan** lewat Redis + worker, semua tahap dengan checkpoint. Model asli dipakai untuk mesin di `SINORA_AI_REAL_ENGINES` (`all` di image `gpu`); sisanya stub |
| `/v1/live` | Naskah tetap | Naskah tetap, atau **transkrip live nyata** (faster-whisper `small`) bila `asr` ada di `SINORA_AI_REAL_ENGINES` |

Backend `pipeline` wajib `SINORA_AI_MODE=real` dan `REDIS_URL`; lihat [Backend pipeline](#backend-pipeline-b-m1-02).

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
| `mock` | `python:3.12-slim` + venv, tanpa ffmpeg/torch | ±260 MB (terukur 258 MB) |
| `real-cpu` | `mock` + `ffmpeg` dari apt Debian 13 (`--no-install-recommends`), `SINORA_AI_MODE=real` | ±890 MB (terukur 885 MB; ffmpeg 7.1 dan dependensinya sekitar 630 MB) |
| `gpu` | `nvidia/cuda:13.0.1-base-ubuntu24.04` + Python 3.12 kelolaan uv + torch 2.14 (CUDA 13) + `nvidia-cublas-cu12` + ffmpeg; `SINORA_AI_MODE=real`, `SINORA_AI_JOBS_BACKEND=pipeline` | ±12 GB setelah diekstrak (terukur 12,1 GB; unduhan terkompresi 4,15 GB). Sebagian besar torch dan pustaka CUDA dari wheel `nvidia-*` |

Semua target berjalan sebagai user non-root `sinora` (uid 10001) di port 8100 dengan `HEALTHCHECK` ke `/v1/health`. Fixture kontrak dibaca dari `/contracts` (mount baca-saja), dan data disimpan di `/var/lib/sinora-ai`. Pasang volume di sana agar unggahan bertahan saat container dibuat ulang. Jika web berjalan native di host, isi `callback_url` dengan `http://host.docker.internal:8000/...`; di Linux tambahkan `--add-host host.docker.internal:host-gateway`.

**Usulan optimasi `gpu` (belum dikerjakan):** buang wheel CUDA yang tidak dipakai model kita (misalnya `nvidia-cufft`, `nvidia-curand`, `nvidia-cusolver`, `nvidia-cusparse`, `nvidia-nccl` bila tidak dibutuhkan pyannote/ctranslate2), bangun venv di stage terpisah lalu salin hanya `.venv` dan `/opt/python`, dan bagikan layer dasar antara `ai-api` dan `ai-worker` (keduanya memakai image yang sama).

**Target `gpu`** memakai base CUDA `-base` (tanpa pustaka runtime ganda; cudart, cuBLAS, dan cuDNN dibawa wheel torch/nvidia-*). `LD_LIBRARY_PATH` sudah diarahkan ke `nvidia/cublas/lib` untuk ctranslate2 (ADR-002). Model belum ada di image; direktori model di-mount saat tahap nyata tersedia.

```bash
docker build -t sinora-ai:gpu --target gpu services/ai
docker run --rm --gpus all sinora-ai:gpu sinora-ai doctor                  # CUDA, VRAM, ffmpeg, cuBLAS
docker run ... sinora-ai:gpu                                              # API (uvicorn)
docker run ... --gpus all sinora-ai:gpu python -m sinora_ai.worker.run     # worker
```

**Usulan optimasi ukuran `real-cpu` (belum dikerjakan):** paket ffmpeg Debian menarik banyak pustaka video dan grafis yang tidak dipakai. Ada tiga pilihan:
- memakai build ffmpeg statis yang hanya audio (misalnya dari johnvansickle.com, diverifikasi checksum-nya), disalin ke stage akhir;
- mengompilasi ffmpeg minimal (`--disable-everything` lalu mengaktifkan demuxer mp3/wav/ogg/matroska/mov/flac/aac, decoder yang sesuai, `libmp3lame`, dan filter `aresample`);
- berbagi base image dengan target `gpu` agar layer ffmpeg hanya diunduh sekali.

## Variabel lingkungan

| Variabel | Default | Keterangan |
|---|---|---|
| `SINORA_AI_MODE` | `mock` | `mock` atau `real` (unggahan asli dengan ffmpeg) |
| `SINORA_AI_JOBS_BACKEND` | `mock` | `mock` (fixture) atau `pipeline` (job sungguhan; wajib mode `real` dan `REDIS_URL`) |
| `AI_CORS_ORIGINS` | kosong | Origin web tambahan selain `APP_URL`, dipisah koma, masing-masing `skema://host[:port]` tanpa path (contoh `http://localhost:8000,https://sinora-gpu.<tailnet>.ts.net`). Dipakai CORS dan cek `Origin` WebSocket. `*` dan entri tidak valid ditolak saat start. Tanpa daftar bawaan di kode |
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
| `REDIS_URL` | (wajib untuk pipeline, **tanpa default**) | Antrean RQ, misalnya `redis://redis:6379/0` (nama mengikuti infra). Sengaja tanpa default agar tidak memakai Redis lain di `localhost:6379` |
| `SINORA_AI_QUEUE_NAME` | `sinora-ai` | Nama antrean RQ |
| `SINORA_AI_CONFIG_DIR` | `services/ai/configs` | Direktori `default.yaml` dan `candidates/`. Docker: `/app/configs` |
| `SINORA_AI_PIPELINE_CONFIG` | - | Berkas kandidat konfigurasi (digabung di atas `default.yaml`) |
| `SINORA_AI_CFG__<bagian>__<kunci>` | - | Timpaan satu kunci, misalnya `SINORA_AI_CFG__asr__model=small` (nilai dibaca sebagai YAML) |
| `SINORA_AI_STUB_STAGE_SECONDS` | `0` | Jeda buatan per tahap stub (demo dan tes) |
| `SINORA_AI_REAL_ENGINES` | kosong | Mesin nyata: `all` atau daftar dari `diarization,asr,vad,embedding,llm`; sisanya stub |
| `SINORA_AI_OLLAMA_URL` | `http://127.0.0.1:11434` | Server Ollama lokal (hanya diakses worker). `OLLAMA_HOST` diterima sebagai cadangan (tanpa skema → `http://`) |
| `SINORA_AI_LLM_TIMEOUT_SECONDS` | `600` | Batas waktu satu permintaan LLM |
| `SINORA_MODEL_DIR` | kosong | Cache model faster-whisper (unduh sekali, lalu `HF_HUB_OFFLINE=1`) |
| `SINORA_AI_LIVE_WAIT_POLL_SECONDS` | `5` | Jeda pemeriksaan penanda sesi live saat worker menunda job baru |
| `SINORA_AI_CALLBACK_DRAIN_SECONDS` | `30` | Batas tunggu worker mengirim sisa callback di akhir job |
| `SINORA_AI_WORKER_LOCK_TTL_SECONDS` | `30` | TTL kunci satu worker di Redis (diperbarui berkala) |
| `SINORA_AI_JOB_TIMEOUT_SECONDS` | `21600` | Batas waktu satu job di RQ (6 jam) |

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

## Backend pipeline (B-M1-02)

Job sungguhan: API menulis `jobs/{job_id}/job.json` dan memasukkan `job_id` ke antrean RQ; satu worker menjalankan orchestrator. Status disimpan di berkas (bukan Redis), jadi API dan worker harus berbagi `SINORA_AI_DATA_DIR`. Keduanya ada di mesin AI; tidak ada volume bersama dengan web.

```bash
cd services/ai && uv sync --extra gpu          # torch hanya perlu untuk tahap GPU nyata dan doctor
source scripts/env.sh                            # LD_LIBRARY_PATH pustaka nvidia-* (ctranslate2)
docker run --rm -d --name sinora-redis -p 127.0.0.1:6390:6379 redis:7-alpine
export REDIS_URL=redis://127.0.0.1:6390/0 SINORA_AI_MODE=real SINORA_AI_JOBS_BACKEND=pipeline
# (plus AI_API_KEY, AI_JWT_SECRET, AI_CALLBACK_SECRET, APP_URL seperti di atas)
uv run sinora-ai doctor                          # periksa CUDA, VRAM, ffmpeg, Redis, konfigurasi
uv run uvicorn sinora_ai.api.main:app --port 8100
uv run python -m sinora_ai.worker.run            # terminal lain; sama dengan: uv run sinora-ai worker
```

Alur curl di atas berlaku apa adanya: `POST /v1/jobs` → callback `job.progress` per tahap → `job.succeeded` → `GET /v1/jobs/{id}/result`. Pemutar job (`GET /v1/jobs/{id}/playback`) tersedia setelah tahap `normalize`, dari audio yang sama dengan linimasa `segments[].start_ms`.

| Tahap | Status | Modul `textproc` yang dipakai | Keluaran saat ini |
|---|---|---|---|
| `normalize` | **Nyata** | - | ffmpeg: gabung `upload_ids` berurutan lewat dekode, loudnorm, WAV PCM 16 kHz mono (`normalized.wav`), durasi dari ffprobe, dan `playback.mp3` untuk pemutar job. Unggahan tidak `ready`/terhapus: `AUDIO_NOT_FOUND`; gagal dekode: `AUDIO_DECODE_FAILED`; total > 4 jam: `AUDIO_TOO_LONG` |
| `diarize` | **Nyata** bila `diarization` dipilih, selain itu stub | `speakers.speaker_labels`, `relabel_turns`, `speaker_summaries` | pyannote `speaker-diarization-community-1` (keluaran eksklusif), `min/max_speakers` dari `options` job lalu konfigurasi, label `SPK_1..n` menurut kemunculan pertama. Tanpa giliran: `DIARIZATION_FAILED`. Stub: satu pembicara sepanjang audio |
| `transcribe` | **Nyata** bila `asr` dipilih, selain itu stub | `turns.build_chunks`, `hallucination.assess_chunk`, `speakers.renumber_segments` | Potongan per giliran (padding 0,3 s, < 0,5 s dibuang atau ditempel), gerbang energi + Silero VAD (bila `vad` dipilih), faster-whisper per potongan tanpa konteks antar-potongan, filter halusinasi, satu segmen per potongan teks ASR dengan waktu di linimasa rekaman. Bila `asr.low_confidence_threshold` diisi, kata dengan probabilitas di bawah ambang dicatat di `segments[].low_confidence` (kontrak 2.2). Tanpa teks: `STT_FAILED`. Stub: satu segmen per 30 detik |
| `clean` | **Nyata** | `clean.clean_text` (aturan + `glossary`), `facts.find_new_facts` | Aturan R5.4 dan koreksi glosarium dari `POST /v1/jobs` (ambang `clean.glossary_fuzzy_threshold`). Bila `clean.llm_polish` dan LLM nyata: perapian ejaan per 20 segmen dengan prompt `clean_v1`; hasil yang menambah angka/tanggal/nama atau mengubah terlalu banyak ditolak per segmen. Galat LLM hanya menjadi peringatan |
| `segment` | **Nyata** | `topics` (agenda, TextTiling, batas panjang, dibahas ulang) | Jendela 60 detik di-embed (BGE-M3 bila `embedding` dipilih, selain itu kemiripan kata kunci tanpa model). Dengan agenda: batas saat butir dominan berganti, judul = butir, `source: agenda`. Tanpa agenda: LLM mencari topik yang disebut pimpinan di 8 menit pertama (`topics_v1`), selain itu TextTiling; judul dari LLM (`topic_titles_v1`, ≤ 8 kata) atau kata kunci, `source: detected`. Topik 3 sampai 15 menit. Tanpa agenda, topik bersebelahan yang mirip (≥ `segment.merge_threshold`) atau berjudul sama digabung selama ≤ 15 menit; topik yang dibahas ulang di tempat lain diberi akhiran "(lanjutan)" dalam batas 8 kata. Pembahasan panjang yang dipecah karena melewati 15 menit diberi judul per potongan sesuai fokusnya (`topic_subtitles_v2`; dengan agenda "<butir agenda>: <fokus>"); tanpa LLM atau bila gagal, potongan berikutnya diberi "(lanjutan)". Butir pseudo-agenda kembar dihitung sekali |
| `extract` | **Nyata** bila `llm` dipilih, selain itu stub | `windows`, `evidence.locate_quote`, `dates.guard_item_fields`, `merge` | Jendela 6 menit (tumpang 1 menit) ke LLM dengan prompt `extract_v1` dan skema JSON. Kutipan diganti potongan persis dari segmen (≤ 20 kata); kutipan yang tidak ditemukan dipertahankan agar `validate` menandainya. `assignee`/`due_date` yang tidak diucapkan dikosongkan dengan peringatan. Deduplikasi antarjendela, `topic_id`, id `I1..In`. Keluaran tidak valid: jendela dilewati dengan peringatan; Ollama mati: `LLM_UNAVAILABLE`. Stub: satu butir berbukti segmen 1 |
| `compose` | **Nyata** bila `llm` dipilih, selain itu stub | `narrative`, `facts.find_new_facts`, `evidence.locate_quote` | Rincian ditulis ulang ke bahasa baku (`items_v1`; ditolak per butir bila menambah fakta). Narasi per topik (`narrative_v1`; `single_pass` hanya untuk rapat pendek), kutipan diganti potongan persis, paragraf "Rapat dibuka/ditutup" dibuang bila tidak terekam, fakta baru ditulis ulang sekali (`rewrite_v1`) lalu dibiarkan untuk ditandai `validate`. Topik yang keluarannya tidak valid diganti paragraf dari rinciannya. Stub: satu paragraf per ±5 menit |
| `validate` | **Semi-nyata** | `evidence.validate_block`, `narrative.check_narrative`, `find_opening`/`find_closing` | Kutipan dicek terhadap segmen, struktur narasi dicek, lalu skema `ai_result` 2.0 (`jsonschema`). Gagal: `LLM_INVALID_OUTPUT` |

Setiap tahap stub menambah `warnings: "Tahap <nama> masih stub"` dan ditandai `# STUB (B-M1-02)` di `sinora_ai/pipeline/stages.py`.

**Extra `gpu`** (`uv sync --extra gpu`, dipakai target Docker `gpu`): torch, faster-whisper, pyannote-audio, silero-vad, sentence-transformers. Instalasi tanpa extra (CI, mock) tidak memasang satu pun. Uji mesin nyata di PC GPU: `uv run pytest -m gpu` (butuh model di cache).

**Mesin nyata (`SINORA_AI_REAL_ENGINES`).** Tahap memakai mesin lewat protokol di `sinora_ai/engines/` (ASR, diarisasi, VAD, embedding, LLM); mesin yang tidak dipilih tetap stub, sehingga CI dan mode mock tidak pernah memuat model. Nilai: kosong (default, semua stub), `all`, atau daftar dipisah koma (`llm`, `embedding`, `vad`, `asr`, `diarization`). LLM memakai Ollama lokal di `SINORA_AI_OLLAMA_URL` (JSON schema, `think=false`, suhu 0; model dilepas dengan `keep_alive: 0` di akhir setiap tahap LLM). `sinora-ai doctor` menampilkan mesin nyata dan memeriksa Ollama bila `llm` dipilih.

**Regresi prompt (R9).** `tests/data/regresi/*.json` berisi 5 transkrip rapat sintetis (bukan data Brida) dengan respons LLM terekam dan hasil yang diharapkan: rapat lengkap, fakta baru, pembukaan tidak terekam, kutipan karangan, logat tanpa agenda. `uv run pytest tests/unit/test_regresi.py` berjalan di CI. Setiap mengubah prompt atau model LLM, jalankan juga dengan Ollama asli dan lampirkan ringkasannya di PR: `uv run pytest -m llm -s` (memeriksa aturan: skema, kutipan persis, pembukaan tidak dikarang, penandaan).

**Checkpoint dan retry (KF-21).** Setiap tahap menulis `jobs/{job_id}/stage_<nama>.json` (atomik). `POST /v1/jobs/{id}/retry` mempertahankan `job_id`, melewati tahap yang checkpoint-nya valid, dan mengulang checkpoint yang rusak. `seq` di `job.json` naik terus lintas retry. Pemicu gagal untuk uji: judul rapat berawalan `[fail:<tahap>]` (misalnya `[fail:transcribe]`) gagal di tahap itu pada percobaan pertama saja.

**Worker (R5.9).**
- Satu proses, satu job sekaligus. Kunci Redis `sinora:worker:lock` menolak worker kedua; kunci milik proses mati di host yang sama diambil alih.
- Saat start, job `running` yang tertinggal (worker mati) ditandai `failed` (`INTERNAL`) dan callback `job.failed` dikirim; web cukup memanggil retry.
- Proses job yang mati mendadak (misalnya OOM killer) juga ditandai `failed` lewat `work_horse_killed_handler`.
- VRAM dicatat sebelum dan sesudah setiap tahap (`gpu.log_vram`), dan memori dilepas setelahnya (`gpu.release`).
- Penanda sesi live (`sinora:live:active`) yang menunda job batch belum dibuat; menyusul bersama server live asli (M4).

**Retensi.** `DELETE /v1/uploads/{id}` ditolak `409 upload_in_use` selama job memakai unggahan itu. Setelah job selesai, penghapusan unggahan juga menghapus `normalized.wav` dan `playback.mp3` job terkait; checkpoint teks dan `result.json` tetap.

**CLI (R7, untuk C).** Orchestrator yang sama tanpa API, antrean, maupun callback:

```bash
uv run sinora-ai run --audio rekaman.wav --meta meta.json --out hasil.json          # AiResult penuh
uv run sinora-ai run --audio rekaman.wav --meta meta.json --out partial.json --stages normalize,diarize
# ulang satu tahap dari checkpoint (misalnya membandingkan kandidat LLM pada transkrip yang sama):
uv run sinora-ai stage extract --input hasil.json.work/jobs/<job_id>/stage_segment.json \
    --out extract.json --config configs/candidates/llm_gemma4_12b.yaml
```

`meta.json` berisi `meeting`, `glossary`, `options` (bentuk B6.2). Checkpoint ada di `<out>.work/`, sehingga menjalankan ulang melanjutkan dari tahap terakhir. `--config` memakai berkas kandidat. `stage` (semua tahap kecuali `normalize`) membaca checkpoint tahap-tahap sebelumnya, menulis ulang checkpoint tahap itu, dan menghapus checkpoint sesudahnya agar `run` berikutnya menghitung ulang; `--work-dir <DIR> [--job <id>]` bisa dipakai sebagai ganti `--input`.

**Saran nama pembicara (R5.11).** `validate` mengisi `speakers[].suggested_name` dari perkenalan diri ("nama saya ...", "saya Kepala Bidang ...", "saya dari bidang ...") atau sapaan saat mempersilakan ("silakan Pak Kabid") untuk pembicara berikutnya. Bila `meeting.participants` diisi, hanya saran yang cocok dengan peserta yang dipakai. Tidak pernah diterapkan otomatis; tanpa sidik suara.

**Benchmark ASR lokal (ADR-002).** `scripts/bench/asr_bench.py run AUDIO... --out DIR` lalu `report --out DIR` membandingkan faster-whisper turbo, Qwen3-ASR, hotwords, dan `short_segments` drop/merge (WER/CER, waktu, RTF, VRAM), lalu menerapkan aturan ganti ADR-002. `DIR` harus di luar repo. Lihat [`scripts/bench/README.md`](scripts/bench/README.md).

**Konfigurasi (R6, KNF-27).** `configs/default.yaml` berisi default ADR-002: faster-whisper `large-v3-turbo` `int8_float16` tanpa konteks antar-potongan, `short_segments: drop`, Silero VAD, pyannote `community-1`, `qwen3.5:9b` dengan `think: false` dan `num_ctx` 16384. Penantang ada di `configs/candidates/`: `asr_qwen3.yaml` (Qwen3-ASR-1.7B batch), `live_qwen3.yaml` (Qwen3-ASR-0.6B live), `llm_gemma4_12b.yaml`, `asr_tanpa_hotwords.yaml` (mematikan glosarium sebagai `hotwords` faster-whisper, yang bawaan sejak 0.3.0), dan kandidat uji M4 `chunks_merge.yaml` (`short_segments: merge` dengan potongan pendek berdiri sendiri yang disaring filter halusinasi). Qwen3-ASR butuh paket `qwen-asr` yang dipasang terpisah di PC GPU (tidak ada di extra `gpu` karena mem-pin transformers 4.57); tanpa paket itu job gagal `STT_FAILED` dan `doctor` melaporkan `paket_qwen_asr`. Kunci yang salah ketik ditolak saat start.

**Kata kurang yakin (kontrak 2.2).** `asr.low_confidence_threshold` (0 sampai 1, bawaan `null` = mati) menyalakan `word_timestamps` faster-whisper. Kata dengan probabilitas di bawah ambang masuk `segments[].low_confidence` sebagai `{start, end, score}`, yaitu rentang karakter pada `text_raw` yang disorot editor. Contoh: `SINORA_AI_CFG__asr__low_confidence_threshold=0.5`. Mesin tanpa probabilitas kata (Qwen3-ASR) tidak mengirim field ini.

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
| Live nyata | Mode real dengan `asr` nyata: frame PCM16LE 16 kHz mono → `partial` sekitar tiap `live.partial_interval_ms`, `final` setelah hening `live.final_silence_ms` atau ucapan 10 detik, `stop` mengirim `final` ucapan terbuka lalu menutup 1000. Frame tidak sah: `{"type":"error","code":"frame_invalid"}`. Mesin gagal dimuat: `STT_FAILED` lalu tutup 1011. Model dimuat sekali per proses. Selama sesi, penanda `sinora:live:active` di Redis membuat worker menunda **mulai** job baru (R5.9; dicek tiap `SINORA_AI_LIVE_WAIT_POLL_SECONDS`) |
| Galat | Semua galat HTTP berbentuk `{"error":{"code","message"}}`, termasuk validasi isian (`validation_error`) dan rute tak dikenal (`not_found`) |

## Pengembangan

```bash
uv run ruff check . && uv run ruff format --check . && uv run mypy sinora_ai && uv run pytest -m "not gpu"
```

- mypy strict untuk seluruh paket `sinora_ai`.
- Tes memvalidasi setiap respons JSON terhadap skema di `contracts/schemas` (jsonschema, draft 2020-12) dan bentuk galat terhadap OpenAPI. Kontrak tetap sumber kebenaran, dan `sinora_ai/schemas.py` hanya cerminannya.
- Tes unit memakai ffmpeg palsu (`FakeMedia` di `tests/conftest.py`), jadi tidak butuh ffmpeg.
- Tes integrasi `@pytest.mark.ffmpeg` (`tests/integration/test_ffmpeg.py`) memakai ffmpeg asli dan `contracts/fixtures/sample_meeting_30s.wav`, plus varian webm/opus (dengan dan tanpa durasi), m4a/aac, ogg/opus, dan mp3 yang dibuat saat tes. Tes ini **dilewati otomatis** jika `ffmpeg` atau `ffprobe` tidak ada, dan ikut berjalan di `pytest -m "not gpu"` jika ada. Jalankan khusus: `uv run pytest -m ffmpeg`.
- Tes `@pytest.mark.redis` (`tests/integration/test_redis.py`): API + RQ + worker subprocess + ffmpeg asli, termasuk worker kedua ditolak dan worker yang dimatikan (`SIGKILL`) di tengah job lalu retry. Butuh Redis di `SINORA_AI_TEST_REDIS_URL` (bawaan `redis://127.0.0.1:6390/15`, database ini dikosongkan tes); dilewati bila tidak ada:
  ```bash
  docker run --rm -d --name sinora-redis-test -p 127.0.0.1:6390:6379 redis:7-alpine
  uv run pytest -m redis
  docker stop sinora-redis-test
  ```
- Tes backend pipeline tanpa Redis (`tests/unit/test_pipeline.py`) menjalankan `worker.tasks.execute` yang sama secara inline, dengan ffmpeg palsu.
- Tes `@pytest.mark.gpu` (VRAM dan `doctor` melaporkan CUDA) butuh `uv sync --extra gpu` dan GPU; dilewati otomatis bila tidak ada.
- Jangan meng-commit audio, model, atau `.data/`. Satu-satunya audio di repo adalah `contracts/fixtures/sample_meeting_30s.wav`; tes lain membuat audio saat berjalan.

## Struktur

```
sinora_ai/
├── config.py            # Settings dari env (nama sesuai kontrak B6.1)
├── schemas.py           # model Pydantic cerminan kontrak 2.1
├── errors.py            # ApiError → {"error":{code,message}}
├── callback.py          # HMAC-SHA256 + retry
├── devtoken.py          # JWT uji untuk pengembangan
├── cli.py               # sinora-ai doctor | run | stage | worker (R7)
├── contract.py          # validasi skema kontrak saat runtime
├── gpu.py               # muat/lepas model, pencatat VRAM (torch diimpor malas)
├── jobs/                # store (job.json, checkpoint, idempotensi di disk), backend (mock/pipeline)
├── engines/             # protokol mesin (ASR, diarisasi, VAD, embedding, LLM) + factory
├── llm/                 # ollama_client (JSON schema, ulang sekali, keep_alive 0)
├── pipeline/            # config, stages, orchestrator, clean (tahap clean), prompts/ (berversi)
├── worker/              # queue (RQ), tasks (execute), run (kunci, pemulihan job yatim)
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
7. `Idempotency-Key` di backend mock disimpan di memori (hilang saat restart); backend pipeline menyimpannya di `SINORA_AI_DATA_DIR/idempotency/` (tahan restart).

## Runbook operasional (PC GPU, demo, dan gladi)

Versi model, prompt, dan konfigurasi rilis: [`CHANGELOG.md`](CHANGELOG.md).

### 1. Persiapan sekali

```bash
cd services/ai
uv sync --extra gpu
source scripts/env.sh                                   # LD_LIBRARY_PATH untuk cuBLAS (ctranslate2)
ollama pull qwen3.5:9b && ollama pull gemma4:12b         # LLM utama dan pemeriksa konsistensi
# Model Hugging Face (sekali, butuh internet dan token yang sudah menerima syarat pyannote):
HF_HUB_OFFLINE=0 uv run python -c "
from faster_whisper import WhisperModel
for m in ('large-v3-turbo', 'small'): WhisperModel(m, device='cpu', compute_type='int8')
from pyannote.audio import Pipeline; Pipeline.from_pretrained('pyannote/speaker-diarization-community-1')
from sentence_transformers import SentenceTransformer; SentenceTransformer('BAAI/bge-m3')"
SINORA_AI_REAL_ENGINES=all HF_HUB_OFFLINE=1 uv run sinora-ai doctor   # harus diakhiri "Siap."
```

`doctor` mencetak `Belum siap: ...` beserta nama pemeriksaan yang gagal: model yang belum ada di cache (`model_asr`, `model_asr_live`, `model_diarisasi`, `model_embedding`), tag Ollama (`ollama`, `ollama_pemeriksa`), CUDA, Redis, atau ffmpeg.

### 2. Menyalakan dan mematikan

**Native (PC pengembang, paling cepat untuk demo):**

```bash
docker run -d --name sinora-redis -p 127.0.0.1:6390:6379 redis:7-alpine      # sekali; berikutnya: docker start sinora-redis
export SINORA_AI_MODE=real SINORA_AI_JOBS_BACKEND=pipeline SINORA_AI_REAL_ENGINES=all HF_HUB_OFFLINE=1
export REDIS_URL=redis://127.0.0.1:6390/0 APP_URL=https://<alamat-web>
export AI_API_KEY=... AI_JWT_SECRET=... AI_CALLBACK_SECRET=...                # sama dengan .env web
source scripts/env.sh
uv run uvicorn sinora_ai.api.main:app --host 127.0.0.1 --port 8100 --proxy-headers &   # API
uv run python -m sinora_ai.worker.run &                                                 # worker (satu proses)
```

Mematikan: hentikan kedua proses (Ctrl+C atau `kill <pid>`), lalu `docker stop sinora-redis`. Job yang sedang berjalan ditandai gagal ("Worker berhenti di tengah pekerjaan") saat worker menyala lagi; web atau operator memanggil `POST /v1/jobs/{id}/retry` untuk melanjutkan dari checkpoint terakhir.

**Docker compose GPU (milik C, `infra/docker-compose.gpu.yml`):**

```bash
docker compose -f infra/docker-compose.gpu.yml --profile worker up -d --build
docker compose -f infra/docker-compose.gpu.yml --profile worker down
```

Isi `infra/.env` dengan `SINORA_AI_MODE=real`, `SINORA_AI_JOBS_BACKEND=pipeline`, dan `SINORA_AI_OLLAMA_URL=http://ollama:11434`. Target `gpu` sudah menyalakan `SINORA_AI_REAL_ENGINES=all`. Model Ollama diunduh sekali ke volume: `docker compose ... exec ollama ollama pull qwen3.5:9b` (dan `gemma4:12b`).

### 3. Log dan pemantauan

| Yang dilihat | Di mana |
|---|---|
| Permintaan API | keluaran uvicorn (native) atau `docker compose ... logs -f ai-api` |
| Tahap job, VRAM per tahap, callback | log worker: baris `VRAM sebelum/setelah <tahap>`, `callback ... gagal/menyerah` |
| Checkpoint per tahap | `$SINORA_AI_DATA_DIR/jobs/<job_id>/stage_<tahap>.json`; potongan audio yang dibuang ASR ada di `stage_transcribe.json` → `audit` |
| VRAM keseluruhan | `nvidia-smi -l 1`; model Ollama yang termuat: `curl localhost:11434/api/ps` |
| Status job | `curl -H "Authorization: Bearer $AI_API_KEY" localhost:8100/v1/jobs/<job_id>` |

### 4. Mengganti model atau konfigurasi (KNF-27)

- **Satu kunci:** `SINORA_AI_CFG__<bagian>__<kunci>=<nilai>`, misalnya `SINORA_AI_CFG__llm__model=gemma4:12b` atau `SINORA_AI_CFG__compose__consistency=false` (lebih cepat, tanpa pemeriksa).
- **Satu set:** berkas kandidat di `configs/candidates/` lalu `SINORA_AI_PIPELINE_CONFIG=configs/candidates/<nama>.yaml`.
- **Model LLM baru:** `ollama pull <tag>`, isi `llm.model` atau `compose.consistency_model`, jalankan `sinora-ai doctor`, lalu tes regresi `uv run pytest -m llm -s` sebelum dipakai.
- **Bandingkan tanpa memproses ulang audio:** `sinora-ai stage extract|compose --input <checkpoint> --config <kandidat>`.

### 5. Pemecahan masalah umum

| Gejala | Penyebab umum | Langkah |
|---|---|---|
| Job gagal `LLM_UNAVAILABLE` | Ollama mati atau URL salah (di container: `SINORA_AI_OLLAMA_URL=http://ollama:11434`) | `curl $SINORA_AI_OLLAMA_URL/api/tags`, nyalakan Ollama, lalu `POST /v1/jobs/{id}/retry` |
| Job gagal `OUT_OF_MEMORY` | Proses lain memakai GPU (misalnya aplikasi lain, atau model Ollama lain tertinggal) | `nvidia-smi`, lepas model Ollama (`curl localhost:11434/api/generate -d '{"model":"<tag>","keep_alive":0}'`), lalu retry |
| Hasil berisi teks contoh, bukan isi rapat | `SINORA_AI_REAL_ENGINES` kosong (mesin stub) | set `all`, lalu restart worker |
| `libcublas.so.12 not found` | `LD_LIBRARY_PATH` belum diatur | `source scripts/env.sh` (native); image `gpu` sudah mengaturnya |
| Model mencoba diunduh saat job | Cache kosong, dan `HF_HUB_OFFLINE=1` membuat galat | jalankan langkah 1 dengan internet, lalu `doctor` |
| Browser ditolak CORS atau WebSocket 403 | `APP_URL` tidak sama persis dengan origin web (skema, host, port) | samakan `APP_URL`, restart API |
| Web tidak menerima callback | Web tidak terjangkau dari PC GPU (callback best effort, 4 percobaan) | job tetap selesai; web memakai polling `GET /v1/jobs/{id}` sebagai cadangan |
| Job tertahan `queued` | Worker mati, atau sesi live aktif (worker menunda job batch) | cek log worker; akhiri sesi live |

### 6. Tunnel HTTPS untuk demo (ADR-003)

**Alamat tetap (disarankan):** Tailscale Funnel dengan layanan systemd; lihat [`deploy/README.md`](deploy/README.md). Quick tunnel di bawah hanya untuk uji sesaat.

```bash
cloudflared tunnel --url http://127.0.0.1:8100        # quick tunnel; mencetak https://<acak>.trycloudflare.com
curl https://<acak>.trycloudflare.com/v1/health       # cek dari luar
```

Isi `AI_PUBLIC_URL` web (untuk browser) dan `AI_SERVICE_URL` (untuk server web) dengan alamat tunnel. `APP_URL` layanan AI tetap berisi alamat web. Alamat quick tunnel berganti setiap dinyalakan, jadi untuk gladi dan Expo pakai named tunnel (akun Cloudflare pemilik repo). Hanya port 8100 yang diekspos; Redis dan Ollama tetap lokal.

### 7. Langkah demo

1. Nyalakan Redis, API, dan worker (bagian 2), lalu `sinora-ai doctor` harus "Siap.".
2. Tunnel (bagian 6) bila web di internet; cek `/v1/health` dari luar.
3. Uji cepat: unggah `contracts/fixtures/sample_meeting_30s.wav` dari web; hasil sekitar 1 menit.
4. Demo rapat panjang: pakai hasil cadangan yang sudah diproses bila waktu terbatas (rekaman 60 menit butuh sekitar 19 menit).
5. Transkrip live: buka halaman rekam di web. Worker otomatis menunda job batch selama sesi live aktif.

**Mode tanpa internet (Expo):** web dan AI berjalan di jaringan lokal yang sama, tanpa tunnel. Isi `APP_URL`, `AI_PUBLIC_URL`, dan `AI_SERVICE_URL` dengan alamat IP lokal. Semua model sudah di cache (`HF_HUB_OFFLINE=1`) dan Ollama lokal, jadi tidak ada panggilan keluar. Uji dengan mematikan Wi-Fi atau internet sebelum demo, lalu jalankan `doctor` dan satu job sampel.
