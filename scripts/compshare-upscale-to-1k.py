#!/usr/bin/env python3
import argparse
import json
import shutil
import subprocess
import tempfile
import time
import uuid
from fractions import Fraction
from pathlib import Path

import av
import imageio_ffmpeg
import requests


COMFY_ROOT = Path("/root/ComfyUI")
FFMPEG = Path(imageio_ffmpeg.get_ffmpeg_exe())


def run(*args: str) -> None:
    subprocess.run([str(arg) for arg in args], check=True)


def probe(input_path: Path) -> tuple[int, int, str]:
    with av.open(str(input_path)) as container:
        stream = container.streams.video[0]
        fps = str(Fraction(stream.average_rate or 24))
        return int(stream.width), int(stream.height), fps


def submit_chunk(
    base_url: str,
    source_dir: Path,
    width: int,
    height: int,
    start_index: int,
    chunk_size: int,
    prefix: str,
) -> str:
    prompt = {
        "1": {
            "class_type": "LoadImagesFromFolderKJ",
            "inputs": {
                "folder": str(source_dir),
                "width": width,
                "height": height,
                "keep_aspect_ratio": "crop",
                "image_load_cap": chunk_size,
                "start_index": start_index,
                "include_subfolders": False,
            },
        },
        "2": {
            "class_type": "UpscaleModelLoader",
            "inputs": {"model_name": "RealESRGAN_x4plus.pth"},
        },
        "3": {
            "class_type": "ImageUpscaleWithModel",
            "inputs": {"upscale_model": ["2", 0], "image": ["1", 0]},
        },
        "4": {
            "class_type": "SaveImage",
            "inputs": {"images": ["3", 0], "filename_prefix": prefix},
        },
    }
    response = requests.post(
        f"{base_url}/prompt",
        json={"prompt": prompt, "client_id": f"jingbei-upscale-{uuid.uuid4()}"},
        timeout=60,
    )
    response.raise_for_status()
    payload = response.json()
    if payload.get("node_errors"):
        raise RuntimeError(f"ComfyUI node errors: {payload['node_errors']}")
    return str(payload["prompt_id"])


def wait_for_images(base_url: str, prompt_id: str, timeout: int = 900) -> list[Path]:
    deadline = time.time() + timeout
    while time.time() < deadline:
        response = requests.get(f"{base_url}/history/{prompt_id}", timeout=30)
        response.raise_for_status()
        task = response.json().get(prompt_id)
        if not task:
            time.sleep(2)
            continue

        images = []
        for output in task.get("outputs", {}).values():
            for item in output.get("images", []):
                if item.get("type", "output") != "output":
                    continue
                images.append(
                    COMFY_ROOT
                    / "output"
                    / str(item.get("subfolder", ""))
                    / str(item["filename"])
                )
        if images:
            return images

        messages = task.get("status", {}).get("messages", [])
        if any(message and message[0] == "execution_error" for message in messages):
            raise RuntimeError(f"ComfyUI upscale failed: {messages[-1]}")
        time.sleep(2)
    raise TimeoutError(f"Timed out waiting for ComfyUI task {prompt_id}")


def main() -> int:
    parser = argparse.ArgumentParser(description="Upscale an H3 video to standard 1K with CUDA Real-ESRGAN.")
    parser.add_argument("input")
    parser.add_argument("output")
    parser.add_argument("--orientation", choices=("auto", "portrait", "landscape"), default="auto")
    parser.add_argument("--base-url", default="http://127.0.0.1:8188")
    parser.add_argument("--chunk-size", type=int, default=8)
    args = parser.parse_args()

    input_path = Path(args.input).resolve()
    output_path = Path(args.output).resolve()
    if not input_path.is_file():
        raise FileNotFoundError(input_path)
    output_path.parent.mkdir(parents=True, exist_ok=True)

    width, height, fps = probe(input_path)
    orientation = args.orientation
    if orientation == "auto":
        orientation = "portrait" if height >= width else "landscape"

    job_id = f"upscale_{uuid.uuid4().hex[:12]}"
    with tempfile.TemporaryDirectory(prefix="jingbei-upscale-") as temp:
        temp_dir = Path(temp)
        source_dir = temp_dir / "source"
        upscaled_dir = temp_dir / "upscaled"
        source_dir.mkdir()
        upscaled_dir.mkdir()

        run(
            FFMPEG,
            "-y",
            "-i",
            input_path,
            "-vsync",
            "0",
            source_dir / "%08d.png",
        )
        source_frames = sorted(source_dir.glob("*.png"))
        if not source_frames:
            raise RuntimeError("No video frames were extracted.")

        requests.post(
            f"{args.base_url.rstrip('/')}/free",
            json={"unload_models": True, "free_memory": True},
            timeout=30,
        )

        saved_index = 1
        chunk_size = max(1, min(args.chunk_size, 16))
        for start in range(0, len(source_frames), chunk_size):
            count = min(chunk_size, len(source_frames) - start)
            prompt_id = submit_chunk(
                args.base_url.rstrip("/"),
                source_dir,
                width,
                height,
                start,
                count,
                f"upscale_jobs/{job_id}/frame",
            )
            result_frames = wait_for_images(args.base_url.rstrip("/"), prompt_id)
            for result_frame in sorted(result_frames):
                target = upscaled_dir / f"{saved_index:08d}.png"
                shutil.copy2(result_frame, target)
                result_frame.unlink(missing_ok=True)
                saved_index += 1
            print(f"upscaled {min(start + count, len(source_frames))}/{len(source_frames)} frames", flush=True)

        if saved_index - 1 != len(source_frames):
            raise RuntimeError(
                f"Frame count mismatch: expected {len(source_frames)}, got {saved_index - 1}."
            )

        if orientation == "portrait":
            video_filter = "crop='trunc(ih*9/16/2)*2':ih:(iw-ow)/2:0,scale=1080:1920:flags=lanczos,setsar=1"
        else:
            video_filter = "crop=iw:'trunc(iw*9/16/2)*2':0:(ih-oh)/2,scale=1920:1080:flags=lanczos,setsar=1"

        run(
            FFMPEG,
            "-y",
            "-framerate",
            fps,
            "-i",
            upscaled_dir / "%08d.png",
            "-i",
            input_path,
            "-map",
            "0:v:0",
            "-map",
            "1:a?",
            "-vf",
            video_filter,
            "-c:v",
            "libx264",
            "-preset",
            "slow",
            "-crf",
            "17",
            "-pix_fmt",
            "yuv420p",
            "-c:a",
            "aac",
            "-b:a",
            "192k",
            "-shortest",
            "-movflags",
            "+faststart",
            output_path,
        )

    print(output_path)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
