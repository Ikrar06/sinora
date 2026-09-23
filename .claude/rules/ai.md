---
paths:
  - "services/ai/**"
---

# Konvensi layanan AI (Python)

- Python 3.11, dependensi dengan `uv`. Lint `ruff`, tipe `mypy` (strict untuk `schemas.py` dan `pipeline/`), tes `pytest`; tes yang butuh GPU diberi `@pytest.mark.gpu`.
- Tidak ada panggilan jaringan ke layanan AI eksternal. LLM lewat Ollama lokal; model Whisper, pyannote, dan embedding dari cache lokal (`HF_HUB_OFFLINE=1`).
- Setiap tahap pipeline menulis checkpoint `/data/results/{job_id}/stage_<nama>.json` dan bisa dilanjutkan dari checkpoint.
- Lepas VRAM setelah setiap tahap (`del`, `gc.collect()`, `torch.cuda.empty_cache()`, Ollama `keep_alive: 0`). Worker hanya satu proses.
- Mode mock (`SINORA_AI_MODE=mock`) tidak boleh mengimpor torch atau model; gunakan impor malas.
- Keluaran akhir divalidasi terhadap `contracts/schemas/ai_result.schema.json`.
- Prompt disimpan berversi di `sinora_ai/pipeline/prompts/` (contoh `extract_v1.md`); perubahan prompt disertai hasil tes regresi.
- Bukti butir berupa kutipan persis dari segmen; butir tanpa bukti valid ditandai, bukan dibuang atau dikarang.
