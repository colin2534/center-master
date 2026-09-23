import json
import time
from pathlib import Path

import paramiko

HOST = "cpod-1u1p9jejcq3u-s1.podtcp.compshare.cn"
PORT = 22103
USER = "root"
PASSWORD = "3497Vx80qdMI25QD"
ROOT = Path(r"C:\Users\guo\Desktop\center-master\storage\app\manual-productions\aladdin-jingbei-remake-20260823")
REMOTE = "/root/h3-pipeline/remake-20260823"

TASKS = [
    {
        "shot": "S01", "endpoint": "generations", "duration": 5,
        "image": "first-frames/S01_first_frame.png", "audios": [],
        "prompt": "9:16真人电影感。正午荒漠热浪与侧风，0-2秒低机位缓慢推进，2-4秒同一旅人口干舌燥匍匐前进，4-5秒手部特写拨开沙土触碰旧神灯。原生声音只有明显自然的风沙、干涩呼吸和金属刮擦。无对白，无旁白，无音乐，无文字；保持首帧人物脸、服装和写实质感。",
    },
    {
        "shot": "S02", "endpoint": "reference-generations", "duration": 8,
        "image": "first-frames/S02_S06_genie_first_frame.png",
        "audios": ["audio-cloned/S02_01_traveler.mp3", "audio-cloned/S02_02_genie.mp3"],
        "prompt": "@图片1锁定旅人、神灯和烟雾灯神。0-2秒旅人摩擦神灯，蓝紫烟雾涌动；2-5秒旅人只说@音频1，灯神闭嘴；5-6秒灯神只说@音频2，旅人闭嘴；6-8秒灯神做出秒懂手势并左右摇摆两次，旅人错愕。保持同一张脸和服装，灯神下半身始终由烟雾连接神灯。原生保留摩擦、烟雾、风声和轻巧原创喜剧节拍。禁止旁白、额外台词、字幕、换脸和双腿。",
    },
    {
        "shot": "S07", "endpoint": "reference-generations", "duration": 6,
        "image": "first-frames/S07_transform_first_frame.png",
        "audios": ["audio-cloned/S07_01_genie.mp3"],
        "prompt": "@图片1锁定灯神与旅人身份。0-2秒灯神快速旋转，蓝紫烟雾和少量金色粒子包裹身体；2-3.5秒华丽服装变成朴素米色上衣和深色长裤，烟雾下半身形成真实双腿和双脚；3.5-6秒双脚落地，凡人灯神踉跄确认双腿后只说@音频1，旅人闭嘴惊讶。保持灯神同一张脸。原生生成烟雾旋转、魔法粒子、落地闷响和低风声。无旁白、无字幕、不可变回烟雾、不可裸露。",
    },
]


def run(client, command):
    _, stdout, stderr = client.exec_command(command)
    code = stdout.channel.recv_exit_status()
    out, err = stdout.read().decode(), stderr.read().decode()
    if code:
        raise RuntimeError(err or out)
    return out


client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
client.connect(HOST, port=PORT, username=USER, password=PASSWORD, timeout=20)
sftp = client.open_sftp()
run(client, f"mkdir -p {REMOTE}")

for task in TASKS:
    files = [task["image"], *task["audios"]]
    for relative in files:
        local = ROOT / relative
        remote = f"{REMOTE}/{local.name}"
        sftp.put(str(local), remote)
    prompt_path = f"{REMOTE}/{task['shot']}.txt"
    with sftp.file(prompt_path, "w") as handle:
        handle.write(task["prompt"])

token = run(client, "sed -n 's/^H3_PIPELINE_TOKEN=//p' /root/h3-pipeline/.env | head -1").strip()
jobs = {}
for task in TASKS:
    image = Path(task["image"]).name
    if task["endpoint"] == "generations":
        form = f'-F "first_frame=@{REMOTE}/{image}"'
    else:
        form = f'-F "ref_images=@{REMOTE}/{image}"'
        for audio in task["audios"]:
            form += f' -F "ref_audios=@{REMOTE}/{Path(audio).name}"'
    command = (
        f'curl -sS -X POST -H "Authorization: Bearer {token}" {form} '
        f'-F "prompt=<{REMOTE}/{task["shot"]}.txt" -F width=416 -F height=736 '
        f'-F duration={task["duration"]} -F steps=8 -F seed={3100 + len(jobs)} '
        f'-F orientation=portrait -F quality=quality -F upscale=false '
        f'http://127.0.0.1:8188/v1/video/{task["endpoint"]}'
    )
    response = json.loads(run(client, command))
    jobs[task["shot"]] = response["job_id"]
    print(f"submitted {task['shot']} {response['job_id']}", flush=True)

(ROOT / "h3-jobs.json").write_text(json.dumps(jobs, indent=2), encoding="utf-8")

pending = set(jobs)
while pending:
    for shot in list(pending):
        job_id = jobs[shot]
        status = json.loads(run(client, f'curl -sS -H "Authorization: Bearer {token}" http://127.0.0.1:8188/v1/video/generations/{job_id}'))
        print(f"{shot} {status['status']} {status.get('progress', 0)}% {status.get('stage', '')}", flush=True)
        if status["status"] == "completed":
            remote = f"{REMOTE}/{shot}.mp4"
            run(client, f"curl -sS http://127.0.0.1:8188/v1/video/files/{job_id} -o {remote}")
            sftp.get(remote, str(ROOT / f"{shot}_h3_raw.mp4"))
            pending.remove(shot)
        elif status["status"] == "failed":
            raise RuntimeError(f"{shot}: {status.get('error')}")
    if pending:
        time.sleep(20)

sftp.close()
client.close()
print("completed", flush=True)
