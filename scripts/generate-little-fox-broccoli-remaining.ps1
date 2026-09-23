param(
    [string] $ComfyUrl = 'http://127.0.0.1:8188',
    [string] $StartCode = ''
)

$ErrorActionPreference = 'Stop'
$root = 'C:\Users\guo\Desktop\center-master\storage\app\manual-productions\little-fox-broccoli-h3'
$comfyOutput = 'E:\ComfyUI-H3\output\video'

$identity = 'Strict identity lock: exact same orange LITTLE FOX, two tall upright pointed triangular fox ears, white inner ears, white cheeks, narrow fox muzzle, large orange tail with white tip, yellow sweater, blue denim overalls, red-and-white gingham scarf and brown paws. Never a dog: no floppy ears, no rounded ears, no canine jowls. Keep the hand-painted paper texture and warm light watercolor storybook dining room. '
$shots = @(
    @{ code='S04R'; reference='S03_last_frame.png'; frames=124; seed=2026082921; narration=''; narrationDelay=0; dialogue='S04_fox_more.mp3'; dialogueFrame=24; prompt=$identity+'Emotion close-up. 0-1s camera gently pushes toward the fox holding the spiral lollipop beside the cake. At frame 24 the fox says exactly the attached More, more audio with delighted matching lips, sparkling eyes and both pointed ears fully visible. After speaking, mouth closes and the fox raises both paws eagerly. Preserve cake and lollipop. No narration, transformation, extra speech, text or watermark.' },
    @{ code='S04A'; reference='S03_last_frame.png'; frames=124; seed=2026082922; narration='S04A_narration.mp3'; narrationDelay=250; dialogue=''; dialogueFrame=0; prompt=$identity+'Medium-wide composition with full fox, table and cake visible. The fox reaches down and taps the wooden tabletop once. Warm golden sparkles travel across the table surface; the tabletop smoothly changes into a broad frosted cake-table surface while the table legs and room remain readable. The fox steps back delighted, both pointed ears unchanged. One clear magical fact only. Generate sparkle chime and soft poof. No speech, chair transformation, floor transformation, text or watermark.' },
    @{ code='S04B'; reference='S03_last_frame.png'; frames=124; seed=2026082923; narration='S04B_narration.mp3'; narrationDelay=250; dialogue=''; dialogueFrame=0; prompt=$identity+'Medium-wide composition showing the full fox and one wooden chair. The cake-table and lollipop may remain in the background. The fox touches the chair back once. A golden outline travels around the chair and the chair smoothly becomes a large chocolate-bar chair while retaining a chair silhouette. The fox opens both arms in amazement, both pointed ears and full tail clearly visible. One transformation only. Generate sparkle chime and soft poof. No speech, floor transformation, eating, text or watermark.' },
    @{ code='S05A'; reference='S03_last_frame.png'; frames=124; seed=2026082924; narration='S05A_narration.mp3'; narrationDelay=250; dialogue=''; dialogueFrame=0; prompt=$identity+'Wide composition with the full fox, floor, cake-table and chocolate chair visible. The fox crouches and touches the wooden floor with one paw. A warm glow spreads from the paw and fluffy pastel pink, blue and cream cotton candy grows across the floor like soft clouds, stopping below the fox waist so the face, pointed ears and tail remain unobstructed. The fox stands and looks around happily. Generate soft magical whoosh and poof. No speech, eating, species change, text or watermark.' },
    @{ code='S05B'; reference='S05A_last_frame.png'; frames=124; seed=2026082925; narration='S05B_narration.mp3'; narrationDelay=250; dialogue=''; dialogueFrame=0; prompt=$identity+'Medium-wide food montage in one stable shot. The same fox stands among cotton candy with cake and lollipop nearby, takes one small cake bite, one lollipop lick and one tiny cotton-candy bite. Natural restrained chewing, joyful eyes, pointed fox ears remain upright. Camera makes a small playful arc without cropping the head. Generate gentle bite sounds and warm room ambience. No speech, transformation, new character, text or watermark.' },
    @{ code='S06'; reference='S05B_last_frame.png'; frames=141; seed=2026082926; narration='S06_narration.mp3'; narrationDelay=250; dialogue='S06_fox_too_sweet.mp3'; dialogueFrame=77; prompt=$identity+'Medium shot, full head and both pointed ears visible. The fox tries one final small bite, then chewing slows, smile fades, pointed ears angle slightly backward but never become floppy, and one paw presses the tummy. At frame 77 the fox says exactly the attached Too sweet audio with weary matching lips. Mouth closes afterward and sweets are pushed away. Generate quiet plate and room sounds. No narration, extra speech, species change, text or watermark.' },
    @{ code='S07'; reference='S06_last_frame.png'; frames=175; seed=2026082927; narration='S07_narration.mp3'; narrationDelay=200; dialogue=''; dialogueFrame=0; prompt=$identity+'Medium shot with clear cup and tired fox. Both pointed ears remain fully upright and rigid. 0-2s fox reaches for clear water. 2-4.8s a small poof turns only the water into a thick pink sugary drink; fox freezes and looks dismayed using eyebrows and mouth corners only. 5.5s-end fox makes one brief complaint mouth motion, then closes mouth and lowers cup. Generate glass movement, soft poof and room ambience. No narration, generated speech, drinking, ear deformation, text or watermark.' },
    @{ code='S08'; reference='S07_last_frame.png'; frames=124; seed=2026082928; narration='S08_narration.mp3'; narrationDelay=350; dialogue=''; dialogueFrame=0; prompt=$identity+'Wide restoration shot. Fox closes eyes and gently shakes head. Calm sparkles sweep across the room: cotton candy returns to wooden floor, chocolate chair returns to wood, cake-table returns to normal table, lollipop returns to carrot slice, sugary drink returns to clear water, and plate returns to green broccoli and vegetables. Smooth orderly reversal. Fox watches with relief, both pointed ears and tail stable. Slow camera pull back. Generate descending chimes and calm whoosh. No speech, text or watermark.' },
    @{ code='S09'; reference='S08_last_frame.png'; frames=192; seed=2026082929; narration='S09_narration.mp3'; narrationDelay=250; dialogue='S09_fox_not_bad.mp3'; dialogueFrame=132; prompt=$identity+'Restored dining room and normal broccoli plate. 0-2.5s fox studies broccoli thoughtfully, then picks up one tiny floret. 2.5-4.8s fox takes one cautious bite and chews; expression changes from uncertain to pleasantly surprised, pointed ears lift. At frame 132 fox says exactly the attached Hmm, not bad audio with warm matching lips. Mouth closes, fox takes another tiny happy bite and camera eases back. Generate subtle bite and room ambience. No narration, extra speech, magic, text or watermark.' }
)

