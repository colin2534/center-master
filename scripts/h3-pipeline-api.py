#!/usr/bin/env python3
import json
import re
import os
import shutil
import subprocess
import threading
import time
import uuid
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from typing import Any

import requests
from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, Request, UploadFile
from fastapi.responses import FileResponse


ROOT = Path(os.environ.get("H3_PIPELINE_ROOT", "/root/h3-pipeline"))
JOBS = ROOT / "jobs"
FILES = ROOT / "files"
COMFY_ROOT = Path("/root/ComfyUI")
COMFY_URL = os.environ.get("H3_COMFY_INTERNAL_URL", "http://127.0.0.1:8188").rstrip("/")
UPSCALE_SCRIPT = Path("/root/tools/video2x/upscale-to-2k.py")
PYTHON_BIN = Path("/root/miniconda3/bin/python")
API_TOKEN = os.environ.get("H3_PIPELINE_TOKEN", "").strip()
RETENTION_SECONDS = int(os.environ.get("H3_PIPELINE_RETENTION_SECONDS", "259200"))

JOBS.mkdir(parents=True, exist_ok=True)
FILES.mkdir(parents=True, exist_ok=True)

app = FastAPI(title="Jingbei H3 2K Pipeline", version="1.1.0")
executor = ThreadPoolExecutor(max_workers=1, thread_name_prefix="h3-pipeline")
state_lock = threading.Lock()


def authorize(authorization: str | None = Header(default=None)) -> None:
    if not API_TOKEN:
        return
    if authorization != f"Bearer {API_TOKEN}":
        raise HTTPException(status_code=401, detail="Unauthorized")


def state_path(job_id: str) -> Path:
    return JOBS / f"{job_id}.json"


def read_state(job_id: str) -> dict[str, Any]:
    path = state_path(job_id)
    if not path.is_file():
        raise HTTPException(status_code=404, detail="Job not found")
    return json.loads(path.read_text(encoding="utf-8"))


def write_state(job_id: str, **changes: Any) -> dict[str, Any]:
    with state_lock:
        path = state_path(job_id)
        state = json.loads(path.read_text(encoding="utf-8")) if path.is_file() else {"job_id": job_id}
        state.update(changes)
        state["updated_at"] = int(time.time())
        temp = path.with_suffix(".tmp")
        temp.write_text(json.dumps(state, ensure_ascii=False, indent=2), encoding="utf-8")
        temp.replace(path)
        return state


def cleanup_expired() -> None:
    cutoff = time.time() - RETENTION_SECONDS
    for state_file in JOBS.glob("*.json"):
        try:
            state = json.loads(state_file.read_text(encoding="utf-8"))
            if int(state.get("updated_at", 0)) >= cutoff:
                continue
            job_id = str(state.get("job_id", state_file.stem))
            state_file.unlink(missing_ok=True)
            shutil.rmtree(FILES / job_id, ignore_errors=True)
        except Exception:
            continue


def frame_length(duration: float) -> int:
    frames = max(5, round(duration * 24))
    return frames + ((5 - (frames % 17) + 17) % 17)


def multiple_of_32(value: int) -> int:
    return max(32, round(value / 32) * 32)


def safe_name(name: str, fallback: str) -> str:
    cleaned = re.sub(r"[^A-Za-z0-9._-]+", "_", Path(name or fallback).name).strip("._")
    return cleaned or fallback


