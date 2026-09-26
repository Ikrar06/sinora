# syntax=docker/dockerfile:1
# Layanan AI SINORA. Target:
#   mock      tanpa ffmpeg/torch/GPU (R5.12); stage terakhir, jadi default bila --target tidak diisi
#   real-cpu  unggahan asli dengan ffmpeg (ffprobe + MP3 pemutar), tanpa torch; job masih mock
#   gpu       base CUDA + model, menyusul di B-M1-02
#
#   docker build -t sinora-ai:mock --target mock services/ai
#   docker build -t sinora-ai:real-cpu --target real-cpu services/ai
#   docker run --rm -p 127.0.0.1:8100:8100 -e AI_API_KEY=... -e AI_JWT_SECRET=... \
#     -e AI_CALLBACK_SECRET=... -e APP_URL=http://localhost:8000 \
#     -v "$PWD/contracts:/contracts:ro" sinora-ai:mock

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
    && mkdir -p /var/lib/sinora-ai \
    && chown sinora:sinora /var/lib/sinora-ai
COPY --from=build /app/.venv /app/.venv
ENV PATH=/app/.venv/bin:$PATH \
    PYTHONUNBUFFERED=1 \
    SINORA_AI_DATA_DIR=/var/lib/sinora-ai \
    SINORA_AI_CONTRACTS_DIR=/contracts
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

FROM runtime AS mock
ENV SINORA_AI_MODE=mock
USER sinora
