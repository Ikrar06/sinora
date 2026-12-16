# Mengganti model (KNF-27, ADR-002)

Semua model dipilih lewat konfigurasi (lihat [konfigurasi](konfigurasi.md)); kode tahap tidak perlu diubah. Setiap mesin berada di balik protokol di `sinora_ai/engines/base.py` dan dimuat lewat `engines/factory.py` dengan impor malas.

| Komponen | Protokol | Implementasi | Kunci |
|---|---|---|---|
| ASR batch | `AsrEngine` | `faster_whisper_engine.FasterWhisperEngine`, `qwen3_asr_engine.Qwen3AsrEngine` | `asr.engine`, `asr.model`, `asr.compute_type`, `asr.batch_size` |
| ASR live | `StreamingAsr` | `live.engine.FasterWhisperStreaming`, `qwen3_asr_engine.Qwen3AsrStreaming` | `live.engine`, `live.model`, `live.compute_type` |
| Diarisasi | `Diarizer` | `pyannote_diarizer.PyannoteDiarizer` | `diarization.pipeline` |
| VAD | `SpeechProbe` | `silero_probe.SileroProbe` | `vad.*` |
| Embedding | `Embedder` | `st_embedder` (BGE-M3), cadangan `bow_embedder` tanpa model | `embedding.model`, `embedding.device` |
| LLM | `LlmClient` | `llm.ollama_client.OllamaClient` | `llm.model`, `compose.consistency_model` |

## Langkah umum

