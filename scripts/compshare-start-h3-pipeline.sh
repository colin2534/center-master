#!/usr/bin/env bash
set -euo pipefail

PIPELINE_ROOT="${H3_PIPELINE_ROOT:-/root/h3-pipeline}"

if [[ -f "${PIPELINE_ROOT}/.env" ]]; then
  set -a
  # shellcheck disable=SC1091
  source "${PIPELINE_ROOT}/.env"
  set +a
fi

exec /root/miniconda3/bin/uvicorn api:app \
  --app-dir "${PIPELINE_ROOT}" \
  --host 0.0.0.0 \
  --port "${H3_PIPELINE_PORT:-8188}"