def h3_workflow(job_id: str, input_name: str | None, prompt: str, width: int, height: int, duration: float, steps: int, seed: int, quality: str = "quality") -> dict[str, Any]:
    unet_name = "minimax_h3_fl2va_bf16.safetensors" if quality == "quality" else "minimax_h3_fl2va_pruned_int8_convrot.safetensors"
    clip_name = "qwen3vl_32b_minimax_h3_bf16.safetensors" if quality == "quality" else "qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors"
    workflow = {
        "6": {"class_type": "UNETLoader", "inputs": {"unet_name": unet_name, "weight_dtype": "default"}},
        "13": {"class_type": "CLIPLoader", "inputs": {"clip_name": clip_name, "type": "minimax", "device": "default"}},
        "11": {"class_type": "VAELoader", "inputs": {"vae_name": "minimax_h3_video_vae_fp16.safetensors"}},
        "104": {"class_type": "MiniMaxH3ImageToVideo", "inputs": {
            "clip": ["13", 0], "vae": ["11", 0],
            "prompt": prompt, "width": multiple_of_32(width), "height": multiple_of_32(height),
            "length": frame_length(duration),
        }},
        "15": {"class_type": "RandomNoise", "inputs": {"noise_seed": max(1, seed)}},
        "17": {"class_type": "KSamplerSelect", "inputs": {"sampler_name": "res_multistep"}},
        "9": {"class_type": "BasicScheduler", "inputs": {"model": ["6", 0], "scheduler": "simple", "steps": max(4, min(30, steps)), "denoise": 1.0}},
        "16": {"class_type": "BasicGuider", "inputs": {"model": ["6", 0], "conditioning": ["104", 0]}},
        "14": {"class_type": "SamplerCustomAdvanced", "inputs": {"noise": ["15", 0], "guider": ["16", 0], "sampler": ["17", 0], "sigmas": ["9", 0], "latent_image": ["104", 1]}},
        "10": {"class_type": "VAEDecode", "inputs": {"samples": ["14", 0], "vae": ["11", 0]}},
        "91": {"class_type": "CreateVideo", "inputs": {"images": ["10", 0], "fps": 24, "bit_depth": 8}},
        "92": {"class_type": "SaveVideo", "inputs": {"video": ["91", 0], "filename_prefix": f"h3_pipeline/{job_id}/raw", "format": "mp4", "codec": "auto"}},
    }
    if input_name:
        workflow["1"] = {"class_type": "LoadImage", "inputs": {"image": input_name}}
        workflow["104"]["inputs"]["first_frame"] = ["1", 0]
    return workflow


def h3_reference_workflow(
    job_id: str,
    ref_images: list[str],
    ref_videos: list[str],
    ref_audios: list[str],
    audio_start_frames: list[int],
    prompt: str,
    width: int,
    height: int,
    duration: float,
    steps: int,
    seed: int,
    quality: str = "quality",
) -> dict[str, Any]:
    unet_name = "minimax_h3_ref2va_bf16.safetensors" if quality == "quality" else "minimax_h3_ref2va_pruned_int8_convrot.safetensors"
    clip_name = "qwen3vl_32b_minimax_h3_bf16.safetensors" if quality == "quality" else "qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors"
    workflow: dict[str, Any] = {
        "6": {"class_type": "UNETLoader", "inputs": {"unet_name": unet_name, "weight_dtype": "default"}},
        "13": {"class_type": "CLIPLoader", "inputs": {"clip_name": clip_name, "type": "minimax", "device": "default"}},
        "11": {"class_type": "VAELoader", "inputs": {"vae_name": "minimax_h3_video_vae_fp16.safetensors"}},
        "24": {"class_type": "VAELoader", "inputs": {"vae_name": "minimax_h3_audio_vae_fp32.safetensors"}},
        "104": {"class_type": "MiniMaxH3ReferenceToVideo", "inputs": {
            "clip": ["13", 0],
            "vae": ["11", 0],
            "audio_vae": ["24", 0],
            "prompt": prompt,
            "width": multiple_of_32(width),
            "height": multiple_of_32(height),
            "length": frame_length(duration),
            "ref_image_size": "max",
        }},
        "15": {"class_type": "RandomNoise", "inputs": {"noise_seed": max(1, seed)}},
        "17": {"class_type": "KSamplerSelect", "inputs": {"sampler_name": "res_multistep"}},
        "9": {"class_type": "BasicScheduler", "inputs": {"model": ["6", 0], "scheduler": "beta", "steps": max(4, min(30, steps)), "denoise": 1.0}},
        "16": {"class_type": "BasicGuider", "inputs": {"model": ["6", 0], "conditioning": ["104", 0]}},
        "14": {"class_type": "SamplerCustomAdvanced", "inputs": {"noise": ["15", 0], "guider": ["16", 0], "sampler": ["17", 0], "sigmas": ["9", 0], "latent_image": ["104", 1]}},
        "10": {"class_type": "VAEDecode", "inputs": {"samples": ["14", 0], "vae": ["11", 0]}},
        "23": {"class_type": "VAEDecodeAudio", "inputs": {"samples": ["14", 0], "vae": ["24", 0]}},
        "91": {"class_type": "CreateVideo", "inputs": {"images": ["10", 0], "audio": ["23", 0], "fps": 24, "bit_depth": 8}},
        "92": {"class_type": "SaveVideo", "inputs": {"video": ["91", 0], "filename_prefix": f"h3_pipeline/{job_id}/raw", "format": "mp4", "codec": "auto"}},
    }

    image_inputs: dict[str, Any] = {}
    for index, image_name in enumerate(ref_images[:9]):
        node_id = str(201 + index)
        workflow[node_id] = {"class_type": "LoadImage", "inputs": {"image": image_name}}
        image_inputs[f"ref_image_{index}"] = [node_id, 0]
    if image_inputs:
        workflow["104"]["inputs"]["ref_images"] = image_inputs

    video_inputs: dict[str, Any] = {}
    for index, video_name in enumerate(ref_videos[:3]):
        node_id = str(301 + index)
        workflow[node_id] = {"class_type": "LoadVideo", "inputs": {"file": video_name}}
        video_inputs[f"ref_video_{index}"] = [node_id, 0]
    if video_inputs:
        workflow["104"]["inputs"]["ref_videos"] = video_inputs

    audio_inputs: dict[str, Any] = {}
    final_conditioning: list[Any] = ["104", 0]
    for index, audio_name in enumerate(ref_audios[:3]):
        node_id = str(401 + index)
        workflow[node_id] = {"class_type": "LoadAudio", "inputs": {"audio": audio_name}}
        if index < len(audio_start_frames):
            guide_id = str(501 + index)
            workflow[guide_id] = {"class_type": "MiniMaxH3AddGuide", "inputs": {
                "positive": final_conditioning,
                "latent": ["104", 1],
                "frame_idx": max(0, int(audio_start_frames[index])),
                "audio_vae": ["24", 0],
                "audio": [node_id, 0],
            }}
            final_conditioning = [guide_id, 0]
        else:
            audio_inputs[f"ref_audio_{index}"] = [node_id, 0]
    if audio_inputs:
        workflow["104"]["inputs"]["ref_audios"] = audio_inputs
    workflow["16"]["inputs"]["conditioning"] = final_conditioning

    return workflow


