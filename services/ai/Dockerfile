# syntax=docker/dockerfile:1
# Layanan AI SINORA. Target saat ini: `mock` (tanpa torch/CUDA/GPU, R5.12).
# Target `gpu` (base CUDA runtime + ffmpeg + model) menyusul di Pekan 3 (R2) di berkas yang sama.
#
#   docker build -t sinora-ai:mock --target mock services/ai
#   docker run --rm -p 127.0.0.1:8100:8100 -e AI_SHARED_SECRET=... -e APP_URL=http://localhost:8000 \
#     -v "$PWD/contracts:/contracts:ro" sinora-ai:mock

FROM python:3.12-slim AS build
COPY --from=ghcr.io/astral-sh/uv:0.12 /uv /bin/uv
ENV UV_COMPILE_BYTECODE=1 UV_LINK_MODE=copy UV_PYTHON_DOWNLOADS=never
WORKDIR /app
COPY pyproject.toml uv.lock README.md ./
RUN --mount=type=cache,target=/root/.cache/uv uv sync --frozen --no-dev --no-install-project
COPY sinora_ai ./sinora_ai
RUN --mount=type=cache,target=/root/.cache/uv uv sync --frozen --no-dev --no-editable

FROM python:3.12-slim AS mock
RUN useradd --system --uid 10001 --no-create-home --shell /usr/sbin/nologin sinora \
    && mkdir -p /var/lib/sinora-ai \
    && chown sinora:sinora /var/lib/sinora-ai
COPY --from=build /app/.venv /app/.venv
ENV PATH=/app/.venv/bin:$PATH \
    PYTHONUNBUFFERED=1 \
    SINORA_AI_MODE=mock \
    SINORA_AI_DATA_DIR=/var/lib/sinora-ai \
    SINORA_AI_CONTRACTS_DIR=/contracts
USER sinora
WORKDIR /var/lib/sinora-ai
EXPOSE 8100
HEALTHCHECK --interval=15s --timeout=3s --start-period=5s --retries=3 \
    CMD ["python", "-c", "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8100/v1/health', timeout=2)"]
CMD ["uvicorn", "sinora_ai.api.main:app", "--host", "0.0.0.0", "--port", "8100", "--proxy-headers"]
