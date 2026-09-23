#!/usr/bin/env bash
set -euo pipefail

if [[ -f /root/h3-pipeline/token ]]; then
  TOKEN="$(cat /root/h3-pipeline/token)"
elif [[ -f /root/h3-pipeline/.env ]]; then
  TOKEN="$(sed -n 's/^H3_PIPELINE_TOKEN=//p' /root/h3-pipeline/.env | head -n 1)"
else
  TOKEN="$(openssl rand -hex 32)"
fi
printf '%s\n' \
  "H3_PIPELINE_TOKEN=${TOKEN}" \
  "H3_PIPELINE_ROOT=/root/h3-pipeline" \
  "H3_PIPELINE_PORT=8188" \
  "H3_COMFY_INTERNAL_URL=http://127.0.0.1:8189" \
  > /root/h3-pipeline/.env

chmod 600 /root/h3-pipeline/.env
rm -f /root/h3-pipeline/token
chmod +x \
  /root/h3-pipeline/start.sh \
  /start.d/h3-pipeline.sh \
  /root/tools/video2x/upscale-to-2k.py

pkill -f 'uvicorn api:app' || true
/start.d/h3-pipeline.sh
