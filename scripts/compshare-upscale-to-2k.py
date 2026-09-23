#!/usr/bin/env python3
import argparse
import subprocess
from fractions import Fraction
from pathlib import Path

import av
import imageio_ffmpeg
import numpy as np
import torch
import torch.nn.functional as functional
from spandrel import ModelLoader


FFMPEG = Path(imageio_ffmpeg.get_ffmpeg_exe())
DEFAULT_MODEL = Path("/model/HuggingFace/ai-forever/Real-ESRGAN/RealESRGAN_x2.pth")


def target_size(width: int, height: int, orientation: str) -> tuple[int, int]:
    if orientation == "auto":
        if width == height:
            orientation = "square"
        else:
            orientation = "portrait" if height > width else "landscape"
    if orientation == "portrait":
        return 1440, 2560
    if orientation == "square":
        return 2048, 2048
    return 2560, 1440


def crop_to_aspect(image: torch.Tensor, target_width: int, target_height: int) -> torch.Tensor:
    source_height, source_width = image.shape[-2:]
    target_ratio = target_width / target_height
    source_ratio = source_width / source_height
    if abs(source_ratio - target_ratio) < 0.001:
        return image
    if source_ratio > target_ratio:
        crop_width = max(2, int(source_height * target_ratio))
        left = max(0, (source_width - crop_width) // 2)
        return image[..., :, left:left + crop_width]
    crop_height = max(2, int(source_width / target_ratio))
    top = max(0, (source_height - crop_height) // 2)
    return image[..., top:top + crop_height, :]


def main() -> int:
    parser = argparse.ArgumentParser(description="Stream H3 video through CUDA Real-ESRGAN and output 2K.")
    parser.add_argument("input")
    parser.add_argument("output")
    parser.add_argument("--orientation", choices=("auto", "portrait", "landscape"), default="auto")
    parser.add_argument("--model", default=str(DEFAULT_MODEL))
    parser.add_argument("--preset", default="veryfast")
    parser.add_argument("--crf", type=int, default=18)
    args = parser.parse_args()

    input_path = Path(args.input).resolve()
    output_path = Path(args.output).resolve()
    model_path = Path(args.model).resolve()
    if not input_path.is_file():
        raise FileNotFoundError(input_path)
    if not model_path.is_file():
        raise FileNotFoundError(model_path)
    if not torch.cuda.is_available():
        raise RuntimeError("CUDA is unavailable for 2K upscaling.")
    output_path.parent.mkdir(parents=True, exist_ok=True)

    container = av.open(str(input_path))
    stream = container.streams.video[0]
    fps = Fraction(stream.average_rate or 24)
    frame_count = int(stream.frames or 0)
    output_width, output_height = target_size(int(stream.width), int(stream.height), args.orientation)

    descriptor = ModelLoader().load_from_file(model_path)
    descriptor.eval().to("cuda")
    if descriptor.supports_half:
        descriptor.half()

    command = [
        str(FFMPEG),
        "-y",
        "-loglevel", "error",
        "-f", "rawvideo",
        "-pix_fmt", "rgb24",
        "-s", f"{output_width}x{output_height}",
        "-r", str(fps),
        "-i", "pipe:0",
        "-i", str(input_path),
        "-map", "0:v:0",
        "-map", "1:a?",
        "-c:v", "libx264",
        "-preset", args.preset,
        "-crf", str(max(0, min(args.crf, 35))),
        "-pix_fmt", "yuv420p",
        "-c:a", "copy",
        "-shortest",
        "-movflags", "+faststart",
        str(output_path),
    ]
    encoder = subprocess.Popen(
        command,
        stdin=subprocess.PIPE,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.PIPE,
    )

    processed = 0
    try:
        with torch.inference_mode():
            for frame in container.decode(stream):
                array = frame.to_ndarray(format="rgb24")
                tensor = torch.from_numpy(np.ascontiguousarray(array)).permute(2, 0, 1).unsqueeze(0)
                tensor = tensor.to(device="cuda", dtype=descriptor.dtype, non_blocking=True).div_(255.0)
                with torch.autocast(device_type="cuda", dtype=torch.float16, enabled=descriptor.supports_half):
                    result = descriptor(tensor).clamp_(0, 1)
                    result = crop_to_aspect(result, output_width, output_height)
                    result = functional.interpolate(
                        result,
                        size=(output_height, output_width),
                        mode="bicubic",
                        align_corners=False,
                        antialias=True,
                    ).clamp_(0, 1)
                output = (
                    result.squeeze(0)
                    .mul_(255)
                    .round_()
                    .byte()
                    .permute(1, 2, 0)
                    .cpu()
                    .numpy()
                )
                if encoder.stdin is None:
                    raise RuntimeError("FFmpeg input pipe is unavailable.")
                encoder.stdin.write(output.tobytes())
                processed += 1
                if processed == 1 or processed % 12 == 0:
                    print(f"PROGRESS {processed} {frame_count}", flush=True)
    finally:
        container.close()
        if encoder.stdin is not None:
            encoder.stdin.close()

    stderr = encoder.stderr.read().decode("utf-8", errors="replace") if encoder.stderr else ""
    return_code = encoder.wait()
    if return_code != 0:
        output_path.unlink(missing_ok=True)
        raise RuntimeError(f"FFmpeg encoding failed ({return_code}): {stderr[-1000:]}")
    if not output_path.is_file() or output_path.stat().st_size < 10000:
        raise RuntimeError("2K output file was not created.")

    print(f"DONE {processed} {output_width}x{output_height} {output_path}", flush=True)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