def upload_to_comfy(image_path: Path) -> str:
    with image_path.open("rb") as handle:
        response = requests.post(
            f"{COMFY_URL}/upload/image",
            files={"image": (image_path.name, handle, "image/png")},
            data={"overwrite": "true", "type": "input"},
            timeout=120,
        )
    response.raise_for_status()
    return str(response.json()["name"])


def copy_to_comfy_input(source: Path, relative_name: str) -> str:
    target = COMFY_ROOT / "input" / relative_name
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(source, target)
    return relative_name.replace("\\", "/")


def submit_h3(workflow: dict[str, Any]) -> str:
    response = requests.post(
        f"{COMFY_URL}/prompt",
        json={"prompt": workflow, "client_id": f"jingbei-pipeline-{uuid.uuid4()}"},
        timeout=60,
    )
    response.raise_for_status()
    payload = response.json()
    if payload.get("node_errors"):
        raise RuntimeError(f"H3 node errors: {payload['node_errors']}")
    return str(payload["prompt_id"])


def wait_h3(prompt_id: str, timeout: int = 1800) -> Path:
    deadline = time.time() + timeout
    while time.time() < deadline:
        response = requests.get(f"{COMFY_URL}/history/{prompt_id}", timeout=30)
        response.raise_for_status()
        task = response.json().get(prompt_id)
        if not task:
            time.sleep(3)
            continue
        for output in task.get("outputs", {}).values():
            for key in ("videos", "images", "gifs"):
                for item in output.get(key, []):
                    filename = str(item.get("filename", ""))
                    if filename.lower().endswith(".mp4"):
                        return COMFY_ROOT / str(item.get("type", "output")) / str(item.get("subfolder", "")) / filename
        messages = task.get("status", {}).get("messages", [])
        if any(message and message[0] == "execution_error" for message in messages):
            raise RuntimeError(f"H3 generation failed: {messages[-1]}")
        time.sleep(3)
    raise TimeoutError(f"Timed out waiting for H3 task {prompt_id}")


