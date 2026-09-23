import json
import time
from pathlib import Path

import paramiko

HOST = "cpod-1u1p9jejcq3u-s1.podtcp.compshare.cn"
PORT = 22103
PASSWORD = "3497Vx80qdMI25QD"
ROOT = Path(r"C:\Users\guo\Desktop\center-master\storage\app\manual-productions\aladdin-jingbei-remake-20260823")
IDENTITY = Path(r"C:\Users\guo\Desktop\center-master\storage\app\manual-productions\aladdin-jingbei-h3-v4-20260821\identity-crops")
REMOTE = "/root/h3-pipeline/remake-20260823-v2"

S01_PROMPT = """subject_definitions:
- Subject 1: a dehydrated young adult male traveler in dusty practical desert clothes, sunburned face, dry cracked lips, crawling weakly through sand.
- Object 1: an old brass Aladdin lamp half buried in sand.

summary:
Vertical 9:16 photorealistic cinematic desert hook. Within five seconds, establish the deadly desert, reveal the exhausted traveler, then end on his hand uncovering the lamp.

retention_analysis:
The first 1.2 seconds must be a fast aerial wide shot over sun-scorched dunes with visible heat haze and windblown sand, immediately pushing toward a tiny moving human figure. Do not begin on a close-up. The discovery of the lamp is the payoff at the end.

detailed_description:
0.0-1.2s: high aerial extreme-wide view of a vast desert at noon, camera rapidly descends and pushes forward over dune ridges; a tiny lone traveler is visible below.
1.2-3.3s: motivated cut to a low medium tracking shot beside the same traveler crawling through the sand, breathing hard, shielding his eyes from grit; natural real-time movement, no slow motion.
3.3-5.0s: motivated cut to a tight hand-level close-up as his fingers scrape sand away and reveal an aged brass lamp; the metal catches one sharp glint.
Photorealistic live-action cinema, realistic skin pores and cloth, hard sunlight, restrained color grade, handheld micro-movement, coherent spatial continuity. No animation, no illustration, no AI-smooth skin, no text, no logo.

overall_soundscape:
Clearly audible dry desert wind and sand hiss from frame one, strained breathing during the crawl, fingers scraping sand, subtle brass scrape at the reveal. No speech and no narration.

non_diegetic_music:
None."""

S02_PROMPT = """subject_definitions:
- <Subject 1> is the exact same traveler shown in <Picture 1>, <Picture 2>, <Picture 3>, and <Picture 4>. Preserve his face, age, hair, body proportions and dusty clothes.
- <Subject 2> is the exact same blue-purple smoke genie shown in <Picture 5>, <Picture 6>, <Picture 7>, and <Picture 8>. Preserve his adult face, upper-body costume and proportions. His lower body is smoke permanently connected to the lamp; he has no legs.
- <Picture 9> defines the desert staging, brass lamp, lighting and relative positions of both characters.

summary:
Vertical photorealistic live-action comedy. The traveler rubs the lamp, the genie emerges, the traveler weakly says his interrupted line, the genie answers, then immediately performs the misunderstood shake gesture.

retention_analysis:
Preserve both identities exactly. Dialogue timing is controlled by the two attached audio guides. Only the current speaker moves their lips. The visual joke must land quickly after the genie's short reply.

detailed_description:
0.0-1.8s: use the composition and lighting of <Picture 9>. Tight two-person desert shot. The traveler rubs the brass lamp; dense blue-purple smoke rises and forms <Subject 2> above the lamp.
1.8-5.9s: cut closer to <Subject 1>. He is dehydrated, lips dry and breath weak. He says only the first attached traveler audio. <Subject 2> watches silently and does not move his lips.
5.9-6.9s: reaction close-up on <Subject 2>. He makes an immediate 'I understand' hand gesture and says only the second attached genie audio. <Subject 1> stays silent.
6.9-10.0s: medium two-shot. <Subject 2> swings his shoulders left-right twice in a confident comic dance while his smoke tail remains attached to the lamp. <Subject 1> freezes in disbelief.
Natural real-time pacing, motivated cuts, cinematic 35mm/65mm coverage, realistic skin, cloth and smoke physics. No slow motion, no extra characters, no identity change, no legs on the genie, no subtitles, no captions, no logo, no narration, no additional speech.

overall_soundscape:
Use the two attached dialogue audios exactly at their anchored times. Add only low desert wind, lamp rubbing, magical smoke whoosh and a subtle comic movement accent. Never generate a narrator.

non_diegetic_music:
No melody. A very light original rhythmic accent may begin only when the genie starts swaying and must remain below dialogue."""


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
    *(IDENTITY / f"traveler_{view}.png" for view in ("front", "side", "back", "portrait")),
    *(IDENTITY / f"genie_{view}.png" for view in ("front", "side", "back", "portrait")),
    ROOT / "first-frames/S02_S06_genie_first_frame.png",
    ROOT / "audio-cloned/S02_01_traveler.mp3",
    ROOT / "audio-cloned/S02_02_genie.mp3",
]
for asset in assets:
    sftp.put(str(asset), f"{REMOTE}/{asset.name}")
for name, prompt in (("S01", S01_PROMPT), ("S02", S02_PROMPT)):
    with sftp.file(f"{REMOTE}/{name}.txt", "w") as handle:
        handle.write(prompt)

token = run(client, "sed -n 's/^H3_PIPELINE_TOKEN=//p' /root/h3-pipeline/.env | head -1").strip()
auth = f'-H "Authorization: Bearer {token}"'
s01 = json.loads(run(client,
    f'curl -sS -X POST {auth} -F "prompt=<{REMOTE}/S01.txt" -F width=416 -F height=736 '
    f'-F duration=5 -F steps=25 -F seed=82301 -F orientation=portrait -F quality=quality '
    f'-F upscale=false http://127.0.0.1:8188/v1/video/text-generations'))

image_form = " ".join(f'-F "ref_images=@{REMOTE}/{asset.name}"' for asset in assets[:9])
audio_form = " ".join(f'-F "ref_audios=@{REMOTE}/{asset.name}"' for asset in assets[9:])
s02 = json.loads(run(client,
    f'curl -sS -X POST {auth} {image_form} {audio_form} -F \'audio_start_frames=[43,142]\' '
    f'-F "prompt=<{REMOTE}/S02.txt" -F width=416 -F height=736 -F duration=10 -F steps=25 '
    f'-F seed=82302 -F orientation=portrait -F quality=quality -F upscale=false '
    f'http://127.0.0.1:8188/v1/video/reference-generations'))

jobs = {"S01": s01["job_id"], "S02": s02["job_id"]}
(ROOT / "h3-jobs-v2.json").write_text(json.dumps(jobs, indent=2), encoding="utf-8")
print(json.dumps(jobs), flush=True)

pending = set(jobs)
while pending:
    for shot in list(pending):
        job = jobs[shot]
        status = json.loads(run(client, f'curl -sS {auth} http://127.0.0.1:8188/v1/video/generations/{job}'))
        print(f"{shot} {status['status']} {status.get('progress', 0)}% {status.get('stage', '')}", flush=True)
        if status["status"] == "completed":
            remote_out = f"{REMOTE}/{shot}_v2.mp4"
            run(client, f"curl -sS http://127.0.0.1:8188/v1/video/files/{job} -o {remote_out}")
            sftp.get(remote_out, str(ROOT / f"{shot}_h3_v2_raw.mp4"))
            pending.remove(shot)
        elif status["status"] == "failed":
            raise RuntimeError(f"{shot}: {status.get('error')}")
    if pending:
        time.sleep(20)

sftp.close()
client.close()
