# syntax=docker/dockerfile:1
# Layanan AI SINORA. Target:
#   mock      tanpa ffmpeg/torch/GPU (R5.12); stage terakhir, jadi default bila --target tidak diisi
#   real-cpu  unggahan asli dengan ffmpeg (ffprobe + MP3 pemutar), tanpa torch; job masih mock
#   gpu       CUDA 13 base + torch cu130 + nvidia-cublas-cu12 + ffmpeg; backend pipeline (API dan worker)
#
#   docker build -t sinora-ai:mock --target mock services/ai
#   docker build -t sinora-ai:real-cpu --target real-cpu services/ai
#   docker build -t sinora-ai:gpu --target gpu services/ai
#   docker run --rm -p 127.0.0.1:8100:8100 -e AI_API_KEY=... -e AI_JWT_SECRET=... \
#     -e AI_CALLBACK_SECRET=... -e APP_URL=http://localhost:8000 \
#     -v "$PWD/contracts:/contracts:ro" sinora-ai:mock
#   docker run --rm --gpus all sinora-ai:gpu sinora-ai doctor
#   docker run ... sinora-ai:gpu python -m sinora_ai.worker.run     # worker pipeline

FROM python:3.12-slim AS build
COPY --from=ghcr.io/astral-sh/uv:0.12 /uv /bin/uv
ENV UV_COMPILE_BYTECODE=1 UV_LINK_MODE=copy UV_PYTHON_DOWNLOADS=never
WORKDIR /app
COPY pyproject.toml uv.lock README.md ./
RUN --mount=type=cache,target=/root/.cache/uv uv sync --frozen --no-dev --no-install-project
COPY sinora_ai ./sinora_ai
RUN --mount=type=cache,target=/root/.cache/uv uv sync --frozen --no-dev --no-editable

FROM python:3.12-slim AS runtime
RUN useradd --system --uid 10001 --no-create-home --shell /usr/sbin/nologin sinora \
    && mkdir -p /var/lib/sinora-ai /models \
    && chown sinora:sinora /var/lib/sinora-ai /models
COPY --from=build /app/.venv /app/.venv
COPY configs /app/configs
ENV PATH=/app/.venv/bin:$PATH \
    PYTHONUNBUFFERED=1 \
    SINORA_AI_DATA_DIR=/var/lib/sinora-ai \
    SINORA_AI_CONTRACTS_DIR=/contracts \
    SINORA_AI_CONFIG_DIR=/app/configs
WORKDIR /var/lib/sinora-ai
EXPOSE 8100
HEALTHCHECK --interval=15s --timeout=3s --start-period=5s --retries=3 \
    CMD ["python", "-c", "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8100/v1/health', timeout=2)"]
CMD ["uvicorn", "sinora_ai.api.main:app", "--host", "0.0.0.0", "--port", "8100", "--proxy-headers"]

FROM runtime AS real-cpu
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg \
    && rm -rf /var/lib/apt/lists/*
ENV SINORA_AI_MODE=real
USER sinora

# GPU: base CUDA tanpa pustaka runtime ganda (cudart, cuBLAS, cuDNN dibawa wheel torch/nvidia-*).
# Python kelolaan uv di /opt/python agar dapat dipakai user non-root.
FROM nvidia/cuda:13.0.1-base-ubuntu24.04 AS gpu
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg ca-certificates \
    && rm -rf /var/lib/apt/lists/*
COPY --from=ghcr.io/astral-sh/uv:0.12 /uv /bin/uv
ENV UV_PYTHON_INSTALL_DIR=/opt/python \
    UV_PYTHON_PREFERENCE=only-managed \
    UV_COMPILE_BYTECODE=1 \
    UV_LINK_MODE=copy
WORKDIR /app
COPY pyproject.toml uv.lock README.md .python-version ./
RUN --mount=type=cache,target=/root/.cache/uv \
    uv python install 3.12 \
    && uv sync --frozen --no-dev --extra gpu --no-install-project
COPY sinora_ai ./sinora_ai
COPY configs ./configs
RUN --mount=type=cache,target=/root/.cache/uv uv sync --frozen --no-dev --extra gpu --no-editable
RUN useradd --system --uid 10001 --no-create-home --shell /usr/sbin/nologin sinora \
    && mkdir -p /var/lib/sinora-ai /models \
    && chown sinora:sinora /var/lib/sinora-ai /models
# ctranslate2 (faster-whisper) membutuhkan libcublas.so.12 dari nvidia-cublas-cu12 (ADR-002).
ENV PATH=/app/.venv/bin:$PATH \
    LD_LIBRARY_PATH=/app/.venv/lib/python3.12/site-packages/nvidia/cublas/lib \
    PYTHONUNBUFFERED=1 \
    SINORA_AI_MODE=real \
    SINORA_AI_JOBS_BACKEND=pipeline \
    SINORA_AI_REAL_ENGINES=all \
    HF_HUB_OFFLINE=1 \
    SINORA_AI_DATA_DIR=/var/lib/sinora-ai \
    SINORA_AI_CONTRACTS_DIR=/contracts \
    SINORA_AI_CONFIG_DIR=/app/configs
USER sinora
WORKDIR /var/lib/sinora-ai
EXPOSE 8100
HEALTHCHECK --interval=15s --timeout=3s --start-period=10s --retries=3 \
    CMD ["python", "-c", "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8100/v1/health', timeout=2)"]
CMD ["uvicorn", "sinora_ai.api.main:app", "--host", "0.0.0.0", "--port", "8100", "--proxy-headers"]

FROM runtime AS mock
ENV SINORA_AI_MODE=mock
USER sinora