function Upload-Input([string] $path) {
    return Invoke-RestMethod -Method Post -Uri "$ComfyUrl/upload/image" -Form @{
        image = Get-Item -LiteralPath $path
        overwrite = 'true'
        type = 'input'
    } -TimeoutSec 60
}

function New-Workflow($shot, [string] $imageName, [string] $audioName) {
    $workflow = @{
        '1'=@{class_type='LoadImage';inputs=@{image=$imageName}}
        '6'=@{class_type='UNETLoader';inputs=@{unet_name='minimax_h3_fl2va_pruned_int8_convrot.safetensors';weight_dtype='default'}}
        '13'=@{class_type='CLIPLoader';inputs=@{clip_name='qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors';type='minimax';device='default'}}
        '11'=@{class_type='VAELoader';inputs=@{vae_name='minimax_h3_video_vae_int8_convrot.safetensors'}}
        '24'=@{class_type='VAELoader';inputs=@{vae_name='minimax_h3_audio_vae_fp32.safetensors'}}
        '104'=@{class_type='MiniMaxH3ImageToVideo';inputs=@{clip=@('13',0);vae=@('11',0);first_frame=@('1',0);prompt=$shot.prompt;width=736;height=416;length=$shot.frames}}
        '15'=@{class_type='RandomNoise';inputs=@{noise_seed=$shot.seed}}
        '17'=@{class_type='KSamplerSelect';inputs=@{sampler_name='res_multistep'}}
        '9'=@{class_type='BasicScheduler';inputs=@{model=@('6',0);scheduler='simple';steps=8;denoise=1.0}}
        '16'=@{class_type='BasicGuider';inputs=@{model=@('6',0);conditioning=@('104',0)}}
        '14'=@{class_type='SamplerCustomAdvanced';inputs=@{noise=@('15',0);guider=@('16',0);sampler=@('17',0);sigmas=@('9',0);latent_image=@('104',1)}}
        '10'=@{class_type='VAEDecode';inputs=@{samples=@('14',0);vae=@('11',0)}}
        '23'=@{class_type='VAEDecodeAudio';inputs=@{samples=@('14',0);vae=@('24',0)}}
        '91'=@{class_type='CreateVideo';inputs=@{images=@('10',0);audio=@('23',0);fps=24;bit_depth=8}}
        '92'=@{class_type='SaveVideo';inputs=@{video=@('91',0);filename_prefix="video/storybook_broccoli_$($shot.code)";format='mp4';codec='auto'}}
    }
    if ($audioName) {
        $workflow['2'] = @{class_type='LoadAudio';inputs=@{audio=$audioName}}
        $workflow['105'] = @{class_type='MiniMaxH3AddGuide';inputs=@{positive=@('104',0);latent=@('104',1);frame_idx=$shot.dialogueFrame;audio_vae=@('24',0);audio=@('2',0)}}
        $workflow['16'].inputs.conditioning = @('105',0)
    }
    return $workflow
}

