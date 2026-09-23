import json
import time
from pathlib import Path

import paramiko

HOST = "cpod-1u1p9jejcq3u-s1.podtcp.compshare.cn"
PORT = 22103
PASSWORD = "3497Vx80qdMI25QD"
ROOT = Path(r"C:\Users\guo\Desktop\center-master\storage\app\manual-productions\aladdin-jingbei-remake-20260823")
REMOTE = "/root/h3-pipeline/remake-20260823-v3"
PROMPT = Path(r"C:\Users\guo\Desktop\center-master\storage\app\manual-productions\aladdin-jingbei-h3-v4-20260821\prompts\C02_true_assets.txt").read_text(encoding="utf-8")
PROMPT = PROMPT.replace("In eight seconds", "In ten seconds").replace("00:08.000", "00:10.000")
PROMPT = PROMPT.replace("[Shot 3] 00:04.300-00:10.000", "[Shot 3] 00:04.300-00:10.000")


def run(client, command):
    _, stdout, stderr = client.exec_command(command)
    code = stdout.channel.recv_exit_status()
    out, err = stdout.read().decode(), stderr.read().decode()
    if code:
        raise RuntimeError(err or out)
    return out


client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
client.connect(HOST, port=PORT, username="root", password=PASSWORD, timeout=20)
sftp = client.open_sftp()
run(client, f"mkdir -p {REMOTE}")
assets = [
    ROOT / "identity-sheets/traveler_four_view.png",
    ROOT / "identity-sheets/genie_four_view.png",
    ROOT / "first-frames/S02_S06_genie_first_frame.png",
    ROOT / "audio-cloned/S02_01_traveler.mp3",
    ROOT / "audio-cloned/S02_02_genie.mp3",
]
for asset in assets:
    sftp.put(str(asset), f"{REMOTE}/{asset.name}")
with sftp.file(f"{REMOTE}/S02.txt", "w") as handle:
    handle.write(PROMPT.replace("<Picture 2>;", "<Picture 2>;").replace("golden hour", "hard late-afternoon desert light matching <Picture 3>"))
token = run(client, "sed -n 's/^H3_PIPELINE_TOKEN=//p' /root/h3-pipeline/.env | head -1").strip()
auth = f'-H "Authorization: Bearer {token}"'
images = " ".join(f'-F "ref_images=@{REMOTE}/{asset.name}"' for asset in assets[:3])
audios = " ".join(f'-F "ref_audios=@{REMOTE}/{asset.name}"' for asset in assets[3:])
response = json.loads(run(client,
    f'curl -sS -X POST {auth} {images} {audios} -F \'audio_start_frames=[65,103]\' '
    f'-F "prompt=<{REMOTE}/S02.txt" -F width=416 -F height=736 -F duration=10 -F steps=25 '
    f'-F seed=82312 -F orientation=portrait -F quality=quality -F upscale=false '
    f'http://127.0.0.1:8188/v1/video/reference-generations'))
job = response["job_id"]
print(job, flush=True)
while True:
    status = json.loads(run(client, f'curl -sS {auth} http://127.0.0.1:8188/v1/video/generations/{job}'))
    print(status["status"], status.get("progress", 0), status.get("stage", ""), flush=True)
    if status["status"] == "completed":
        remote_out = f"{REMOTE}/S02_grouped_refs.mp4"
        run(client, f"curl -sS http://127.0.0.1:8188/v1/video/files/{job} -o {remote_out}")
        sftp.get(remote_out, str(ROOT / "S02_h3_v3_grouped_refs.mp4"))
        break
    if status["status"] == "failed":
        raise RuntimeError(status.get("error"))
    time.sleep(20)
sftp.close()
client.close()
