# Setup PC GPU: Windows 11 + WSL2 + RTX 3060

Acuan perangkat tim (R3, uji asap ADR-002): Windows 11, WSL2 Ubuntu 24.04, VS Code Remote WSL, Docker Desktop, dan RTX 3060 12 GB.

## 1. Windows

- Pasang **driver NVIDIA terbaru untuk Windows**; driver ini sudah menyediakan CUDA untuk WSL. **Jangan** memasang driver NVIDIA atau CUDA toolkit di dalam Ubuntu.
- Atur memori WSL di `%UserProfile%\.wslconfig`, misalnya:
  ```ini
  [wsl2]
  memory=20GB
  ```
- Docker Desktop: aktifkan integrasi WSL untuk distro Ubuntu dan "Start Docker Desktop when you sign in" (dibutuhkan container Redis).

## 2. WSL2 Ubuntu 24.04

```bash
sudo tee -a /etc/wsl.conf <<'EOF'
[boot]
systemd=true
EOF
# lalu dari PowerShell: wsl --shutdown
sudo usermod -aG docker $USER            # buka ulang sesi (wsl --shutdown)
docker run --rm --gpus all nvidia/cuda:12.4.1-base-ubuntu22.04 nvidia-smi   # uji GPU
sudo apt install -y ffmpeg
curl -LsSf https://astral.sh/uv/install.sh | sh
```

Simpan repo di sistem berkas WSL (`~/sinora`), bukan `/mnt/c`, lalu buka dengan VS Code "Remote WSL".

## 3. Python dan dependensi

```bash
cd ~/sinora/services/ai
uv python install 3.12            # Python kelolaan uv: torch/Triton butuh header Python
uv sync --extra gpu               # torch 2.14 (CUDA 13), faster-whisper, pyannote, silero, sentence-transformers
source scripts/env.sh             # LD_LIBRARY_PATH ke nvidia/*/lib di venv (cuBLAS untuk ctranslate2)
```

Catatan lingkungan dari uji asap:
- ctranslate2 4.8 membutuhkan `nvidia-cublas-cu12` berdampingan dengan torch cu130. `scripts/env.sh` mengatur `LD_LIBRARY_PATH`, dan unit systemd `deploy/` melakukan hal yang sama.
- torch 2.14 mengompilasi kernel Triton, sehingga butuh header Python: pakai Python kelolaan uv atau `sudo apt install python3.12-dev`.

## 4. Ollama

```bash
curl -fsSL https://ollama.com/install.sh | sh     # layanan systemd ollama.service di 127.0.0.1:11434
ollama pull qwen3.5:9b && ollama pull gemma4:12b  # LLM utama dan pemeriksa konsistensi (tag di CHANGELOG)
```

## 5. Model

Hugging Face: buat token *read*, terima syarat `pyannote/speaker-diarization-community-1`, lalu `hf auth login`. **Token tidak masuk Git.** Unduh sekali dengan internet:

```bash
HF_HUB_OFFLINE=0 uv run python -c "
from faster_whisper import WhisperModel
for m in ('large-v3-turbo', 'small'): WhisperModel(m, device='cpu', compute_type='int8')
from pyannote.audio import Pipeline; Pipeline.from_pretrained('pyannote/speaker-diarization-community-1')
from sentence_transformers import SentenceTransformer; SentenceTransformer('BAAI/bge-m3')"
```

Setelah itu selalu jalankan dengan `HF_HUB_OFFLINE=1`. Qwen3-ASR (penantang) dijelaskan di [model.md](model.md#penantang-qwen3-asr).

## 6. Verifikasi

```bash
SINORA_AI_MODE=real SINORA_AI_REAL_ENGINES=all HF_HUB_OFFLINE=1 uv run sinora-ai doctor   # harus "Siap."
uv run pytest -m gpu                  # mesin nyata pada contracts/fixtures/sample_meeting_30s.wav
uv run pytest -m llm -s               # regresi prompt dengan Ollama
docker run --rm -d --name sinora-redis-test -p 127.0.0.1:6390:6379 redis:7-alpine
uv run pytest -m "redis or ffmpeg"    # API + RQ + worker subprocess + ffmpeg asli
```

## 7. Layanan tetap menyala

Pasang service systemd pengguna dan Funnel: lihat [tunnel-funnel.md](tunnel-funnel.md) dan [`../deploy/README.md`](../deploy/README.md). Ringkasnya:
- `deploy/install.sh`;
- `sudo loginctl enable-linger $USER`;
- `systemctl --user enable --now sinora-ai-redis sinora-ai-api sinora-ai-worker`.

Task Scheduler Windows menyalakan WSL saat login, dan `powercfg` mencegah PC tidur selama jam integrasi atau demo.