def upscale_to_2k(job_id: str, input_path: Path, output_path: Path, orientation: str) -> None:
    process = subprocess.Popen(
        [
            str(PYTHON_BIN),
            str(UPSCALE_SCRIPT),
            str(input_path),
            str(output_path),
            "--orientation",
            orientation,
        ],
        cwd=str(COMFY_ROOT),
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
        bufsize=1,
    )
    logs: list[str] = []
    if process.stdout is not None:
        for line in process.stdout:
            line = line.strip()
            if not line:
                continue
            logs.append(line)
            if len(logs) > 50:
                logs.pop(0)
            match = re.match(r"PROGRESS\s+(\d+)\s+(\d+)", line)
            if match:
                completed = int(match.group(1))
                total = int(match.group(2))
                if total > 0:
                    progress = 70 + min(28, round((completed / total) * 28))
                    write_state(
                        job_id,
                        status="upscaling",
                        progress=progress,
                        stage=f"CUDA 正在超分为 2K（{completed}/{total} 帧）",
                    )
    return_code = process.wait()
    if return_code != 0:
        raise RuntimeError(f"2K CUDA upscale failed ({return_code}): {' | '.join(logs[-8:])}")


def process_job(job_id: str) -> None:
    try:
        state = read_state(job_id)
        job_dir = FILES / job_id
        input_path = job_dir / "first_frame.png"
        raw_path = job_dir / "raw.mp4"
        final_path = job_dir / "final_2k.mp4"

        write_state(job_id, status="generating", progress=10, stage="H3 正在生成原始视频")
        input_name = upload_to_comfy(input_path) if input_path.is_file() else None
        workflow = h3_workflow(
            job_id,
            input_name,
            str(state["prompt"]),
            int(state["width"]),
            int(state["height"]),
            float(state["duration"]),
            int(state["steps"]),
            int(state["seed"]),
            str(state.get("quality", "quality")),
        )
        comfy_task_id = submit_h3(workflow)
        write_state(job_id, comfy_task_id=comfy_task_id, progress=20)
        comfy_output = wait_h3(comfy_task_id)
        shutil.copy2(comfy_output, raw_path)

        if bool(state.get("upscale", True)):
            write_state(job_id, status="upscaling", progress=70, stage="CUDA 正在超分为标准 2K 视频")
            upscale_to_2k(job_id, raw_path, final_path, str(state.get("orientation", "auto")))
            if not final_path.is_file() or final_path.stat().st_size < 10000:
                raise RuntimeError("2K output file was not created.")
            output_path = final_path
        else:
            output_path = raw_path

        write_state(
            job_id,
            status="completed",
            progress=100,
            stage="已完成",
            output_path=str(output_path),
            bytes=output_path.stat().st_size,
            completed_at=int(time.time()),
        )
    except Exception as exc:
        write_state(job_id, status="failed", progress=0, stage="处理失败", error=str(exc)[:1000])


def process_reference_job(job_id: str) -> None:
    try:
        state = read_state(job_id)
        job_dir = FILES / job_id
        raw_path = job_dir / "raw.mp4"
        final_path = job_dir / "final_2k.mp4"

        write_state(job_id, status="generating", progress=10, stage="H3 全能参考正在生成原始视频")
        workflow = h3_reference_workflow(
            job_id,
            list(state.get("ref_images", [])),
            list(state.get("ref_videos", [])),
            list(state.get("ref_audios", [])),
            list(state.get("audio_start_frames", [])),
            str(state["prompt"]),
            int(state["width"]),
            int(state["height"]),
            float(state["duration"]),
            int(state["steps"]),
            int(state["seed"]),
            str(state.get("quality", "quality")),
        )
        comfy_task_id = submit_h3(workflow)
        write_state(job_id, comfy_task_id=comfy_task_id, progress=20)
        comfy_output = wait_h3(comfy_task_id)
        shutil.copy2(comfy_output, raw_path)

        if bool(state.get("upscale", True)):
            write_state(job_id, status="upscaling", progress=70, stage="CUDA 正在超分为标准 2K 视频")
            upscale_to_2k(job_id, raw_path, final_path, str(state.get("orientation", "auto")))
            if not final_path.is_file() or final_path.stat().st_size < 10000:
                raise RuntimeError("2K output file was not created.")
            output_path = final_path
        else:
            output_path = raw_path

        write_state(
            job_id,
            status="completed",
            progress=100,
            stage="已完成",
            output_path=str(output_path),
            bytes=output_path.stat().st_size,
            completed_at=int(time.time()),
        )
    except Exception as exc:
        write_state(job_id, status="failed", progress=0, stage="处理失败", error=str(exc)[:1000])


