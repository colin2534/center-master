import json
import re
import time
from pathlib import Path

import paramiko

HOST, PORT, PASSWORD = "cpod-1u1p9jejcq3u-s1.podtcp.compshare.cn", 22103, "3497Vx80qdMI25QD"
ROOT = Path(r"C:\Users\guo\Desktop\center-master\storage\app\manual-productions\aladdin-jingbei-remake-20260823")
REMOTE = "/root/h3-pipeline/remake-20260823-v3-remaining"
PROMPTS = (ROOT / "H3_PROMPTS.md").read_text(encoding="utf-8")

SHOTS = {
    "S03": (7, [7, 77], ["S03_01_traveler.mp3", "S03_02_genie.mp3"], "smoke"),
    "S04": (6, [7, 50], ["S04_01_traveler.mp3", "S04_02_genie.mp3"], "smoke"),
    "S05": (6, [7, 74], ["S05_01_traveler.mp3", "S05_02_genie.mp3"], "smoke"),
    "S06": (8, [7, 115], ["S06_01_traveler.mp3", "S06_02_genie.mp3"], "smoke"),
    "S07": (7, [88], ["S07_01_genie.mp3"], "transform"),
    "S08": (10, [7, 111, 187], ["S08_01_traveler.mp3", "S08_02_genie.mp3", "S08_03_traveler.mp3"], "mortal"),
    "S09": (7, [7], ["S09_01_genie.mp3"], "mortal"),
    "S10": (6, [7, 48], ["S10_01_traveler.mp3", "S10_02_genie.mp3"], "mortal"),
}

SCENES = {
    "smoke": ROOT / "first-frames/S02_S06_genie_first_frame.png",
    "transform": ROOT / "first-frames/S07_transform_first_frame.png",
    "mortal": ROOT / "first-frames/S08_S10_mortal_first_frame.png",
}


def run(client, command):
    _, stdout, stderr = client.exec_command(command)
    code = stdout.channel.recv_exit_status()
    out, err = stdout.read().decode(), stderr.read().decode()
    if code:
        raise RuntimeError(err or out)
    return out


def shot_prompt(shot, body, previous_name):
    mortal = SHOTS[shot][3] == "mortal"
    genie_rule = (
        "<Subject 2> is the exact same adult male genie face from <Picture 2>, now fully mortal with real legs, "
        "wearing the simple beige shirt and dark trousers shown in <Picture 3>."
        if mortal else
        "<Subject 2> is the exact same adult male smoke genie jointly shown in <Picture 2>, with the same face, beard, blue-and-gold costume, and smoke lower body connected to the lamp."
    )
    return f"""subject_definitions:
<Subject 1> is the exact same young East Asian traveler jointly shown in <Picture 1>. Preserve his face, hair, lean build and dusty beige clothes.
{genie_rule}
<Picture 3> defines this shot's desert staging and character state.
<Video 1> is the immediately preceding approved shot; preserve its actor identities, lighting, costume and spatial continuity, but follow the new actions below.

summary:
Photorealistic live-action vertical comedy continuation, shot {shot}. No narrator and no additional dialogue.

retention_analysis:
Both actor identities are fully preserved. Only the speaker of each anchored audio moves their lips; the other character keeps their mouth closed and reacts naturally. No face morphing, no CGI/cartoon styling.

detailed_description:
{body}
Use natural real-time pacing, motivated close-ups and reaction cuts. High-end live-action cinema, realistic skin pores, fabric, smoke and desert light. Preserve the exact dialogue order and pauses from the attached audio guides. Never read the prompt aloud. No subtitles, text, logo or extra characters.

overall_soundscape:
Use attached audio guides as the only speech. Add restrained desert wind, cloth movement and the scene-specific practical sound effects described above. No narrator.

non_diegetic_music:
Only subtle original comic punctuation where requested; otherwise none."""


client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
client.connect(HOST, port=PORT, username="root", password=PASSWORD, timeout=20)
sftp = client.open_sftp()
run(client, f"mkdir -p {REMOTE}")
token = run(client, "sed -n 's/^H3_PIPELINE_TOKEN=//p' /root/h3-pipeline/.env | head -1").strip()
auth = f'-H "Authorization: Bearer {token}"'

common = [ROOT / "identity-sheets/traveler_four_view.png", ROOT / "identity-sheets/genie_four_view.png"]
for asset in [*common, *SCENES.values(), *(ROOT / "audio-cloned" / name for _, _, names, _ in SHOTS.values() for name in names)]:
    remote = f"{REMOTE}/{asset.name}"
    try:
        sftp.stat(remote)
    except FileNotFoundError:
        sftp.put(str(asset), remote)

previous = ROOT / "S02_h3_v3_grouped_refs.mp4"
results = {}
for shot, (duration, starts, audio_names, phase) in SHOTS.items():
    match = re.search(rf"## {shot}\b[^\n]*\n\n(.+?)(?=\n## S|\Z)", PROMPTS, re.S)
    body = match.group(1).strip() if match else shot
    prompt = shot_prompt(shot, body, previous.name)
    prompt_remote = f"{REMOTE}/{shot}.txt"
    with sftp.file(prompt_remote, "w") as handle:
        handle.write(prompt)
    previous_remote = f"{REMOTE}/previous_{shot}.mp4"
    sftp.put(str(previous), previous_remote)
    image_paths = [*common, SCENES[phase]]
    images = " ".join(f'-F "ref_images=@{REMOTE}/{p.name}"' for p in image_paths)
    audios = " ".join(f'-F "ref_audios=@{REMOTE}/{name}"' for name in audio_names)
    command = (
        f'curl -sS -X POST {auth} {images} -F "ref_videos=@{previous_remote}" {audios} '
        f'-F \'audio_start_frames={json.dumps(starts)}\' -F "prompt=<{prompt_remote}" '
        f'-F width=416 -F height=736 -F duration={duration} -F steps=25 -F seed={82320 + int(shot[1:])} '
        f'-F orientation=portrait -F quality=quality -F upscale=false '
        f'http://127.0.0.1:8188/v1/video/reference-generations'
    )
    response = json.loads(run(client, command))
    job = response["job_id"]
    print(f"{shot} submitted {job}", flush=True)
    while True:
        status = json.loads(run(client, f'curl -sS {auth} http://127.0.0.1:8188/v1/video/generations/{job}'))
        print(f"{shot} {status['status']} {status.get('progress', 0)}", flush=True)
        if status["status"] == "completed":
            remote_out = f"{REMOTE}/{shot}.mp4"
            run(client, f"curl -sS http://127.0.0.1:8188/v1/video/files/{job} -o {remote_out}")
            local_out = ROOT / f"{shot}_h3_v3_raw.mp4"
            sftp.get(remote_out, str(local_out))
            previous = local_out
            results[shot] = job
            (ROOT / "h3-jobs-v3-remaining.json").write_text(json.dumps(results, indent=2), encoding="utf-8")
            break
        if status["status"] == "failed":
            raise RuntimeError(f"{shot}: {status.get('error')}")
        time.sleep(20)

sftp.close()
client.close()
