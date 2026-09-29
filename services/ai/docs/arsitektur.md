# Arsitektur layanan AI

## Posisi dalam sistem (ADR-003)

```
Peramban notulis ──JWT 15 menit──▶ layanan AI (mesin GPU, HTTPS)
      │  unggah bertahap /v1/uploads, pemutar /playback, live wss://…/v1/live
      │
      └── web Laravel (shared hosting) ──Bearer AI_API_KEY──▶ /v1/jobs, status, hasil, retry
                                        ◀──callback HMAC (AI_CALLBACK_SECRET)── worker AI
```

- Web dan AI berjalan di mesin berbeda **tanpa volume bersama**. Audio tidak pernah melewati web: peramban mengunggah langsung ke AI dan web hanya menyimpan `upload_id`.
- Tiga rahasia terpisah (kontrak 2.1): `AI_API_KEY` (server web → AI), `AI_JWT_SECRET` (token peramban), dan `AI_CALLBACK_SECRET` (callback AI → web).
- CORS dan `Origin` WebSocket hanya menerima `APP_URL`.
- Semua model berjalan lokal (KNF-01). Tidak ada panggilan ke layanan AI pihak ketiga.

## Komponen di mesin GPU

| Komponen | Proses | Fungsi |
|---|---|---|
| `ai-api` | `uvicorn sinora_ai.api.main:app` (port 8100, hanya `127.0.0.1`) | REST unggahan, job, hasil, pemutar, WebSocket live. Transkrip live nyata juga berjalan di proses ini |
| `ai-worker` | `python -m sinora_ai.worker.run` | Satu proses, satu job sekaligus (kunci Redis `sinora:worker:lock`), memegang GPU |
| Redis | container `redis:7-alpine` (`127.0.0.1:6390`) | Antrean RQ `sinora-ai`, kunci worker, penanda sesi live `sinora:live:active` |
| Ollama | `ollama.service` (`127.0.0.1:11434`) | LLM lokal, hanya diakses worker |
| Data | `SINORA_AI_DATA_DIR` | `uploads/{id}/` (bagian, berkas asli, `playback.mp3`), `jobs/{id}/` (`job.json`, `stage_<tahap>.json`, `normalized.wav`, `playback.mp3`, `result.json`), `idempotency/` |

API dan worker berbagi `SINORA_AI_DATA_DIR`, karena status job disimpan di berkas, bukan di Redis. Deploy harian di PC GPU memakai service systemd pengguna (`deploy/`); compose GPU milik C (`infra/docker-compose.gpu.yml`) adalah alternatif.

## Alur satu rapat

1. Peramban meminta token `upload` ke web, lalu `POST /v1/uploads`, `PUT .../parts/{n}` (8 MiB, idempoten), dan `POST .../complete`.
   - Mode real: ffprobe, batas 4 jam, sha256, dan MP3 pemutar dibuat di latar.
   - Bila token kedaluwarsa, klien meminta token baru lalu melanjutkan dari `received_parts`.
2. Web mengirim `POST /v1/jobs` (Bearer, `Idempotency-Key`) berisi `upload_id` atau `upload_ids[]`, meta rapat, dan glosarium. Job masuk antrean.
3. Worker menjalankan tahap berurutan. Setiap tahap menulis checkpoint dan mengirim callback `job.progress` (`seq` naik), lalu `job.succeeded` atau `job.failed`.
4. Web mengambil `GET /v1/jobs/{id}/result` (AiResult 2.x). Callback hanya best effort; web juga melakukan polling.
5. `POST /v1/jobs/{id}/retry` melanjutkan dari checkpoint valid terakhir dengan `job_id` yang sama.
6. Retensi: web memanggil `DELETE /v1/uploads/{id}`. Audio dan turunannya dihapus, sedangkan hasil teks tetap.

## Alur tahap pipeline (R5)

| Tahap | Masukan | Keluaran utama (checkpoint `stage_<tahap>.json`) | Mesin (`SINORA_AI_REAL_ENGINES`) | Galat |
|---|---|---|---|---|
| `normalize` | unggahan `ready` | `normalized.wav` 16 kHz mono (loudnorm), durasi, `playback.mp3` job | ffmpeg | `AUDIO_NOT_FOUND`, `AUDIO_DECODE_FAILED`, `AUDIO_TOO_LONG` |
| `diarize` | WAV | giliran `SPK_1..n`, `speakers[]` (waktu bicara, sampel) | `diarization`: pyannote `community-1` | `DIARIZATION_FAILED` |
| `transcribe` | giliran | `segments[]` bercap waktu, audit potongan yang dibuang | `asr` + `vad`: faster-whisper turbo (penantang Qwen3-ASR), Silero | `STT_FAILED` |
| `clean` | segmen | `text_clean` (aturan logat, glosarium; perapian LLM mati bawaan) | `llm` opsional | peringatan saja |
| `segment` | segmen, agenda | `topics[]` (agenda, pseudo-agenda LLM, atau TextTiling) | `embedding` (BGE-M3), `llm` | peringatan saja |
| `extract` | segmen, topik | `items[]` berbukti kutipan persis | `llm` (`extract_v2`) | `LLM_UNAVAILABLE` |
| `compose` | butir, topik | `narrative[]` per topik, cek fakta baru, pemeriksa konsistensi | `llm` (`narrative_v2`, pemeriksa `gemma4:12b`) | `LLM_UNAVAILABLE` |
| `validate` | semua | AiResult tervalidasi skema, penandaan bukti, saran nama pembicara | - | `LLM_INVALID_OUTPUT` |

- **Prinsip yang dipaksakan kode:** tanpa konteks antar-potongan ASR; glosarium tidak menjadi prompt ASR; kutipan bukti disalin persis; paragraf atau butir tanpa bukti valid atau dengan fakta baru ditandai (`flagged`), bukan dibuang atau dikarang; `assignee` dan `due_date` hanya bila diucapkan.
- **Mesin stub:** mesin yang tidak dipilih di `SINORA_AI_REAL_ENGINES` memakai stub dan menambah peringatan `Tahap <nama> masih stub`. CI dan mode mock tidak pernah memuat model.
- **CLI (R7):** `sinora-ai run --audio … --meta … --out …` menjalankan orchestrator yang sama tanpa API, dan `sinora-ai stage <tahap> --input <checkpoint>` mengulang satu tahap, misalnya untuk membandingkan kandidat LLM.

## Siklus GPU (R5.9, KNF-13)

- Urutan muat: pyannote → lepas → ASR → lepas → LLM Ollama (dimuat sekali untuk `segment` sampai `compose`) → lepas dengan `keep_alive: 0`. LLM juga dilepas sebelum tahap GPU lain dan saat job gagal.
- VRAM dicatat sebelum dan sesudah tiap tahap di log worker. Pada RTX 3060 12 GB puncaknya 9,8 sampai 10,2 GB untuk rekaman 60 menit, dan rapat DPR 59,7 menit selesai dalam 19,1 menit (CHANGELOG 0.2.0).
- Selama ada sesi live nyata, penanda `sinora:live:active` membuat worker menunda **mulai** job baru.