@app.on_event("startup")
def startup() -> None:
    cleanup_expired()
    for path in JOBS.glob("*.json"):
        try:
            state = json.loads(path.read_text(encoding="utf-8"))
            if state.get("status") in {"queued", "generating", "upscaling"}:
                write_state(str(state["job_id"]), status="failed", progress=0, error="实例重启导致任务中断，请重新提交。")
        except Exception:
            continue


@app.get("/health")
def health() -> dict[str, Any]:
    response = requests.get(f"{COMFY_URL}/system_stats", timeout=10)
    return {"ok": response.ok, "pipeline": "h3-to-2k", "comfy": response.ok}


@app.post("/v1/video/generations", dependencies=[Depends(authorize)])
async def create_generation(
    request: Request,
    first_frame: UploadFile = File(...),
    prompt: str = Form(...),
    width: int = Form(416),
    height: int = Form(736),
    duration: float = Form(5),
    steps: int = Form(8),
    seed: int = Form(1),
    orientation: str = Form("auto"),
    quality: str = Form("quality"),
    upscale: bool = Form(True),
) -> dict[str, Any]:
    if not prompt.strip():
        raise HTTPException(status_code=422, detail="Prompt is required")
    if orientation not in {"auto", "portrait", "landscape"}:
        raise HTTPException(status_code=422, detail="Invalid orientation")
    if quality not in {"draft", "quality"}:
        raise HTTPException(status_code=422, detail="Invalid quality profile")
    cleanup_expired()

    job_id = uuid.uuid4().hex
    job_dir = FILES / job_id
    job_dir.mkdir(parents=True)
    input_path = job_dir / "first_frame.png"
    input_path.write_bytes(await first_frame.read())
    if input_path.stat().st_size == 0:
        raise HTTPException(status_code=422, detail="First frame is empty")

    now = int(time.time())
    state = write_state(
        job_id,
        status="queued",
        progress=0,
        stage="等待处理",
        prompt=prompt.strip(),
        width=width,
        height=height,
        duration=max(1, min(duration, 12)),
        steps=max(4, min(steps, 30)),
        seed=max(1, seed),
        orientation=orientation,
        quality=quality,
        upscale=upscale,
        created_at=now,
        error="",
    )
    executor.submit(process_job, job_id)
    return {
        "job_id": job_id,
        "task_id": job_id,
        "status": state["status"],
        "progress": state["progress"],
        "status_url": str(request.url_for("generation_status", job_id=job_id)),
    }


@app.post("/v1/video/text-generations", dependencies=[Depends(authorize)])
async def create_text_generation(
    request: Request,
    prompt: str = Form(...),
    width: int = Form(416),
    height: int = Form(736),
    duration: float = Form(5),
    steps: int = Form(25),
    seed: int = Form(1),
    orientation: str = Form("portrait"),
    quality: str = Form("quality"),
    upscale: bool = Form(False),
) -> dict[str, Any]:
    if not prompt.strip():
        raise HTTPException(status_code=422, detail="Prompt is required")
    cleanup_expired()
    job_id = uuid.uuid4().hex
    (FILES / job_id).mkdir(parents=True)
    state = write_state(
        job_id, status="queued", progress=0, stage="等待处理", mode="text",
        prompt=prompt.strip(), width=width, height=height,
        duration=max(4, min(duration, 15)), steps=max(4, min(steps, 30)),
        seed=max(1, seed), orientation=orientation, quality=quality,
        upscale=upscale, created_at=int(time.time()), error="",
    )
    executor.submit(process_job, job_id)
    return {"job_id": job_id, "task_id": job_id, "status": state["status"],
            "progress": state["progress"],
            "status_url": str(request.url_for("generation_status", job_id=job_id))}


