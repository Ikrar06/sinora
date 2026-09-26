#!/usr/bin/env bash
# LD_LIBRARY_PATH untuk pustaka CUDA dari wheel nvidia-* di venv (ADR-002: ctranslate2 butuh
# libcublas.so.12 dari nvidia-cublas-cu12 di samping torch cu130).
# Pemakaian (dari services/ai): source scripts/env.sh
venv="${VIRTUAL_ENV:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/.venv}"
site=""
for candidate in "$venv"/lib/python3*/site-packages; do
  [ -d "$candidate" ] && site="$candidate" && break
done
if [ -z "$site" ]; then
  echo "venv tidak ditemukan di $venv; jalankan: uv sync --extra gpu" >&2
else
  libs=""
  for dir in "$site"/nvidia/*/lib; do
    [ -d "$dir" ] && libs="${libs:+$libs:}$dir"
  done
  export LD_LIBRARY_PATH="${libs}${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
  echo "LD_LIBRARY_PATH berisi $(echo "$libs" | tr ':' '\n' | wc -l) direktori nvidia/*/lib"
fi
