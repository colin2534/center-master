#!/usr/bin/env bash
set -euo pipefail

chmod +x \
  /start.d/comfyui.sh \
  /root/h3-pipeline/start.sh \
  /root/h3-pipeline/configure.sh

fuser -k 8188/tcp 2>/dev/null || true
fuser -k 8190/tcp 2>/dev/null || true
/start.d/comfyui.sh

for _ in $(seq 1 60); do
  if curl -sf http://127.0.0.1:8189/system_stats >/dev/null; then
    break
  fi
  sleep 2
done

curl -sf http://127.0.0.1:8189/system_stats >/dev/null
/root/h3-pipeline/configure.sh
sleep 3
curl -sf http://127.0.0.1:8188/health
