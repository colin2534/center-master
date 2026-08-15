#!/usr/bin/env bash
set -euo pipefail

COMFY_ROOT="${COMFY_ROOT:-/root/ComfyUI}"
MODEL_ROOT="${MODEL_ROOT:-/model}"
PORT="${H3_COMFY_PORT:-8188}"
LOG_FILE="${H3_COMFY_LOG:-/root/comfyui-h3.log}"
PYTHON_BIN="${PYTHON_BIN:-}"

if [[ -z "$PYTHON_BIN" ]]; then
  for candidate in /root/miniconda3/bin/python /opt/conda/bin/python "$(command -v python3 2>/dev/null || true)"; do
    if [[ -n "$candidate" && -x "$candidate" ]]; then
      PYTHON_BIN="$candidate"
      break
    fi
  done
fi

if [[ -z "$PYTHON_BIN" ]]; then
  printf '[h3-deploy] No usable Python interpreter was found.\n' >&2
  exit 1
fi

required_models=(
  "minimax_h3_fl2va_pruned_int8_convrot.safetensors"
  "qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors"
  "minimax_h3_video_vae_fp16.safetensors"
  "minimax_h3_audio_vae_fp32.safetensors"
)

model_roots=(
  "$MODEL_ROOT/ModelScope/Comfy-Org/MiniMax-H3"
  "$MODEL_ROOT/ModelScope/Kijai/MiniMax-H3_comfy"
  "$MODEL_ROOT/ModelScope/MiniMax/MiniMax-H3"
)

log() {
  printf '[h3-deploy] %s\n' "$*"
}

find_model() {
  local filename="$1"
  local root
  local match

  for root in "${model_roots[@]}"; do
    if [[ -d "$root" ]]; then
      match="$(find "$root" -type f -name "$filename" -print -quit 2>/dev/null || true)"
      if [[ -n "$match" ]]; then
        printf '%s\n' "$match"
        return 0
      fi
    fi
  done

  match="$(find "$MODEL_ROOT/ModelScope" -type f -name "$filename" -print -quit 2>/dev/null || true)"
  if [[ -n "$match" ]]; then
    printf '%s\n' "$match"
    return 0
  fi

  return 1
}

clone_or_update() {
  local url="$1"
  local target="$2"

  if [[ -d "$target/.git" ]]; then
    log "Updating $(basename "$target")"
    git -C "$target" pull --ff-only
  else
    log "Installing $(basename "$target")"
    git clone --depth 1 "$url" "$target"
  fi
}

if [[ ! -d "$COMFY_ROOT" ]]; then
  log "ComfyUI directory does not exist: $COMFY_ROOT"
  exit 1
fi

log "Checking GPU"
nvidia-smi --query-gpu=name,memory.total,driver_version --format=csv,noheader

log "Checking system disk"
df -h / "$MODEL_ROOT"

log "Updating ComfyUI for native MiniMax H3 support"
git -C "$COMFY_ROOT" pull --ff-only
"$PYTHON_BIN" -m pip install -r "$COMFY_ROOT/requirements.txt"

mkdir -p "$COMFY_ROOT/custom_nodes"
clone_or_update \
  "https://github.com/BobJohnson24/ComfyUI-INT8-Fast.git" \
  "$COMFY_ROOT/custom_nodes/ComfyUI-INT8-Fast"
if [[ -f "$COMFY_ROOT/custom_nodes/ComfyUI-INT8-Fast/requirements.txt" ]]; then
  "$PYTHON_BIN" -m pip install -r "$COMFY_ROOT/custom_nodes/ComfyUI-INT8-Fast/requirements.txt"
fi

clone_or_update \
  "https://github.com/kijai/ComfyUI-KJNodes.git" \
  "$COMFY_ROOT/custom_nodes/ComfyUI-KJNodes"
if [[ -f "$COMFY_ROOT/custom_nodes/ComfyUI-KJNodes/requirements.txt" ]]; then
  "$PYTHON_BIN" -m pip install -r "$COMFY_ROOT/custom_nodes/ComfyUI-KJNodes/requirements.txt"
fi

declare -A destinations=(
  ["minimax_h3_fl2va_pruned_int8_convrot.safetensors"]="$COMFY_ROOT/models/diffusion_models"
  ["qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors"]="$COMFY_ROOT/models/text_encoders"
  ["minimax_h3_video_vae_fp16.safetensors"]="$COMFY_ROOT/models/vae"
  ["minimax_h3_audio_vae_fp32.safetensors"]="$COMFY_ROOT/models/vae"
)

log "Linking pre-mounted models without copying them to the system disk"
for filename in "${required_models[@]}"; do
  source_path="$(find_model "$filename")" || {
    log "Missing pre-mounted model: $filename"
    exit 1
  }
  target_dir="${destinations[$filename]}"
  mkdir -p "$target_dir"
  ln -sfn "$source_path" "$target_dir/$filename"
  log "$filename -> $source_path"
done

cat > /root/start-h3-comfy.sh <<START_SCRIPT
#!/usr/bin/env bash
set -euo pipefail
cd /root/ComfyUI
PYTHON_BIN="$PYTHON_BIN"

args=(main.py --listen 0.0.0.0 --port "\${H3_COMFY_PORT:-8188}" --enable-cors-header '*' --disable-xformers --use-pytorch-cross-attention)
if [[ "\${H3_USE_SAGE_ATTENTION:-0}" == "1" ]] && "\$PYTHON_BIN" -c 'import sageattention' >/dev/null 2>&1 && "\$PYTHON_BIN" main.py --help 2>&1 | grep -q -- '--use-sage-attention'; then
  args+=(--use-sage-attention)
fi

exec "\$PYTHON_BIN" "\${args[@]}"
START_SCRIPT
chmod +x /root/start-h3-comfy.sh

if pgrep -f "python.*main.py.*--port $PORT" >/dev/null 2>&1; then
  log "Stopping the previous ComfyUI process on port $PORT"
  pkill -f "python.*main.py.*--port $PORT" || true
  sleep 3
fi

log "Starting ComfyUI API on port $PORT"
nohup env H3_COMFY_PORT="$PORT" /root/start-h3-comfy.sh > "$LOG_FILE" 2>&1 &
echo $! > /root/comfyui-h3.pid

for _ in $(seq 1 60); do
  if curl -fsS "http://127.0.0.1:$PORT/system_stats" >/dev/null 2>&1; then
    log "ComfyUI API is ready"
    break
  fi
  sleep 2
done

if ! curl -fsS "http://127.0.0.1:$PORT/system_stats" >/dev/null 2>&1; then
  log "ComfyUI did not become ready. Recent log output:"
  tail -100 "$LOG_FILE" || true
  exit 1
fi

log "Verifying required H3 nodes"
object_info="$(curl -fsS "http://127.0.0.1:$PORT/object_info")"
for node in UNETLoader CLIPLoader VAELoader MiniMaxH3ImageToVideo CreateVideo SaveVideo; do
  if ! grep -q "\"$node\"" <<< "$object_info"; then
    log "Required node is unavailable: $node"
    exit 1
  fi
done

log "Deployment complete"
log "API: http://127.0.0.1:$PORT"
log "Log: $LOG_FILE"
