---
paths:
  - "services/ai/**"
---

# Konvensi layanan AI (Python)

- Python 3.11+, dependensi dengan `uv`. Lint `ruff`, tipe `mypy` (strict untuk `schemas.py` dan `pipeline/`), tes `pytest`; tes yang butuh GPU diberi `@pytest.mark.gpu`.
- Tidak ada panggilan jaringan ke layanan AI eksternal. LLM lewat Ollama lokal. Pengecualian: `llm.provider: gemini` (ADR-006) hanya untuk instalasi di luar Brida, ditolak tanpa `SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya`; bawaan dan semua kandidat lain wajib lokal (dijaga `tests/unit/test_llm_policy.py`). Audio, ASR, diarisasi, dan embedding selalu lokal; model Whisper, pyannote, dan embedding dari cache lokal (`HF_HUB_OFFLINE=1`).
- Layanan berjalan di mesin GPU terpisah dari web (ADR-003), tanpa volume bersama. Audio, MP3 pemutar, checkpoint, dan hasil hanya di `SINORA_AI_DATA_DIR`. CORS dan `Origin` WebSocket hanya `APP_URL`.
- Setiap tahap pipeline menulis checkpoint `<SINORA_AI_DATA_DIR>/jobs/{job_id}/stage_<nama>.json` (R5) dan bisa dilanjutkan dari checkpoint.
- Pola diarize-then-transcribe (ADR-002). Tanpa konteks antar-potongan (`condition_on_previous_text=false`, tanpa `initial_prompt` teks sebelumnya); gerbang Silero VAD dan energi sebelum ASR.
- Glosarium tidak dipakai sebagai prompt ASR; koreksi istilah di tahap `clean` tanpa menambah fakta.
- Lepas VRAM setelah setiap tahap (`del`, `gc.collect()`, `torch.cuda.empty_cache()`). Model Ollama dimuat sekali untuk tahap LLM berurutan lalu dilepas dengan `keep_alive: 0` setelah `compose`, sebelum tahap GPU lain, dan di akhir job termasuk saat gagal (R5.9, `pipeline/orchestrator.py`). Worker hanya satu proses.
- Mode mock (`SINORA_AI_MODE=mock`) tidak boleh mengimpor torch atau model; gunakan impor malas.
- Keluaran akhir divalidasi terhadap `contracts/schemas/ai_result.schema.json` 2.0.
- Prompt disimpan berversi di `sinora_ai/pipeline/prompts/` (contoh `extract_v1.md`); perubahan prompt disertai hasil tes regresi.
- Bukti butir dan paragraf `narrative[]` berupa kutipan persis dari segmen; yang tanpa bukti valid atau memuat fakta di luar bukti ditandai, bukan dibuang atau dikarang.
