#!/usr/bin/env bash
set -euo pipefail

nohup env H3_COMFY_PORT=8189 H3_USE_SAGE_ATTENTION=0 \
  /root/start-h3-comfy.sh > /root/comfyui-h3.log 2>&1 &
