param(
    [Parameter(Mandatory = $true)]
    [string]$ApiKey,
    [string]$OutputDir = "storage/app/manual-productions/aladdin-jingbei-h3-v4-20260821/audio_v2_new_voices"
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$output = Join-Path $root $OutputDir
New-Item -ItemType Directory -Force -Path $output | Out-Null

$lines = @(
    @{ file='S02_01_traveler_laibei.mp3'; role='traveler'; text='来杯……来杯……'; speed=0.88; pitch=0 },
    @{ file='S02_02_genie_sure.mp3'; role='genie'; text='Sure.'; speed=0.96; pitch=-2 },
    @{ file='S03_01_traveler_outdated.mp3'; role='traveler'; text='让你摇了吗？这烂梗都过时了。'; speed=1.05; pitch=0 },
    @{ file='S03_02_genie_two_wishes.mp3'; role='genie'; text='But now, you only have two wishes.'; speed=0.98; pitch=-2 },
    @{ file='S04_01_traveler_why.mp3'; role='traveler'; text='等等，为什么？'; speed=1.02; pitch=0 },
    @{ file='S04_02_genie_used_one.mp3'; role='genie'; text='Because you already used one.'; speed=0.96; pitch=-2 },
    @{ file='S05_01_traveler_three_hundred.mp3'; role='traveler'; text='那我再要三百个愿望！'; speed=1.06; pitch=0 },
    @{ file='S05_02_genie_nice_try.mp3'; role='genie'; text='Nice try, but no.'; speed=0.92; pitch=-2 },
    @{ file='S06_01_traveler_last_wish.mp3'; role='traveler'; text='最后一个愿望，我想让你恢复自由，成为凡人。'; speed=0.98; pitch=0 },
    @{ file='S07_01_genie_protest.mp3'; role='genie'; text='哦买噶，有没有问过我的意见啊！'; speed=1.08; pitch=-2 },
    @{ file='S08_01_traveler_english.mp3'; role='traveler'; text='你不是神仙吗？为什么一直跟我说英语，还说得这么好？'; speed=1.03; pitch=0 },
    @{ file='S08_02_genie_recommend.mp3'; role='genie'; text='想学好英语，推荐你去鲸贝外教一对一。'; speed=1.08; pitch=-2 },
    @{ file='S09_01_traveler_why.mp3'; role='traveler'; text='为什么？'; speed=1.0; pitch=0 },
    @{ file='S09_02_genie_benefits_a.mp3'; role='genie'; text='固定外教，不用抢课；随时随地上课，打开就能学。'; speed=1.3; pitch=-2 },
    @{ file='S09_03_genie_benefits_b.mp3'; role='genie'; text='每节二十五到三十分钟，短时高频更好坚持。'; speed=1.3; pitch=-2 },
    @{ file='S09_04_genie_benefits_c.mp3'; role='genie'; text='一对一互动，课后还有督学跟进，学习过程也能回放。'; speed=1.3; pitch=-2 },
    @{ file='S10_01_traveler_good.mp3'; role='traveler'; text='听起来不错。'; speed=1.0; pitch=0 },
    @{ file='S10_02_genie_code.mp3'; role='genie'; text='对暗号“阿拉丁神灯”，现在免费。'; speed=1.05; pitch=-2 }
)

$voiceIds = @{ traveler='male-qn-qingse'; genie='male-qn-jingying' }
$manifest = @()

foreach ($line in $lines) {
    $path = Join-Path $output $line.file
    if (Test-Path $path) {
        Write-Host "Skipped existing $($line.file)"
        $manifest += [pscustomobject]@{
            file = $line.file; role = $line.role; voice_id = $voiceIds[$line.role]
            speed = $line.speed; text = $line.text
        }
        continue
    }

    $body = @{
        model = 'speech-2.8-hd'
        text = $line.text
        stream = $false
        language_boost = 'auto'
        voice_setting = @{
            voice_id = $voiceIds[$line.role]
            speed = $line.speed
            vol = 1.0
            pitch = $line.pitch
        }
        audio_setting = @{
            sample_rate = 32000
            bitrate = 128000
            format = 'mp3'
            channel = 1
        }
    } | ConvertTo-Json -Depth 6

    $response = $null
    for ($attempt = 1; $attempt -le 4; $attempt++) {
        $response = Invoke-RestMethod -Uri 'https://api.minimaxi.com/v1/t2a_v2' -Method Post `
            -Headers @{ Authorization = "Bearer $ApiKey" } -ContentType 'application/json' `
            -Body $body -TimeoutSec 180
        if ($response.base_resp.status_code -eq 0) { break }
        if ($response.base_resp.status_code -ne 1002 -and $response.base_resp.status_msg -notmatch 'rate limit') { break }
        Start-Sleep -Seconds (15 * $attempt)
    }

    if ($response.base_resp.status_code -ne 0 -or -not $response.data.audio) {
        throw "TTS failed for $($line.file): $($response.base_resp.status_msg)"
    }

    [IO.File]::WriteAllBytes($path, [Convert]::FromHexString([string]$response.data.audio))
    $manifest += [pscustomobject]@{
        file = $line.file
        role = $line.role
        voice_id = $voiceIds[$line.role]
        speed = $line.speed
        text = $line.text
    }
    Write-Host "Generated $($line.file)"
}

$manifest | ConvertTo-Json -Depth 4 | Set-Content -Encoding UTF8 (Join-Path $output 'manifest.json')
Write-Host "Output: $output"
