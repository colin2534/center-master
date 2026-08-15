#!/usr/bin/env bash
set -euo pipefail

TOOL_ROOT="${VIDEO2X_ROOT:-/root/tools/video2x}"
APPIMAGE="$TOOL_ROOT/Video2X-x86_64.AppImage"
RELEASE_URL="https://github.com/k4yt3x/video2x/releases/download/6.4.0/Video2X-x86_64.AppImage"

log() {
  printf '[video2x-deploy] %s\n' "$*"
}

mkdir -p "$TOOL_ROOT"

/root/miniconda3/bin/python -m pip install imageio-ffmpeg

if [[ ! -s "$APPIMAGE" ]] || [[ $(stat -c '%s' "$APPIMAGE") -lt 200000000 ]]; then
  log "Downloading Video2X 6.4.0"
  curl -fL --retry 3 -o "$APPIMAGE" "$RELEASE_URL"
fi
chmod +x "$APPIMAGE"

log "Extracting the AppImage for reliable headless execution"
rm -rf "$TOOL_ROOT/squashfs-root"
(
  cd "$TOOL_ROOT"
  "$APPIMAGE" --appimage-extract >/dev/null
)

cat > "$TOOL_ROOT/upscale-to-1k.sh" <<'UPSCALE_SCRIPT'
#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 2 ]]; then
  echo "Usage: $0 INPUT.mp4 OUTPUT.mp4 [auto|portrait|landscape]" >&2
  exit 2
fi

if [[ ! -f /root/tools/video2x/upscale-to-1k.py ]]; then
  echo "CUDA upscale worker is missing: /root/tools/video2x/upscale-to-1k.py" >&2
  exit 1
fi

exec /root/miniconda3/bin/python /root/tools/video2x/upscale-to-1k.py \
  "$1" "$2" --orientation "${3:-auto}"
UPSCALE_SCRIPT

chmod +x "$TOOL_ROOT/upscale-to-1k.sh"
log "Video2X version: $($TOOL_ROOT/squashfs-root/AppRun --version 2>&1 | head -1)"
log "CUDA wrapper: $TOOL_ROOT/upscale-to-1k.sh"
