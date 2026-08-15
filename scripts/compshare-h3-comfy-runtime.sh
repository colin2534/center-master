#!/usr/bin/env bash
set -euo pipefail

cd /root/ComfyUI
PYTHON_BIN="/root/miniconda3/bin/python"

args=(
  main.py
  --listen 0.0.0.0
  --port "${H3_COMFY_PORT:-8189}"
  --enable-cors-header '*'
  --disable-xformers
  --use-pytorch-cross-attention
)

if [[ "${H3_USE_SAGE_ATTENTION:-0}" == "1" ]] \
  && "$PYTHON_BIN" -c 'import sageattention' >/dev/null 2>&1 \
  && "$PYTHON_BIN" main.py --help 2>&1 | grep -q -- '--use-sage-attention'; then
  args+=(--use-sage-attention)
fi

exec "$PYTHON_BIN" "${args[@]}"
