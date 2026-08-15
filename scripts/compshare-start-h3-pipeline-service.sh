#!/usr/bin/env bash
set -euo pipefail

for _ in $(seq 1 90); do
  if curl -sf http://127.0.0.1:8189/system_stats >/dev/null; then
    break
  fi
  sleep 2
done

curl -sf http://127.0.0.1:8189/system_stats >/dev/null
nohup /root/h3-pipeline/start.sh \
  > /root/h3-pipeline/pipeline.log 2>&1 &
