#!/usr/bin/env python3
import json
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
UPSCALE_SCRIPT = Path("/root/tools/video2x/upscale-to-1k.py")
PYTHON_BIN = Path("/root/miniconda3/bin/python")
API_TOKEN = os.environ.get("H3_PIPELINE_TOKEN", "").strip()
RETENTION_SECONDS = int(os.environ.get("H3_PIPELINE_RETENTION_SECONDS", "259200"))

JOBS.mkdir(parents=True, exist_ok=True)
FILES.mkdir(parents=True, exist_ok=True)

app = FastAPI(title="Jingbei H3 1K Pipeline", version="1.0.0")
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


def h3_workflow(job_id: str, input_name: str, prompt: str, width: int, height: int, duration: float, steps: int, seed: int) -> dict[str, Any]:
    return {
        "1": {"class_type": "LoadImage", "inputs": {"image": input_name}},
        "6": {"class_type": "UNETLoader", "inputs": {"unet_name": "minimax_h3_fl2va_pruned_int8_convrot.safetensors", "weight_dtype": "default"}},
        "13": {"class_type": "CLIPLoader", "inputs": {"clip_name": "qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors", "type": "minimax", "device": "default"}},
        "11": {"class_type": "VAELoader", "inputs": {"vae_name": "minimax_h3_video_vae_fp16.safetensors"}},
        "104": {"class_type": "MiniMaxH3ImageToVideo", "inputs": {
            "clip": ["13", 0], "vae": ["11", 0], "first_frame": ["1", 0],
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


def process_job(job_id: str) -> None:
    try:
        state = read_state(job_id)
        job_dir = FILES / job_id
        input_path = job_dir / "first_frame.png"
        raw_path = job_dir / "raw.mp4"
        final_path = job_dir / "final_1k.mp4"

        write_state(job_id, status="generating", progress=10, stage="H3 正在生成原始视频")
        input_name = upload_to_comfy(input_path)
        workflow = h3_workflow(
            job_id,
            input_name,
            str(state["prompt"]),
            int(state["width"]),
            int(state["height"]),
            float(state["duration"]),
            int(state["steps"]),
            int(state["seed"]),
        )
        comfy_task_id = submit_h3(workflow)
        write_state(job_id, comfy_task_id=comfy_task_id, progress=20)
        comfy_output = wait_h3(comfy_task_id)
        shutil.copy2(comfy_output, raw_path)

        write_state(job_id, status="upscaling", progress=70, stage="正在转换为标准 1K 视频")
        subprocess.run(
            [
                str(PYTHON_BIN), str(UPSCALE_SCRIPT), str(raw_path), str(final_path),
                "--orientation", str(state.get("orientation", "auto")),
                "--base-url", COMFY_URL,
                "--chunk-size", "8",
            ],
            cwd=str(COMFY_ROOT),
            check=True,
        )
        if not final_path.is_file() or final_path.stat().st_size < 10000:
            raise RuntimeError("1K output file was not created.")

        write_state(
            job_id,
            status="completed",
            progress=100,
            stage="已完成",
            output_path=str(final_path),
            bytes=final_path.stat().st_size,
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
    return {"ok": response.ok, "pipeline": "h3-to-1k", "comfy": response.ok}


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
) -> dict[str, Any]:
    if not prompt.strip():
        raise HTTPException(status_code=422, detail="Prompt is required")
    if orientation not in {"auto", "portrait", "landscape"}:
        raise HTTPException(status_code=422, detail="Invalid orientation")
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
    return FileResponse(output_path, media_type="video/mp4", filename=f"{job_id}_1k.mp4")