if ($StartCode -ne '') {
    $startIndex = [array]::FindIndex([object[]] $shots, [Predicate[object]] { param($item) $item.code -eq $StartCode })
    if ($startIndex -lt 0) { throw "Unknown start code: $StartCode" }
    $shots = $shots[$startIndex..($shots.Count - 1)]
}

foreach ($shot in $shots) {
    Write-Output "START $($shot.code)"
    $firstFrame = Join-Path $root $shot.reference
    $image = Upload-Input $firstFrame
    $audioName = ''
    if ($shot.dialogue) {
        $audio = Upload-Input (Join-Path $root $shot.dialogue)
        $audioName = $audio.name
    }
    $workflow = New-Workflow $shot $image.name $audioName
    $payload = @{prompt=$workflow;client_id="storybook-$($shot.code)-$([guid]::NewGuid())"} | ConvertTo-Json -Depth 25
    $submit = Invoke-RestMethod -Method Post -Uri "$ComfyUrl/prompt" -ContentType 'application/json' -Body $payload -TimeoutSec 60
    $taskId = $submit.prompt_id
    Write-Output "TASK $($shot.code) $taskId"
    $deadline = (Get-Date).AddMinutes(15)
    do {
        Start-Sleep 20
        $history = Invoke-RestMethod "$ComfyUrl/history/$taskId" -TimeoutSec 30
        $property = $history.PSObject.Properties[$taskId]
        if ($property -and $property.Value.status.completed) { $task = $property.Value; break }
        Write-Output "WAIT $($shot.code) $((Get-Date).ToString('HH:mm:ss'))"
    } while ((Get-Date) -lt $deadline)
    if (-not $task) { throw "$($shot.code) timed out" }
    $item = $task.outputs.'92'.images[0]
    $source = Join-Path $comfyOutput $item.filename
    $raw = Join-Path $root "$($shot.code)_h3_raw_768p.mp4"
    Copy-Item -LiteralPath $source -Destination $raw -Force
    $final = Join-Path $root "$($shot.code)_final_768p.mp4"
    $narration = Join-Path $root $shot.narration
    $delay = [int] $shot.narrationDelay
    ffmpeg -y -i $raw -i $narration -filter_complex "[1:a]adelay=$delay|$delay,volume=1.04[n];[0:a][n]amix=inputs=2:duration=first:dropout_transition=0:normalize=0[a]" -map 0:v:0 -map '[a]' -c:v copy -c:a aac -ar 32000 -ac 2 -b:a 160k -shortest $final 2>$null
    $firstFrame = Join-Path $root "$($shot.code)_last_frame.png"
    ffmpeg -y -sseof -0.05 -i $final -frames:v 1 $firstFrame 2>$null
    Write-Output "DONE $($shot.code) $final"
    $task = $null
}
