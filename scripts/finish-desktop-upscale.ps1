param(
    [Parameter(Mandatory = $true)][string]$GeneratedVideo,
    [Parameter(Mandatory = $true)][string]$OriginalVideo,
    [Parameter(Mandatory = $true)][string]$FinalVideo
)

$ErrorActionPreference = "Stop"
$deadline = (Get-Date).AddHours(2)
while (-not (Test-Path -LiteralPath $GeneratedVideo)) {
    if ((Get-Date) -gt $deadline) { exit 2 }
    Start-Sleep -Seconds 15
}

while ($true) {
    try {
        $stream = [System.IO.File]::Open($GeneratedVideo, "Open", "Read", "None")
        $stream.Close()
        break
    } catch {
        if ((Get-Date) -gt $deadline) { exit 3 }
        Start-Sleep -Seconds 10
    }
}

& ffmpeg -y -i $GeneratedVideo -i $OriginalVideo -map 0:v:0 -map 1:a:0? -c:v copy -c:a aac -b:a 192k -shortest -movflags +faststart $FinalVideo
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