1. Unduh model sekali dengan internet: tag Ollama (`ollama pull <tag>`) atau repo Hugging Face (lihat [setup](setup-wsl2-gpu.md#5-model)).
2. Tulis berkas kandidat di `configs/candidates/<nama>.yaml` yang hanya berisi kunci yang berubah, atau timpa satu kunci lewat `SINORA_AI_CFG__<bagian>__<kunci>`.
3. Jalankan `SINORA_AI_PIPELINE_CONFIG=configs/candidates/<nama>.yaml SINORA_AI_REAL_ENGINES=all HF_HUB_OFFLINE=1 uv run sinora-ai doctor`. Hasilnya harus diakhiri "Siap."; pemeriksaan `model_asr`, `model_asr_live`, `model_diarisasi`, `model_embedding`, `ollama`, `ollama_pemeriksa`, dan `paket_qwen_asr` menunjukkan apa yang kurang.
4. Ukur sebelum dipakai:
   - **ASR:** skrip [`scripts/bench`](../scripts/bench/README.md), lalu terapkan aturan ganti ADR-002;
   - **LLM:** tes regresi `uv run pytest -m llm -s`, lalu bandingkan tanpa memproses ulang audio: `sinora-ai stage extract|compose --input <checkpoint> --config <kandidat>`.
5. Bila kandidat menang, ubah `configs/default.yaml` lewat PR yang memuat angka pengukuran (tanpa kutipan isi rapat) dan catat versi model/tag di `CHANGELOG.md`.

## LLM eksternal Gemini (ADR-006, hanya di luar Brida)

`llm.provider: gemini` mengirim **teks** transkrip ke Gemini API untuk tahap `segment` (judul topik), `extract`, `compose`, dan pemeriksa konsistensi. Audio, ASR, diarisasi, dan embedding tetap lokal. Opsi ini mati secara bawaan dan **tidak boleh dipakai untuk rapat Brida**.

1. Di `~/.config/sinora-ai/ai.env` instalasi di luar Brida, isi `SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya` dan `GEMINI_API_KEY=<kunci>`.
2. Pilih kandidat dengan `SINORA_AI_PIPELINE_CONFIG=configs/candidates/llm_gemini.yaml`. Sesuaikan `llm.model` dan `compose.consistency_model` dengan nama model Gemini yang tersedia. Pemeriksa harus model Gemini juga; tag Ollama ditolak.
3. `sinora-ai doctor` menampilkan `llm_lokal` dengan peringatan "transkrip dikirim ke layanan di luar perangkat". Tanpa izin atau kunci, pemeriksaan ini GAGAL dan worker menolak start.
4. Ukur dulu dengan T8 (`sinora-ai stage extract|compose --config configs/candidates/llm_gemini.yaml`) pada rekaman yang boleh dikirim keluar, misalnya rekaman publik.

`AiResult.models.llm` menjadi `gemini/<model>`, sehingga setiap hasil menunjukkan penyedia yang dipakai.

## Aturan ganti ASR (ADR-002)

Penantang menggantikan default hanya bila **WER ≥ 10% relatif lebih rendah** dan **waktu proses ≤ 1,5 kali** default, diukur pada split dev C (bukan satu rekaman). `scripts/bench/asr_bench.py report` menghitung dan menuliskan putusannya; keputusan final dibuat bersama C.

## Penantang Qwen3-ASR

- **Batch:** `configs/candidates/asr_qwen3.yaml` (`Qwen/Qwen3-ASR-1.7B`, bf16).
- **Live:** `configs/candidates/live_qwen3.yaml` (`Qwen/Qwen3-ASR-0.6B`).
- **Perilaku:** bahasa dipaksa Indonesia, tanpa konteks, dan tanpa cap waktu per kata (satu potongan teks per potongan audio). Karena tanpa probabilitas kata, mesin ini juga tidak mengirim `low_confidence`.
- **Pemasangan:** paket `qwen-asr` 0.0.6 **tidak** ada di extra `gpu`, karena mem-pin `transformers==4.57.6` sedangkan venv layanan memakai transformers 5.x (pyannote, sentence-transformers). Pilih salah satu:
  1. **Coba di venv layanan tanpa mengubah lock** (cepat, perlu diuji):
     ```bash
     cd services/ai
     uv pip install --no-deps qwen-asr==0.0.6
     uv pip install nagisa==0.2.11 soynlp==0.0.493 qwen-omni-utils librosa soundfile sox
     uv run pytest -m gpu -k qwen -s
     ```
     Bila impor atau tes gagal karena versi transformers, kembalikan dengan `uv sync --extra gpu` (menghapus paket di luar lock) dan pakai pilihan 2.
  2. **Venv terpisah khusus benchmark:**
     ```bash
     uv venv ~/sinora-lab/venv-qwen --python 3.12
     VIRTUAL_ENV=~/sinora-lab/venv-qwen uv pip install -e services/ai qwen-asr==0.0.6 torch numpy nvidia-ml-py
     ~/sinora-lab/venv-qwen/bin/python services/ai/scripts/bench/asr_bench.py run ... --variants qwen --out <DIR>
     ```
     Hasilnya digabung dengan varian faster-whisper dari venv layanan di `--out` yang sama.
- **Tanpa paket:** job dengan `asr.engine: qwen3_asr` gagal `STT_FAILED` dengan pesan pemasangan, dan `doctor` melaporkan `paket_qwen_asr` (terpasang **dan** dapat diimpor; paket terpasang yang gagal diimpor karena transformers 5.x juga dilaporkan gagal).
- **Model:** unduh sekali ke cache Hugging Face biasa (`HF_HOME`), misalnya `HF_HUB_OFFLINE=0 uv run hf download Qwen/Qwen3-ASR-1.7B`. Periksa ukurannya dulu di halaman model; 1.7B bf16 sekitar 4 sampai 5 GB.

## Opsi uji ASR (M4)

| Opsi | Kunci | Kandidat | Yang dilihat di benchmark |
|---|---|---|---|
| Glosarium sebagai `hotwords` faster-whisper (**bawaan sejak 0.3.0**) | `asr.hotwords_from_glossary` | `asr_tanpa_hotwords.yaml` (mematikan) | istilah tepat naik tanpa WER dan sisipan naik |
| Potongan < 0,5 detik ditempel atau berdiri sendiri | `chunks.short_segments: merge`, `chunks.short_standalone: transcribe` | `chunks_merge.yaml` | kata hilang turun tanpa sisipan naik; jumlah teks dibuang filter |

Glosarium **tidak** dipakai sebagai `initial_prompt`: uji asap menunjukkan kata hilang naik 105 → 153.

## Kata kurang yakin (kontrak 2.2, PR #55)

`asr.low_confidence_threshold` (0 sampai 1, bawaan `null`) menyalakan `word_timestamps` faster-whisper dan mengisi `segments[].low_confidence`. Sebelum dinyalakan permanen, ukur waktu tambahan dengan benchmark dan periksa apakah yang ditandai memang salah dengar.
