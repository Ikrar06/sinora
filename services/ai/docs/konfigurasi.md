# Konfigurasi

Ada dua jenis konfigurasi:

- **Lingkungan** (`Settings`, variabel env): mode, rahasia, alamat, direktori, dan mesin nyata. Daftar lengkap ada di [`../README.md` bagian Variabel lingkungan](../README.md#variabel-lingkungan).
- **Pipeline** (`PipelineConfig`, YAML): model, ambang, prompt, dan perilaku tahap (R6, KNF-27).

## Lapisan konfigurasi pipeline

Urutan penggabungan, yang belakangan menimpa:

1. `configs/default.yaml`: default ADR-002 dan rilis (lihat CHANGELOG untuk alasan tiap nilai).
2. Berkas kandidat: `SINORA_AI_PIPELINE_CONFIG=configs/candidates/<nama>.yaml`, atau `--config` di CLI.
3. Timpaan per kunci: `SINORA_AI_CFG__<bagian>__<kunci>=<nilai YAML>`, misalnya `SINORA_AI_CFG__llm__model=gemma4:12b`.

Kunci yang salah ketik ditolak saat start (`extra="forbid"`). Ubah kandidat atau env, lalu restart API dan worker.

## Variabel lingkungan yang paling sering diubah

| Variabel | Nilai umum di PC GPU | Keterangan |
|---|---|---|
| `SINORA_AI_MODE` | `real` | `mock` hanya untuk pengembangan web |
| `SINORA_AI_JOBS_BACKEND` | `pipeline` | Wajib `REDIS_URL`; `mock` = hasil fixture |
| `SINORA_AI_REAL_ENGINES` | `all` | Daftar `diarization,asr,vad,embedding,llm`; sisanya stub |
| `REDIS_URL` | `redis://127.0.0.1:6390/0` | Sengaja tanpa default |
| `APP_URL` | origin web persis | Satu-satunya origin CORS/WebSocket |
| `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET` | 64 heksa acak | Sama dengan `.env` web; `deploy/install.sh` membuatnya di `~/.config/sinora-ai/ai.env` |
| `SINORA_AI_OLLAMA_URL` | `http://127.0.0.1:11434` | Di container: `http://ollama:11434` (`OLLAMA_HOST` diterima sebagai cadangan) |
| `SINORA_MODEL_DIR` | direktori cache faster-whisper | Model Hugging Face lain memakai `HF_HOME` |
| `HF_HUB_OFFLINE` | `1` | Tidak mengunduh saat berjalan |
| `SINORA_AI_PIPELINE_CONFIG` | kosong | Berkas kandidat |
| `SINORA_AI_IZINKAN_LLM_EKSTERNAL` | **kosong (instalasi Brida: jangan pernah diisi)** | `ya` mengizinkan `llm.provider: gemini`. Hanya untuk instalasi di luar Brida (ADR-006) |
| `GEMINI_API_KEY` | kosong | Kunci Gemini API, hanya bersama izin di atas |

## Kunci pipeline penting (`configs/default.yaml`)

| Bagian | Kunci | Bawaan | Catatan |
|---|---|---|---|
| `diarization` | `pipeline`, `min_speakers`, `max_speakers` | `pyannote/speaker-diarization-community-1`, `null` | `options` job menimpa jumlah pembicara |
| `chunks` | `pad_s`, `min_chunk_s`, `merge_gap_s` | 0,3 / 0,5 / 3,0 | Jeda gabung 3 detik dari uji e2e (WER 0,41 → 0,305) |
| `chunks` | `short_segments`, `short_standalone` | `drop`, `drop` | Kandidat uji: `merge` + `transcribe` (`candidates/chunks_merge.yaml`) |
| `vad` | `min_speech_ratio`, `min_rms_dbfs` | 0,2 / -45 | Gerbang sebelum ASR |
| `asr` | `engine`, `model`, `compute_type`, `batch_size` | `faster_whisper`, `large-v3-turbo`, `int8_float16`, 8 | Penantang: `candidates/asr_qwen3.yaml` |
| `asr` | `hotwords`, `hotwords_from_glossary` | `null`, `true` | Istilah glosarium (dasar + permintaan job) dikirim sebagai `hotwords` faster-whisper, maksimal 400 karakter (bawaan sejak 0.3.0, ADR-002). Kembali ke perilaku lama: `candidates/asr_tanpa_hotwords.yaml` |
| `asr` | `low_confidence_threshold` | `null` (mati) | Kontrak 2.2 (PR #55): kata di bawah ambang masuk `segments[].low_confidence` |
| `clean` | `glossary_fuzzy_threshold`, `llm` | 90, `false` | Perapian LLM mati karena memperburuk WER |
| `llm` | `provider`, `model`, `think`, `num_ctx`, `temperature` | `ollama`, `qwen3.5:9b`, `false`, 16384, 0 | Tag Ollama persis. `provider: gemini` mengirim transkrip ke Google; hanya di luar Brida (ADR-006) |
| `segment` | `window_s`, `min_topic_min`, `max_topic_min`, `opening_minutes`, `merge_threshold` | 60 / 3 / 15 / 8 / 0,85 | Tanpa agenda: pseudo-agenda, lalu TextTiling |
| `extract` | `prompt`, `window_min`, `overlap_min`, `quote_max_words` | `extract_v2`, 6, 1, 20 | Kandidat uji: `extract_v3` dengan aturan makna logat Makassar (`candidates/extract_logat.yaml`) |
| `compose` | `prompt`, `mode`, `consistency`, `consistency_model`, `map_terms` | `narrative_v2`, `per_topic`, `true`, `gemma4:12b`, `true` | `consistency: false` lebih cepat |
| `live` | `engine`, `model`, `compute_type` | `faster_whisper`, `small`, `int8` | Penantang: `candidates/live_qwen3.yaml` |
| `glossary` | daftar `term`, `variants` | 15 istilah dasar | Digabung dengan glosarium job |

## Kandidat yang tersedia (`configs/candidates/`)

| Berkas | Isi | Kapan dipakai |
|---|---|---|
| `asr_qwen3.yaml` | Qwen3-ASR-1.7B bf16 | Benchmark penantang ASR |
| `live_qwen3.yaml` | Qwen3-ASR-0.6B untuk live | Uji jeda live penantang |
| `llm_gemma4_12b.yaml` | LLM utama `gemma4:12b` | Perbandingan LLM (`sinora-ai stage extract/compose --config`) |
| `llm_gemini.yaml` | LLM eksternal Gemini API (utama dan pemeriksa) | **Hanya di luar Brida**, butuh `SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya` dan `GEMINI_API_KEY` (ADR-006) |
| `asr_tanpa_hotwords.yaml` | Glosarium tidak dikirim sebagai hotwords | Kembali ke perilaku sebelum 0.3.0 |
| `chunks_merge.yaml` | `short_segments: merge` + potongan pendek berdiri sendiri | Kandidat uji M4 |