@app.post("/v1/video/reference-generations", dependencies=[Depends(authorize)])
async def create_reference_generation(
    request: Request,
    ref_images: list[UploadFile] = File(default=[]),
    ref_videos: list[UploadFile] = File(default=[]),
    ref_audios: list[UploadFile] = File(default=[]),
    audio_start_frames: str = Form("[]"),
    prompt: str = Form(...),
    width: int = Form(416),
    height: int = Form(736),
    duration: float = Form(5),
    steps: int = Form(8),
    seed: int = Form(1),
    orientation: str = Form("auto"),
    quality: str = Form("quality"),
    upscale: bool = Form(True),
) -> dict[str, Any]:
    if not prompt.strip():
        raise HTTPException(status_code=422, detail="Prompt is required")
    if orientation not in {"auto", "portrait", "landscape"}:
        raise HTTPException(status_code=422, detail="Invalid orientation")
    if quality not in {"draft", "quality"}:
        raise HTTPException(status_code=422, detail="Invalid quality profile")
    if len(ref_images) > 9 or len(ref_videos) > 3 or len(ref_audios) > 3:
        raise HTTPException(status_code=422, detail="Reference limit exceeded")
    if len(ref_images) + len(ref_videos) + len(ref_audios) > 12:
        raise HTTPException(status_code=422, detail="At most 12 reference files are allowed")
    try:
        parsed_audio_start_frames = [int(value) for value in json.loads(audio_start_frames)]
    except (TypeError, ValueError, json.JSONDecodeError):
        raise HTTPException(status_code=422, detail="audio_start_frames must be a JSON integer array")
    cleanup_expired()

    job_id = uuid.uuid4().hex
    job_dir = FILES / job_id
    ref_dir = job_dir / "references"
    ref_dir.mkdir(parents=True)

    image_names: list[str] = []
    video_names: list[str] = []
    audio_names: list[str] = []

    for index, upload in enumerate(ref_images):
        local = ref_dir / f"image_{index}_{safe_name(upload.filename or '', 'reference.png')}"
        local.write_bytes(await upload.read())
        if local.stat().st_size == 0:
            raise HTTPException(status_code=422, detail="Reference image is empty")
        image_names.append(copy_to_comfy_input(local, f"h3_pipeline/{job_id}/image_{index}_{local.name}"))

    for index, upload in enumerate(ref_videos):
        local = ref_dir / f"video_{index}_{safe_name(upload.filename or '', 'reference.mp4')}"
        local.write_bytes(await upload.read())
        if local.stat().st_size == 0:
            raise HTTPException(status_code=422, detail="Reference video is empty")
        video_names.append(copy_to_comfy_input(local, f"h3_pipeline/{job_id}/video_{index}_{local.name}"))

    for index, upload in enumerate(ref_audios):
        local = ref_dir / f"audio_{index}_{safe_name(upload.filename or '', 'reference.mp3')}"
        local.write_bytes(await upload.read())
        if local.stat().st_size == 0:
            raise HTTPException(status_code=422, detail="Reference audio is empty")
        audio_names.append(copy_to_comfy_input(local, f"h3_pipeline/{job_id}/audio_{index}_{local.name}"))

    now = int(time.time())
    state = write_state(
        job_id,
        status="queued",
        progress=0,
        stage="等待处理",
        mode="reference",
        prompt=prompt.strip(),
        width=width,
        height=height,
        duration=max(4, min(duration, 15)),
        steps=max(4, min(steps, 30)),
        seed=max(1, seed),
        orientation=orientation,
        quality=quality,
        upscale=upscale,
        ref_images=image_names,
        ref_videos=video_names,
        ref_audios=audio_names,
        audio_start_frames=parsed_audio_start_frames[:3],
        created_at=now,
        error="",
    )
    executor.submit(process_reference_job, job_id)
    return {
        "job_id": job_id,
        "task_id": job_id,
        "status": state["status"],
        "progress": state["progress"],
        "mode": "reference",
        "status_url": str(request.url_for("generation_status", job_id=job_id)),
    }


@app.get("/v1/video/generations/{job_id}", name="generation_status", dependencies=[Depends(authorize)])
def generation_status(request: Request, job_id: str) -> dict[str, Any]:
    state = read_state(job_id)
    result = {
        "job_id": job_id,
        "task_id": job_id,
        "status": state.get("status", "unknown"),
        "progress": state.get("progress", 0),
        "stage": state.get("stage", ""),
        "error": state.get("error", ""),
    }
    if state.get("status") == "completed":
        result["url"] = str(request.url_for("generation_file", job_id=job_id))
        result["video_url"] = result["url"]
    return result


@app.get("/v1/video/files/{job_id}", name="generation_file")
def generation_file(job_id: str) -> FileResponse:
    state = read_state(job_id)
    if state.get("status") != "completed":
        raise HTTPException(status_code=409, detail="Job is not complete")
    output_path = Path(str(state.get("output_path", "")))
    if not output_path.is_file():
        raise HTTPException(status_code=404, detail="Output file not found")
    return FileResponse(output_path, media_type="video/mp4", filename=f"{job_id}_2k.mp4")
